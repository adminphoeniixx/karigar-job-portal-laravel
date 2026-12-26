import { router } from '@inertiajs/vue3';
import { reactive, watch } from 'vue';
import { citiesFor } from '@/data/indianLocations';

// The filters above an admin list. They live in the address bar, so a filtered list can
// be bookmarked or sent to someone, and the list reloads a moment after the last change.
export function useListFilters<K extends string>(url: string, names: readonly K[], saved: object) {
    const start = saved as Partial<Record<K, unknown>>;
    const form = reactive(
        Object.fromEntries(names.map((name) => [name, start[name] === null || start[name] === undefined ? '' : String(start[name])])),
    ) as Record<K, string>;
    const loose = form as Record<string, string>;

    const isSet = (name: string) => String(loose[name] ?? '').trim() !== '';

    // How many of these are in use. The two ends of a range ("from" and "to") count as one.
    const countOf = (some: readonly K[]) =>
        new Set(some.filter(isSet).map((name) => (name === 'to' ? 'from' : name.replace(/_max$/, '_min')))).size;

    const run = () => {
        const params = Object.fromEntries(names.filter(isSet).map((name) => [name, form[name]]));
        router.get(url, params, { preserveState: true, preserveScroll: true, replace: true });
    };

    let timer: ReturnType<typeof setTimeout> | undefined;
    watch(form, () => {
        // A city belongs to its state: another state drops it.
        if (loose.city && loose.state !== undefined && !citiesFor(loose.state).includes(loose.city)) {
            loose.city = '';
        }

        clearTimeout(timer);
        timer = setTimeout(run, 350);
    });

    const clear = () => names.forEach((name) => (loose[name] = ''));

    return { form, countOf, clear };
}
