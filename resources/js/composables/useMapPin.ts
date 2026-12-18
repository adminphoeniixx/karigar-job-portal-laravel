import { nextTick, ref, watch } from 'vue';

/** How the pin got where it is. */
export type PinSource = 'none' | 'saved' | 'city' | 'area' | 'address' | 'manual';

export interface MapPin {
    latitude: number;
    longitude: number;
    precision: 'address' | 'city';
}

/**
 * Where a form's map pin goes for what was typed, from GET /map-pin. The
 * server tries the address as typed, then by its place names alone, then the
 * city's centre from the reference list: OpenStreetMap asked straight from
 * the browser found neither "Kanpur Nagar" nor an address with a house
 * number, so the pin never moved. Null when nothing matched or the request
 * failed.
 */
export async function findMapPin(place: { address?: string | null; city?: string | null; state?: string | null }): Promise<MapPin | null> {
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(place)) {
        if (value && value.trim()) params.set(key, value.trim());
    }

    try {
        const res = await fetch(`/map-pin?${params}`, { headers: { Accept: 'application/json' } });
        if (!res.ok) return null;
        return ((await res.json()) as { pin: MapPin | null }).pin;
    } catch {
        return null;
    }
}

/**
 * The pin of a form's map, following what is typed:
 * - a new city or state moves it there (the address on it, else the centre);
 * - a changed address moves it only when that address is found, and never
 *   off a spot the person picked by hand;
 * - dragging the pin or tapping the map is the person's own pick.
 * Only the latest lookup counts, so a slow answer can't undo a newer one.
 */
export function useMapPin(options: {
    lat: number | null;
    lng: number | null;
    place: () => { city: string | null; state: string | null };
    address?: () => string | null;
    onChange: (lat: number, lng: number, source: PinSource) => void;
}) {
    const lat = ref<number | null>(options.lat);
    const lng = ref<number | null>(options.lng);
    const source = ref<PinSource>(options.lat !== null && options.lng !== null ? 'saved' : 'none');
    const locating = ref(false);

    const set = (latitude: number, longitude: number, how: PinSource) => {
        lat.value = latitude;
        lng.value = longitude;
        source.value = how;
        options.onChange(latitude, longitude, how);
    };

    let timer: ReturnType<typeof setTimeout> | undefined;
    let seq = 0;
    let placeChanged = false;
    let holding = false;

    const lookUp = () => {
        if (holding) return;
        clearTimeout(timer);
        timer = setTimeout(async () => {
            const mine = ++seq;
            const { city, state } = options.place();
            const address = options.address?.()?.trim() ?? '';
            let moved = placeChanged;
            placeChanged = false;

            if (!city) {
                locating.value = false;
                return;
            }

            locating.value = true;

            // A new city with an address already typed: the centre first (the
            // server has it at once), so the pin moves while the address is
            // still being looked up, which can take a few seconds.
            if (moved && address) {
                const centre = await findMapPin({ city, state });
                if (mine !== seq) return;
                if (centre) {
                    set(centre.latitude, centre.longitude, centre.precision);
                    moved = false;
                }
            }

            const pin = await findMapPin({ address, city, state });
            if (mine !== seq) return;
            locating.value = false;
            if (!pin) return;

            const take = moved || (pin.precision === 'address' ? source.value !== 'manual' : source.value === 'none');
            if (take) set(pin.latitude, pin.longitude, pin.precision);
        }, 700);
    };

    watch(
        () => {
            const { city, state } = options.place();
            return `${state ?? ''}|${city ?? ''}`;
        },
        () => {
            if (holding) return;
            placeChanged = true;
            lookUp();
        },
    );

    if (options.address) {
        watch(options.address, (value) => {
            const typed = (value ?? '').trim();
            // Once the line looks complete, or when it is cleared.
            if (typed.length === 0 || typed.length >= 4) lookUp();
        });
    }

    return {
        lat,
        lng,
        source,
        locating,
        /** The person dragged the pin, tapped the map, or used their own location. */
        moveByHand: (latitude: number, longitude: number) => set(latitude, longitude, 'manual'),
        /**
         * The area / locality picked under the city: the pin goes to it unless
         * the person placed it themselves. A typed address found later still
         * moves it closer.
         */
        placeAtArea: (latitude: number, longitude: number) => {
            if (source.value === 'manual') return;
            clearTimeout(timer);
            seq++;
            locating.value = false;
            set(latitude, longitude, 'area');
        },
        /**
         * The same for an area picked (or typed) by name, as the app does it:
         * the place is looked up by name first, since a post office's point
         * can be km off (Malviya Nagar, Jaipur landed in Panchyawala); the
         * post office's point, if any, holds the pin meanwhile and stays when
         * the name is not found.
         */
        placeAtNamedArea: async (name: string, fallback: { latitude: number; longitude: number } | null) => {
            if (source.value === 'manual' || !name.trim()) return;
            clearTimeout(timer);
            const mine = ++seq;
            if (fallback) set(fallback.latitude, fallback.longitude, 'area');
            const { city, state } = options.place();
            if (!city) return;
            locating.value = true;
            const pin = await findMapPin({ address: name, city, state });
            if (mine !== seq) return;
            locating.value = false;
            // The pin may have been moved by hand while the lookup ran.
            if ((source.value as PinSource) === 'manual') return;
            if (pin?.precision === 'address') set(pin.latitude, pin.longitude, 'area');
        },
        /**
         * A pin that comes with the form's values (a restored draft): kept,
         * and the changes made with it are not looked up.
         */
        reset: (latitude: number | null, longitude: number | null) => {
            clearTimeout(timer);
            seq++;
            locating.value = false;
            placeChanged = false;
            lat.value = latitude;
            lng.value = longitude;
            source.value = latitude !== null && longitude !== null ? 'saved' : 'none';
            holding = true;
            nextTick(() => (holding = false));
        },
    };
}
