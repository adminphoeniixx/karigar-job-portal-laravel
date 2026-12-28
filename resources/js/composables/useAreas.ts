import { computed, onMounted, ref, watch } from 'vue';

export interface Area {
    name: string;
    latitude?: number | string | null;
    longitude?: number | string | null;
}

/** The state, city and area at a point, as our own lists spell them. */
export async function findPlaceAt(latitude: number, longitude: number): Promise<{ state: string | null; city: string | null; area: string | null } | null> {
    try {
        const params = new URLSearchParams({ latitude: String(latitude), longitude: String(longitude) });
        const res = await fetch(`/map-pin?${params}`, { headers: { Accept: 'application/json' } });
        return res.ok ? (await res.json()).place : null;
    } catch {
        return null;
    }
}

const kmBetween = (lat1: number, lng1: number, lat2: number, lng2: number) => {
    const rad = Math.PI / 180;
    const a = Math.sin(((lat2 - lat1) * rad) / 2) ** 2 + Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.sin(((lng2 - lng1) * rad) / 2) ** 2;
    return 12742 * Math.asin(Math.sqrt(a));
};

/**
 * A city's areas for a CitySelect, fetched when the city changes. With `near`
 * (the person's own position, not a city's centre) the closest come first,
 * each with how far it is.
 */
export function useAreas(options: {
    place: () => { state: string | null; city: string | null };
    chosen: () => string | null;
    near: () => { lat: number; lng: number } | null;
}) {
    const areas = ref<Area[]>([]);
    const loading = ref(false);
    let loadedFor = '';

    const load = async () => {
        const { state, city } = options.place();
        const key = `${state}|${city}`;
        if (!state || !city) {
            areas.value = [];
            loadedFor = '';
            return;
        }
        if (key === loadedFor) return;
        loading.value = true;
        const current = () => `${options.place().state}|${options.place().city}` === key;
        try {
            const res = await fetch(`/api/v1/reference/areas?${new URLSearchParams({ state, city })}`, { headers: { Accept: 'application/json' } });
            const data = res.ok ? await res.json() : { areas: [] };
            if (!current()) return;
            areas.value = (data.areas ?? []) as Area[];
            loadedFor = key;
        } catch {
            if (current()) areas.value = [];
        } finally {
            if (current()) loading.value = false;
        }
    };
    watch(() => Object.values(options.place()).join('|'), load);
    onMounted(load);

    const distances = computed(() => {
        const near = options.near();
        const km = new Map<string, number>();
        if (!near) return km;
        for (const a of areas.value) {
            if (a.latitude != null && a.longitude != null) km.set(a.name, kmBetween(near.lat, near.lng, Number(a.latitude), Number(a.longitude)));
        }
        return km;
    });
    const names = computed(() => {
        const km = distances.value;
        const listed = areas.value.map((a) => a.name);
        if (km.size) listed.sort((a, b) => (km.get(a) ?? Infinity) - (km.get(b) ?? Infinity) || 0);
        const chosen = options.chosen();
        return chosen && !listed.includes(chosen) ? [chosen, ...listed] : listed;
    });
    const notes = computed(() => Object.fromEntries([...distances.value].map(([name, km]) => [name, `${km.toFixed(km < 10 ? 1 : 0)} km`])));
    const closest = computed(() => names.value.filter((name) => (distances.value.get(name) ?? Infinity) <= 10).slice(0, 6));
    const find = (name: string) => areas.value.find((a) => a.name === name);

    return { loading, names, notes, closest, find };
}
