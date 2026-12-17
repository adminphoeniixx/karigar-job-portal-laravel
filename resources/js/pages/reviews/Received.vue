<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Star } from '@lucide/vue';
import { computed } from 'vue';
import PageHeader from '@/components/PageHeader.vue';

// Reviews this account received, as the apps show them (QA 17 Dec 2026).
interface Review {
    id: number;
    rating: number;
    comment: string | null;
    reviewer: string;
    job: string | null;
    created_ago: string | null;
}

const props = defineProps<{
    role: 'employer' | 'worker';
    summary: { average: number; count: number; stars: { stars: number; count: number }[] };
    reviews: { data: Review[]; links: { url: string | null; label: string; active: boolean }[] };
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Reviews', href: '/reviews' }] } });

const widest = computed(() => Math.max(1, ...props.summary.stars.map((s) => s.count)));
const go = (url: string | null) => url && router.get(url, {}, { preserveScroll: true });
</script>

<template>
    <Head :title="$t('reviews.title')" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader :icon="Star" :title="$t('reviews.title')" :description="role === 'employer' ? $t('reviews.subtitleEmployer') : $t('reviews.subtitleWorker')" />

        <section class="grid gap-6 rounded-2xl border bg-card p-6 shadow-sm md:grid-cols-[12rem_1fr] md:items-center">
            <div class="text-center md:border-r md:pr-6">
                <p class="text-5xl font-bold tabular-nums">{{ summary.count ? summary.average.toFixed(1) : '—' }}</p>
                <div class="mt-2 flex justify-center gap-0.5 text-amber-500">
                    <Star v-for="i in 5" :key="i" class="size-4" :fill="i <= Math.round(summary.average) ? 'currentColor' : 'none'" />
                </div>
                <p class="mt-1 text-sm text-muted-foreground">{{ $t('reviews.count', { n: summary.count }, summary.count) }}</p>
            </div>
            <div class="space-y-1.5">
                <div v-for="row in summary.stars" :key="row.stars" class="flex items-center gap-3 text-sm">
                    <span class="w-8 shrink-0 tabular-nums text-muted-foreground">{{ row.stars }} ★</span>
                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-muted">
                        <div class="h-full rounded-full bg-amber-500" :style="{ width: `${(row.count / widest) * 100}%` }"></div>
                    </div>
                    <span class="w-8 shrink-0 text-right tabular-nums text-muted-foreground">{{ row.count }}</span>
                </div>
            </div>
        </section>

        <section class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <p v-if="reviews.data.length === 0" class="px-6 py-14 text-center text-sm text-muted-foreground">
                {{ role === 'employer' ? $t('reviews.emptyEmployer') : $t('reviews.emptyWorker') }}
            </p>
            <div v-for="r in reviews.data" :key="r.id" class="border-b px-6 py-4 last:border-0">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-medium">{{ r.reviewer }}</span>
                    <span class="inline-flex gap-0.5 text-amber-500">
                        <Star v-for="i in 5" :key="i" class="size-3.5" :fill="i <= r.rating ? 'currentColor' : 'none'" />
                    </span>
                </div>
                <p v-if="r.comment" class="mt-1.5 text-sm">{{ r.comment }}</p>
                <p class="mt-1.5 text-xs text-muted-foreground">
                    <template v-if="r.job">{{ r.job }} · </template>{{ r.created_ago }}
                </p>
            </div>
        </section>

        <div v-if="reviews.links.length > 3" class="flex flex-wrap justify-center gap-1">
            <button
                v-for="(link, i) in reviews.links"
                :key="i"
                :disabled="!link.url"
                class="min-w-9 rounded-lg border px-3 py-1.5 text-sm transition disabled:opacity-40"
                :class="link.active ? 'border-orange-500 bg-orange-500/10 font-semibold text-orange-600 dark:text-orange-300' : 'hover:bg-muted'"
                @click="go(link.url)"
                v-html="link.label"
            />
        </div>
    </div>
</template>
