<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Activity, AlertTriangle, CheckCircle2, RefreshCw, Search, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import PageHeader from '@/components/PageHeader.vue';

interface Filters {
    range: number;
    threshold: number;
    app: 'worker' | 'employer' | 'other' | null;
    method: string | null;
    route: string | null;
    caller: string | null;
    q: string | null;
}

interface Caller {
    key: string;
    app: string;
    user: { id: number; name: string; phone: string | null } | null;
}

const props = defineProps<{
    filters: Filters;
    ranges: number[];
    thresholds: number[];
    keepDays: number;
    totals: { hits: number; callers: number; errors: number; server_errors: number };
    loops: {
        method: string;
        route: string;
        caller: Caller;
        peak: number;
        total: number;
        errors: number;
        minutes: number;
        from: string;
        to: string;
        running: boolean;
    }[];
    endpoints: {
        method: string;
        route: string;
        hits: number;
        callers: number;
        peak: number;
        avg_ms: number;
        max_ms: number;
        errors: number;
        server_errors: number;
    }[];
    callers: { caller: Caller; hits: number; peak: number; errors: number; last: string }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Admin — API Hits', href: '/admin/api-hits' }] },
});

const term = ref(props.filters.q ?? '');
const loading = ref(false);

const go = (changes: Partial<Filters> = {}) => {
    const next: Filters = { ...props.filters, q: term.value.trim() || null, ...changes };
    const query = Object.fromEntries(Object.entries(next).filter(([, v]) => v !== null && v !== '')) as Record<string, string>;

    router.get('/admin/api-hits', query, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    });
};

watch(term, (value) => {
    if (value.trim() === '' && props.filters.q) {
        go({ q: null });
    }
});

const rangeLabel: Record<number, string> = { 15: 'Last 15 min', 60: 'Last 1 hour', 1440: 'Last 24 hours', 10080: 'Last 7 days' };

const apps = [
    { key: null, label: 'All apps' },
    { key: 'worker', label: 'Karigar app' },
    { key: 'employer', label: 'Employer app' },
    { key: 'other', label: 'Unknown' },
] as const;

const appLabel = (app: string) => (app === 'worker' ? 'Karigar app' : app === 'employer' ? 'Employer app' : '');

const who = (caller: Caller) => {
    if (caller.user) return caller.user.name;
    if (caller.key.startsWith('ip:')) return `Not signed in (${caller.key.slice(3)})`;

    return `Deleted account #${caller.key.slice(2)}`;
};

const path = (route: string) => route.replace(/^api\/v1\//, '');

const time = (iso: string) => new Date(iso).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });

const number = (n: number) => n.toLocaleString('en-IN');

const calls = (n: number) => `${number(n)} ${n === 1 ? 'call' : 'calls'}`;

const running = computed(() => props.loops.filter((l) => l.running).length);

const tiles = computed(() => [
    { label: 'API calls', value: number(props.totals.hits), alert: false },
    { label: 'Callers', value: number(props.totals.callers), alert: false },
    { label: 'Failed (4xx + 5xx)', value: number(props.totals.errors), note: `${number(props.totals.server_errors)} server errors`, alert: props.totals.server_errors > 0 },
    { label: 'Possible loops', value: number(props.loops.length), note: `${running.value} running now`, alert: props.loops.length > 0 },
]);
</script>

<template>
    <Head title="Admin — API Hits" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader
            :icon="Activity"
            title="API Hits"
            :description="`Which API was called how often, and by whom. Counts are kept for ${keepDays} days.`"
        >
            <template #action>
                <button
                    class="inline-flex items-center gap-1.5 rounded-lg border bg-card px-3 py-1.5 text-sm font-medium transition hover:bg-muted disabled:opacity-50"
                    :disabled="loading"
                    @click="go()"
                >
                    <RefreshCw class="size-4" :class="loading && 'animate-spin'" /> Refresh
                </button>
            </template>
        </PageHeader>

        <div class="flex flex-wrap items-center gap-2">
            <button
                v-for="r in ranges"
                :key="r"
                class="rounded-full px-4 py-1.5 text-sm font-medium transition"
                :class="filters.range === r ? 'bg-primary text-white shadow-md shadow-orange-600/25' : 'border bg-card text-muted-foreground hover:bg-muted'"
                @click="go({ range: r })"
            >
                {{ rangeLabel[r] }}
            </button>
            <span class="mx-1 h-6 w-px bg-border" />
            <button
                v-for="a in apps"
                :key="a.label"
                class="rounded-full px-4 py-1.5 text-sm font-medium transition"
                :class="filters.app === a.key ? 'bg-foreground text-background' : 'border bg-card text-muted-foreground hover:bg-muted'"
                @click="go({ app: a.key })"
            >
                {{ a.label }}
            </button>
            <form class="relative ml-auto w-full sm:w-64" @submit.prevent="go()">
                <Search class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <input
                    v-model="term"
                    type="search"
                    placeholder="API name or phone"
                    class="w-full rounded-full border bg-background py-1.5 pr-3 pl-9 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                />
            </form>
        </div>

        <!-- What the page is narrowed to, from clicking a row below -->
        <div v-if="filters.route || filters.caller" class="flex flex-wrap items-center gap-2 text-sm">
            <span class="text-muted-foreground">Showing only:</span>
            <button
                v-if="filters.route"
                class="inline-flex items-center gap-1.5 rounded-full border bg-card px-3 py-1 font-mono text-xs hover:bg-muted"
                @click="go({ route: null, method: null })"
            >
                {{ filters.method }} {{ path(filters.route) }} <X class="size-3.5" />
            </button>
            <button v-if="filters.caller" class="inline-flex items-center gap-1.5 rounded-full border bg-card px-3 py-1 text-xs hover:bg-muted" @click="go({ caller: null })">
                {{ callers[0] ? who(callers[0].caller) : filters.caller }} <X class="size-3.5" />
            </button>
        </div>

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div v-for="tile in tiles" :key="tile.label" class="rounded-2xl border bg-card p-4" :class="tile.alert && 'border-rose-500/40 bg-rose-500/5'">
                <div class="text-sm text-muted-foreground">{{ tile.label }}</div>
                <div class="mt-1 text-2xl font-bold tabular-nums">{{ tile.value }}</div>
                <div v-if="tile.note" class="mt-0.5 text-xs text-muted-foreground">{{ tile.note }}</div>
            </div>
        </div>

        <!-- Possible loops -->
        <section class="overflow-hidden rounded-2xl border bg-card">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b px-5 py-3.5">
                <div>
                    <h2 class="font-semibold">Possible loops</h2>
                    <p class="text-xs text-muted-foreground">One caller calling the same API {{ filters.threshold }} times or more within one minute.</p>
                </div>
                <label class="flex items-center gap-2 text-xs text-muted-foreground">
                    Flag at
                    <select
                        class="rounded-lg border bg-background px-2 py-1 text-sm text-foreground"
                        :value="filters.threshold"
                        @change="go({ threshold: Number(($event.target as HTMLSelectElement).value) })"
                    >
                        <option v-for="t in thresholds" :key="t" :value="t">{{ t }} per minute</option>
                    </select>
                </label>
            </div>

            <div v-if="loops.length === 0" class="flex items-center justify-center gap-2 px-5 py-10 text-sm text-muted-foreground">
                <CheckCircle2 class="size-4 text-emerald-600" /> No loop found in this period.
            </div>
            <ul v-else class="divide-y">
                <li v-for="loop in loops" :key="`${loop.method} ${loop.route} ${loop.caller.key} ${loop.caller.app}`">
                    <button
                        class="flex w-full flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3.5 text-left transition hover:bg-muted/50"
                        @click="go({ method: loop.method, route: loop.route, caller: loop.caller.key })"
                    >
                        <AlertTriangle class="size-4 shrink-0" :class="loop.running ? 'text-rose-600' : 'text-amber-600'" />
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-sm font-medium break-all">{{ loop.method }} {{ path(loop.route) }}</span>
                                <span
                                    class="rounded-full px-2 py-0.5 text-xs ring-1"
                                    :class="loop.running ? 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300' : 'bg-muted text-muted-foreground ring-border'"
                                >
                                    {{ loop.running ? 'Running now' : 'Stopped' }}
                                </span>
                            </span>
                            <span class="mt-0.5 block text-sm text-muted-foreground">
                                {{ who(loop.caller) }}<template v-if="loop.caller.user?.phone"> · {{ loop.caller.user.phone }}</template>
                                <template v-if="appLabel(loop.caller.app)"> · {{ appLabel(loop.caller.app) }}</template>
                                · {{ time(loop.from) }}<template v-if="loop.to !== loop.from"> to {{ time(loop.to) }}</template>
                            </span>
                        </span>
                        <span class="text-right text-sm">
                            <span class="block font-bold tabular-nums">{{ number(loop.peak) }} / min</span>
                            <span class="block text-xs text-muted-foreground">
                                {{ loop.minutes }} {{ loop.minutes === 1 ? 'minute' : 'minutes' }} · {{ calls(loop.total) }}<template v-if="loop.errors"> · {{ number(loop.errors) }} failed</template>
                            </span>
                        </span>
                    </button>
                </li>
            </ul>
        </section>

        <!-- Every API -->
        <section class="overflow-hidden rounded-2xl border bg-card">
            <div class="border-b px-5 py-3.5">
                <h2 class="font-semibold">APIs</h2>
                <p class="text-xs text-muted-foreground">Busiest first. Click one to see who is calling it.</p>
            </div>
            <div v-if="endpoints.length === 0" class="px-5 py-16 text-center text-sm text-muted-foreground">No API calls in this period.</div>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b text-xs text-muted-foreground">
                        <tr>
                            <th class="px-5 py-2.5 text-left font-medium">API</th>
                            <th class="px-3 py-2.5 text-right font-medium">Calls</th>
                            <th class="px-3 py-2.5 text-right font-medium">Callers</th>
                            <th class="px-3 py-2.5 text-right font-medium whitespace-nowrap" title="Most calls by one caller within one minute">Peak / min</th>
                            <th class="px-3 py-2.5 text-right font-medium">Failed</th>
                            <th class="px-3 py-2.5 text-right font-medium whitespace-nowrap">Avg time</th>
                            <th class="px-5 py-2.5 text-right font-medium">Slowest</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="row in endpoints"
                            :key="`${row.method} ${row.route}`"
                            class="cursor-pointer transition hover:bg-muted/50"
                            @click="go({ method: row.method, route: row.route })"
                        >
                            <td class="px-5 py-2.5">
                                <button class="text-left font-mono text-xs break-all">
                                    <span class="mr-1.5 font-semibold">{{ row.method }}</span>{{ path(row.route) }}
                                </button>
                            </td>
                            <td class="px-3 py-2.5 text-right font-semibold tabular-nums">{{ number(row.hits) }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ number(row.callers) }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums" :class="row.peak >= filters.threshold && 'font-bold text-rose-600'">{{ number(row.peak) }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums" :class="row.server_errors > 0 && 'font-bold text-rose-600'">
                                {{ number(row.errors) }}<span v-if="row.server_errors" class="block text-xs font-normal">{{ number(row.server_errors) }} server</span>
                            </td>
                            <td class="px-3 py-2.5 text-right whitespace-nowrap tabular-nums">{{ number(row.avg_ms) }} ms</td>
                            <td class="px-5 py-2.5 text-right whitespace-nowrap text-muted-foreground tabular-nums">{{ number(row.max_ms) }} ms</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Who calls the most -->
        <section v-if="callers.length" class="overflow-hidden rounded-2xl border bg-card">
            <div class="border-b px-5 py-3.5">
                <h2 class="font-semibold">Top callers</h2>
                <p class="text-xs text-muted-foreground">Click one to see which APIs they call.</p>
            </div>
            <ul class="divide-y">
                <li v-for="row in callers" :key="`${row.caller.key} ${row.caller.app}`">
                    <button class="flex w-full flex-wrap items-center gap-x-4 gap-y-1 px-5 py-3 text-left transition hover:bg-muted/50" @click="go({ caller: row.caller.key })">
                        <span class="min-w-0 flex-1">
                            <span class="font-medium">{{ who(row.caller) }}</span>
                            <span class="mt-0.5 block text-xs text-muted-foreground">
                                <template v-if="row.caller.user?.phone">{{ row.caller.user.phone }} · </template>
                                <template v-if="appLabel(row.caller.app)">{{ appLabel(row.caller.app) }} · </template>
                                last call {{ time(row.last) }}
                            </span>
                        </span>
                        <span class="text-right text-sm">
                            <span class="block font-semibold tabular-nums">{{ calls(row.hits) }}</span>
                            <span class="block text-xs text-muted-foreground">
                                peak {{ number(row.peak) }} / min on one API<template v-if="row.errors"> · {{ number(row.errors) }} failed</template>
                            </span>
                        </span>
                    </button>
                </li>
            </ul>
        </section>
    </div>
</template>
