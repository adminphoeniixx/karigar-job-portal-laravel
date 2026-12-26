<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';

type PagerLink = { url: string | null; label: string; active: boolean };

// The paginator Laravel sends with every admin list: the links, plus the totals
// that the "Showing 1–50 of 3,439" line reads.
const props = defineProps<{
    paginator: {
        links: PagerLink[];
        total?: number;
        from?: number | null;
        to?: number | null;
        current_page?: number;
        last_page?: number;
        per_page?: number;
    };
    noun?: string;
}>();

// The sizes the server takes (App\Support\AdminList). The choice then holds for every list.
const sizes = [50, 100, 200];

const setSize = (event: Event) => {
    const url = new URL(window.location.href);
    url.searchParams.set('per_page', (event.target as HTMLSelectElement).value);
    url.searchParams.delete('page');
    router.get(url.pathname + url.search, {}, { preserveScroll: true, preserveState: true });
};

// Laravel lists "Previous", then every page number, then "Next".
const prev = computed(() => props.paginator.links[0]);
const next = computed(() => props.paginator.links[props.paginator.links.length - 1]);
const pageLinks = computed(() => props.paginator.links.slice(1, -1));
const currentPage = computed(() => props.paginator.current_page ?? pageLinks.value.findIndex((l) => l.active) + 1);

// The first and last pages, plus the pages either side of the current one. The rest
// collapse into a gap, so 170 pages show as about ten numbers.
const slots = computed<({ page: number; link: PagerLink } | null)[]>(() => {
    const last = pageLinks.value.length;
    if (last <= 1) {
        return [];
    }

    const cur = currentPage.value;
    const keep = [...new Set([1, 2, cur - 1, cur, cur + 1, last - 1, last])]
        .filter((n) => n >= 1 && n <= last)
        .sort((a, b) => a - b);

    const out: ({ page: number; link: PagerLink } | null)[] = [];
    let previous = 0;
    for (const page of keep) {
        if (page - previous > 1) {
            out.push(null);
        }
        out.push({ page, link: pageLinks.value[page - 1] });
        previous = page;
    }

    return out;
});
</script>

<template>
    <div
        v-if="(paginator.total ?? 0) > 0"
        class="flex flex-wrap items-center justify-between gap-3 text-sm"
    >
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-muted-foreground">
            <p>
                Showing
                <span class="font-medium text-foreground">{{ paginator.from }}–{{ paginator.to }}</span>
                of
                <span class="font-medium text-foreground">{{ (paginator.total ?? 0).toLocaleString('en-IN') }}</span>
                {{ noun ?? 'results' }}
            </p>
            <label v-if="paginator.per_page && (paginator.total ?? 0) > sizes[0]" class="inline-flex items-center gap-2">
                Rows per page
                <select :value="paginator.per_page" class="rounded-lg border bg-background px-2 py-1 text-foreground" @change="setSize">
                    <option v-for="n in sizes" :key="n" :value="n">{{ n }}</option>
                </select>
            </label>
        </div>

        <nav v-if="slots.length > 0" class="flex flex-wrap items-center gap-1" aria-label="Pages">
            <Link
                v-if="prev?.url"
                :href="prev.url"
                preserve-scroll
                preserve-state
                class="inline-flex items-center gap-1 rounded-lg border px-3 py-1.5 transition hover:bg-muted"
            >
                <ChevronLeft class="size-4" /> Previous
            </Link>
            <span v-else class="inline-flex items-center gap-1 rounded-lg border px-3 py-1.5 opacity-40">
                <ChevronLeft class="size-4" /> Previous
            </span>

            <template v-for="(slot, i) in slots" :key="slot ? slot.page : `gap-${i}`">
                <span v-if="slot === null" class="px-2 text-muted-foreground">…</span>
                <Link
                    v-else-if="slot.link.url"
                    :href="slot.link.url"
                    preserve-scroll
                    preserve-state
                    class="min-w-9 rounded-lg border px-3 py-1.5 text-center transition"
                    :class="slot.link.active ? 'border-orange-500 bg-orange-500/10 font-semibold text-orange-600 dark:text-orange-300' : 'hover:bg-muted'"
                >
                    {{ slot.page }}
                </Link>
                <span v-else class="min-w-9 rounded-lg border px-3 py-1.5 text-center opacity-40">{{ slot.page }}</span>
            </template>

            <Link
                v-if="next?.url"
                :href="next.url"
                preserve-scroll
                preserve-state
                class="inline-flex items-center gap-1 rounded-lg border px-3 py-1.5 transition hover:bg-muted"
            >
                Next <ChevronRight class="size-4" />
            </Link>
            <span v-else class="inline-flex items-center gap-1 rounded-lg border px-3 py-1.5 opacity-40">
                Next <ChevronRight class="size-4" />
            </span>
        </nav>
    </div>
</template>
