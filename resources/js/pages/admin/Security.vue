<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CheckCircle2, FileWarning, Gauge, KeyRound, Lock, MessageSquareWarning, RefreshCw, Search, ShieldAlert, ShieldCheck, ShieldOff } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import type { Component } from 'vue';
import PageHeader from '@/components/PageHeader.vue';

type EventType = 'upload_refused' | 'otp_send_blocked' | 'otp_verify_blocked' | 'otp_locked' | 'rate_limited';

interface Filters {
    range: number;
    type: EventType | null;
    q: string | null;
}

interface SecurityEvent {
    id: number;
    type: EventType;
    user: { id: number; name: string; phone: string | null; role: string } | null;
    ip: string | null;
    phone: string | null;
    route: string | null;
    app: string | null;
    detail: Record<string, string | number | null> | null;
    count: number;
    first_at: string;
    last_at: string;
}

const props = defineProps<{
    filters: Filters;
    ranges: number[];
    keepDays: number;
    counts: Record<EventType, number>;
    events: { data: SecurityEvent[]; links: { url: string | null; label: string; active: boolean }[]; total: number };
    sources: { ip: string; total: number; kinds: number; last_at: string }[];
    protections: { label: string; value: string; on: boolean }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Admin — Security', href: '/admin/security' }] },
});

const term = ref(props.filters.q ?? '');
const loading = ref(false);

const go = (changes: Partial<Filters> = {}) => {
    const next: Filters = { ...props.filters, q: term.value.trim() || null, ...changes };
    const query = Object.fromEntries(Object.entries(next).filter(([, v]) => v !== null && v !== '')) as Record<string, string>;

    router.get('/admin/security', query, {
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

const rangeLabel: Record<number, string> = { 1: 'Last 24 hours', 7: 'Last 7 days', 30: 'Last 30 days', 90: 'Last 90 days' };

const types: { key: EventType; label: string; note: string; icon: Component }[] = [
    { key: 'upload_refused', label: 'Unsafe uploads', note: 'Files refused: fake images, hidden code, risky PDFs', icon: FileWarning },
    { key: 'otp_locked', label: 'Numbers locked', note: 'Too many wrong OTP codes', icon: Lock },
    { key: 'otp_verify_blocked', label: 'OTP tries refused', note: 'Codes tried while blocked', icon: KeyRound },
    { key: 'otp_send_blocked', label: 'OTP texts refused', note: 'Too many OTPs asked for', icon: MessageSquareWarning },
    { key: 'rate_limited', label: 'Rate limited', note: 'Requests stopped with 429', icon: Gauge },
];

const typeInfo = (type: EventType) => types.find((t) => t.key === type)!;

const badge: Record<EventType, string> = {
    upload_refused: 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300',
    otp_locked: 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300',
    otp_verify_blocked: 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-300',
    otp_send_blocked: 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-300',
    rate_limited: 'bg-sky-500/10 text-sky-700 ring-sky-500/20 dark:text-sky-300',
};

const limitLabel: Record<string, string> = {
    number_and_ip: 'per number and IP (1 minute)',
    number_or_ip: 'per number or IP',
    number_locked: 'number is locked',
};

const fieldLabel = (field: string) => field.replace(/_doc$/, ' document').replace(/_/g, ' ');

const what = (e: SecurityEvent) => {
    const d = e.detail ?? {};

    switch (e.type) {
        case 'upload_refused':
            return `${fieldLabel(String(d.field ?? 'file'))}: "${d.name ?? ''}", ${d.reason ?? 'refused'}`;
        case 'otp_locked':
            return `${d.wrong_codes ?? 8} wrong codes, locked ${d.minutes ?? 15} minutes`;
        case 'otp_send_blocked':
        case 'otp_verify_blocked':
            return `Limit ${limitLabel[String(d.limit)] ?? d.limit ?? ''}`;
        case 'rate_limited':
            return d.limit ? `Over ${d.limit} a minute` : 'Over the limit';
    }
};

const who = (e: SecurityEvent) => {
    if (e.user) {
return `${e.user.name} (${e.user.role})`;
}

    return 'Not signed in';
};

const appLabel = (app: string | null) => (app === 'worker' ? 'Karigar app' : app === 'employer' ? 'Employer app' : 'Website');

const path = (route: string | null) => (route ?? '').replace(/ api\/v1\//, ' ');

const time = (iso: string) => new Date(iso).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });

const number = (n: number) => n.toLocaleString('en-IN');

const total = computed(() => Object.values(props.counts).reduce((a, b) => a + b, 0));
</script>

<template>
    <Head title="Admin — Security" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader
            :icon="ShieldAlert"
            title="Security"
            :description="`What the security checks stopped and who it came from. Kept for ${keepDays} days.`"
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
            <form class="relative ml-auto w-full sm:w-72" @submit.prevent="go()">
                <Search class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <input
                    v-model="term"
                    type="search"
                    placeholder="Phone, IP address or name"
                    class="w-full rounded-full border bg-background py-1.5 pr-3 pl-9 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                />
            </form>
        </div>

        <!-- One tile per kind of block; click to see only that kind -->
        <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
            <button
                v-for="t in types"
                :key="t.key"
                class="rounded-2xl border bg-card p-4 text-left transition hover:bg-muted/50"
                :class="[filters.type === t.key && 'ring-2 ring-primary', counts[t.key] > 0 && (t.key === 'upload_refused' || t.key === 'otp_locked') && 'border-rose-500/40 bg-rose-500/5']"
                @click="go({ type: filters.type === t.key ? null : t.key })"
            >
                <div class="flex items-center gap-2 text-sm text-muted-foreground"><component :is="t.icon" class="size-4" /> {{ t.label }}</div>
                <div class="mt-1 text-2xl font-bold tabular-nums">{{ number(counts[t.key]) }}</div>
                <div class="mt-0.5 text-xs text-muted-foreground">{{ t.note }}</div>
            </button>
        </div>

        <!-- Everything that was stopped -->
        <section class="overflow-hidden rounded-2xl border bg-card">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-3.5">
                <div>
                    <h2 class="font-semibold">{{ filters.type ? typeInfo(filters.type).label : 'Everything stopped' }}</h2>
                    <p class="text-xs text-muted-foreground">
                        Newest first. Repeats by the same caller within 10 minutes are counted on one line.
                    </p>
                </div>
                <button v-if="filters.type" class="rounded-full border px-3 py-1 text-xs hover:bg-muted" @click="go({ type: null })">Show all kinds</button>
            </div>

            <div v-if="events.data.length === 0" class="flex items-center justify-center gap-2 px-5 py-14 text-sm text-muted-foreground">
                <CheckCircle2 class="size-4 text-emerald-600" />
                {{ total === 0 ? 'Nothing was stopped in this period.' : 'Nothing matches this search.' }}
            </div>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b text-xs text-muted-foreground">
                        <tr>
                            <th class="px-5 py-2.5 text-left font-medium">When</th>
                            <th class="px-3 py-2.5 text-left font-medium">What</th>
                            <th class="px-3 py-2.5 text-left font-medium">Who</th>
                            <th class="px-3 py-2.5 text-left font-medium">Where</th>
                            <th class="px-5 py-2.5 text-right font-medium">Times</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="e in events.data" :key="e.id" class="align-top">
                            <td class="px-5 py-3 whitespace-nowrap text-muted-foreground">
                                {{ time(e.last_at) }}
                                <span v-if="e.count > 1 && e.first_at !== e.last_at" class="block text-xs">from {{ time(e.first_at) }}</span>
                            </td>
                            <td class="px-3 py-3">
                                <span class="rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap ring-1" :class="badge[e.type]">{{ typeInfo(e.type).label }}</span>
                                <span class="mt-1 block max-w-md break-words">{{ what(e) }}</span>
                            </td>
                            <td class="px-3 py-3">
                                <Link v-if="e.user" :href="`/admin/users?q=${encodeURIComponent(e.user.phone ?? e.user.name)}`" class="font-medium hover:underline">{{ who(e) }}</Link>
                                <span v-else class="text-muted-foreground">{{ who(e) }}</span>
                                <span v-if="e.phone || e.user?.phone" class="block text-xs text-muted-foreground">{{ e.phone ?? e.user?.phone }}</span>
                                <button v-if="e.ip" class="block font-mono text-xs text-muted-foreground hover:text-foreground" @click="term = e.ip!; go({ q: e.ip })">
                                    {{ e.ip }}
                                </button>
                            </td>
                            <td class="px-3 py-3">
                                <span class="block font-mono text-xs break-all">{{ path(e.route) }}</span>
                                <span class="block text-xs text-muted-foreground">{{ appLabel(e.app) }}</span>
                            </td>
                            <td class="px-5 py-3 text-right font-semibold tabular-nums">{{ number(e.count) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="events.links.length > 3" class="flex flex-wrap justify-center gap-1 border-t px-5 py-3">
                <Link
                    v-for="(l, i) in events.links"
                    :key="i"
                    :href="l.url ?? ''"
                    preserve-scroll
                    class="rounded-lg px-3 py-1.5 text-sm transition"
                    :class="[l.active ? 'bg-orange-500 text-white' : l.url ? 'border hover:bg-muted' : 'cursor-default text-muted-foreground opacity-50']"
                >
                    <span v-html="l.label" />
                </Link>
            </div>
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <!-- Addresses behind the most blocks -->
            <section class="overflow-hidden rounded-2xl border bg-card">
                <div class="border-b px-5 py-3.5">
                    <h2 class="font-semibold">Top IP addresses</h2>
                    <p class="text-xs text-muted-foreground">Most blocks in this period. Click one to see what it did.</p>
                </div>
                <div v-if="sources.length === 0" class="px-5 py-10 text-center text-sm text-muted-foreground">No blocks in this period.</div>
                <ul v-else class="divide-y">
                    <li v-for="s in sources" :key="s.ip">
                        <button class="flex w-full items-center gap-4 px-5 py-3 text-left transition hover:bg-muted/50" @click="term = s.ip; go({ q: s.ip })">
                            <span class="min-w-0 flex-1">
                                <span class="font-mono text-sm">{{ s.ip }}</span>
                                <span class="block text-xs text-muted-foreground">
                                    {{ s.kinds }} {{ s.kinds === 1 ? 'kind' : 'kinds' }} of block · last {{ time(s.last_at) }}
                                </span>
                            </span>
                            <span class="font-semibold tabular-nums">{{ number(s.total) }}</span>
                        </button>
                    </li>
                </ul>
            </section>

            <!-- What is switched on -->
            <section class="overflow-hidden rounded-2xl border bg-card">
                <div class="border-b px-5 py-3.5">
                    <h2 class="font-semibold">Protections</h2>
                    <p class="text-xs text-muted-foreground">What is switched on, and its limits.</p>
                </div>
                <ul class="divide-y">
                    <li v-for="p in protections" :key="p.label" class="flex items-start gap-3 px-5 py-3">
                        <ShieldCheck v-if="p.on" class="mt-0.5 size-4 shrink-0 text-emerald-600" />
                        <ShieldOff v-else class="mt-0.5 size-4 shrink-0 text-amber-600" />
                        <span class="min-w-0 flex-1 text-sm">
                            <span class="font-medium">{{ p.label }}</span>
                            <span class="block text-xs text-muted-foreground">{{ p.value }}</span>
                        </span>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
