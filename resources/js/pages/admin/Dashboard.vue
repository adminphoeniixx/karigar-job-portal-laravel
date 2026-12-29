<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { AlertTriangle, ArrowRight, Ban, Briefcase, CheckCircle2, ChevronDown, ChevronUp, Megaphone, ShieldCheck } from '@lucide/vue';
import { computed, ref } from 'vue';
import { adminDateTime } from '@/lib/adminDate';

interface Day {
    date: string;
    count: number;
}

interface SignupLocation {
    state: string;
    karigars: number;
    employers: number;
    // Karigars and employers together; jobs are counted apart.
    total: number;
    jobs: number;
    cities: { city: string; karigars: number; employers: number; total: number; jobs: number }[];
}

const props = defineProps<{
    stats: {
        workers: number;
        employers: number;
        suspended: number;
        activeJobs: number;
        hiringJobs: number;
        totalJobs: number;
        applications: number;
        activeSubscriptions: number;
        pendingKyc: number;
        jobsInReview: number;
        mrr: number;
        collectedThisMonth: number;
        collectedLastMonth: number;
    };
    deltas: { workers: number; employers: number; activeJobs: number; applications: number };
    applicationBreakdown: { pending: number; accepted: number; rejected: number; withdrawn: number };
    daily: { karigars: Day[]; employers: Day[]; jobs: Day[]; applications: Day[] };
    calls: { today: number; booked: number };
    // Razorpay has never reached our webhook.
    razorpaySilent: boolean;
    today: string;
    // Cities with karigars enough to run job post ads.
    readyCities: { city: string; karigars: number; open_jobs: number }[];
    signupsByLocation: SignupLocation[];
    recentUsers: { id: number; name: string; contact: string; role: string; created_at: string; suspended_at: string | null }[];
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Overview', href: '/admin/overview' }] } });

const page = usePage();
const firstName = computed(() => ((page.props.auth as { user?: { name?: string } } | undefined)?.user?.name ?? '').split(' ')[0]);

const num = (n: number) => new Intl.NumberFormat('en-IN').format(n);
const inr = (n: number) => '₹' + num(Math.round(n));

// The dates are plain Indian calendar days; read as local so no browser shifts them.
const day = (iso: string, options: Intl.DateTimeFormatOptions = { day: 'numeric', month: 'short' }) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-IN', options);
const todayCount = (series: Day[]) => series[series.length - 1]?.count ?? 0;

const todayFacts = computed(() => [
    { label: 'New sign-ups', value: todayCount(props.daily.karigars) + todayCount(props.daily.employers), href: '/admin/users' },
    { label: 'Jobs posted', value: todayCount(props.daily.jobs), href: '/admin/jobs' },
    { label: 'Applications', value: todayCount(props.daily.applications), href: null },
    { label: 'KYC calls made', value: props.calls.today, href: '/admin/verification-calls', note: props.calls.booked ? `${num(props.calls.booked)} booked` : null },
]);

const figures = computed(() => [
    { label: 'Karigars', value: props.stats.workers, delta: props.deltas.workers, series: props.daily.karigars, note: null, href: '/admin/karigars' },
    { label: 'Employers', value: props.stats.employers, delta: props.deltas.employers, series: props.daily.employers, note: null, href: '/admin/employers' },
    { label: 'Active jobs', value: props.stats.activeJobs, delta: props.deltas.activeJobs, series: props.daily.jobs, note: `${num(props.stats.hiringJobs)} open to apply, ${num(props.stats.totalJobs)} in all`, href: '/admin/jobs' },
    { label: 'Applications', value: props.stats.applications, delta: props.deltas.applications, series: props.daily.applications, note: null, href: null },
]);

// A small line of the last 14 days, 100 x 28.
const spark = (series: Day[]) => {
    const top = Math.max(1, ...series.map((d) => d.count));

    return series.map((d, i) => `${i ? 'L' : 'M'}${((i / Math.max(1, series.length - 1)) * 100).toFixed(1)} ${(26 - (d.count / top) * 23).toFixed(1)}`).join(' ');
};

// --- New sign-ups, karigars and employers stacked ---
const hovered = ref<number | null>(null);
const days = computed(() => props.daily.karigars.map((d, i) => ({ date: d.date, karigars: d.count, employers: props.daily.employers[i]?.count ?? 0 })));
const joined = computed(() => days.value.reduce((sum, d) => sum + d.karigars + d.employers, 0));
// The axis ends on a round number, in whole people.
const axisTop = computed(() => {
    const most = Math.max(1, ...days.value.map((d) => d.karigars + d.employers));
    const unit = 10 ** Math.floor(Math.log10(most));

    return Math.max(2, [1, 2, 4, 6, 8, 10].map((m) => m * unit).find((n) => n >= most) ?? most);
});

// --- What came of the applications ---
const outcomes = computed(() => {
    const b = props.applicationBreakdown;
    const total = b.pending + b.accepted + b.rejected + b.withdrawn;

    return [
        { label: 'Waiting', value: b.pending },
        { label: 'Accepted', value: b.accepted },
        { label: 'Rejected', value: b.rejected },
        { label: 'Withdrawn', value: b.withdrawn },
    ].map((o) => ({ ...o, share: total ? Math.round((o.value / total) * 100) : 0 }));
});

const waiting = computed(() =>
    [
        { label: 'KYC to review', value: props.stats.pendingKyc, href: '/admin/kyc', icon: ShieldCheck },
        { label: 'Jobs to review', value: props.stats.jobsInReview, href: '/admin/jobs?status=review', icon: Briefcase },
        { label: 'Suspended accounts', value: props.stats.suspended, href: '/admin/users', icon: Ban },
    ].filter((w) => w.value > 0),
);

// Which states are open in the table (their cities show when open).
const openStates = ref<Set<string>>(new Set());
// Accounts with no city on their profile are listed too, but are not a city.
const namedCities = (s: { cities: { city: string }[] }) => s.cities.filter((c) => c.city !== 'Not given').length;
const toggleState = (state: string) => {
    const next = new Set(openStates.value);
    if (!next.delete(state)) {
        next.add(state);
    }
    openStates.value = next;
};

const initials = (name: string) =>
    name
        .split(' ')
        .map((p) => p[0])
        .filter(Boolean)
        .slice(0, 2)
        .join('')
        .toUpperCase();
</script>

<template>
    <Head title="Admin Overview" />

    <div class="overview flex w-full flex-col gap-5 p-4 md:p-6 lg:p-8">
        <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-1">
            <h1 class="font-display text-2xl font-semibold tracking-tight md:text-3xl">{{ firstName ? `Namaste, ${firstName}` : 'Overview' }}</h1>
            <p class="text-sm text-muted-foreground">{{ day(today, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) }}</p>
        </header>

        <!-- Money and today -->
        <section class="grid overflow-hidden rounded-xl bg-sidebar text-[hsl(38_40%_94%)] lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
            <div class="p-6 md:p-8">
                <p class="text-sm text-[hsl(32_16%_72%)]">Collected this month, with GST</p>
                <p class="mt-2 font-display text-5xl font-semibold tracking-tight md:text-6xl">{{ inr(stats.collectedThisMonth) }}</p>
                <dl class="mt-7 flex flex-wrap gap-x-10 gap-y-4 text-sm">
                    <div>
                        <dt class="text-[hsl(32_16%_72%)]">Last month</dt>
                        <dd class="mt-0.5 text-lg font-semibold tabular-nums">{{ inr(stats.collectedLastMonth) }}</dd>
                    </div>
                    <div>
                        <dt class="text-[hsl(32_16%_72%)]">Live plans</dt>
                        <dd class="mt-0.5 text-lg font-semibold tabular-nums">{{ num(stats.activeSubscriptions) }}</dd>
                    </div>
                    <div>
                        <dt class="text-[hsl(32_16%_72%)]">Their value per 30 days, before GST</dt>
                        <dd class="mt-0.5 text-lg font-semibold tabular-nums">{{ inr(stats.mrr) }}</dd>
                    </div>
                </dl>
            </div>
            <div class="border-t border-white/10 p-6 md:p-8 lg:border-t-0 lg:border-l">
                <p class="text-sm text-[hsl(32_16%_72%)]">Today</p>
                <ul class="mt-3 divide-y divide-white/10">
                    <li v-for="f in todayFacts" :key="f.label">
                        <component :is="f.href ? Link : 'div'" :href="f.href ?? undefined" class="group flex items-baseline justify-between gap-4 py-2.5" :class="f.href && 'hover:text-white'">
                            <span class="text-sm">{{ f.label }} <span v-if="f.note" class="ml-1 text-xs text-[hsl(32_16%_72%)]">{{ f.note }}</span></span>
                            <span class="text-xl font-semibold tabular-nums">{{ num(f.value) }}</span>
                        </component>
                    </li>
                </ul>
            </div>
        </section>

        <!-- Waiting for a decision -->
        <section class="flex flex-wrap items-center gap-2" aria-label="Waiting for you">
            <span class="mr-1 text-sm font-medium">Waiting for you</span>
            <Link
                v-for="w in waiting"
                :key="w.label"
                :href="w.href"
                class="inline-flex items-center gap-2 rounded-lg border bg-card py-1.5 pr-3 pl-2.5 text-sm transition hover:border-primary hover:text-primary"
            >
                <component :is="w.icon" class="size-4 text-primary" />
                {{ w.label }}
                <span class="font-semibold tabular-nums">{{ num(w.value) }}</span>
            </Link>
            <span v-if="waiting.length === 0" class="inline-flex items-center gap-1.5 text-sm text-muted-foreground"><CheckCircle2 class="size-4 text-emerald-600" /> Nothing. You are all caught up.</span>
        </section>

        <div v-if="razorpaySilent" class="flex items-start gap-3 rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-800 dark:text-amber-200" role="alert">
            <AlertTriangle class="mt-0.5 size-4 shrink-0" />
            <p>
                <span class="font-semibold">Plan renewals are not being recorded.</span>
                Razorpay has not sent us a payment message yet, so an employer can be charged for a renewal and still lose the plan. In Razorpay, open Webhooks and check that
                <span class="font-medium break-all">superkarigar.com/razorpay/webhook</span> is there and active, with the same secret as on the server (RAZORPAY_WEBHOOK_SECRET). This notice goes away after the first message.
            </p>
        </div>

        <Link
            v-if="readyCities.length"
            href="/admin/city-growth"
            class="flex items-start gap-3 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-4 text-sm text-emerald-900 transition hover:border-emerald-500/60 dark:text-emerald-100"
        >
            <Megaphone class="mt-0.5 size-4 shrink-0" />
            <span class="flex-1">
                <span class="font-semibold">Start job post ads here:</span>
                {{ readyCities.map((c) => `${c.city} (${num(c.karigars)} karigars, ${num(c.open_jobs)} open jobs)`).join(', ') }}
            </span>
            <ArrowRight class="mt-0.5 size-4 shrink-0" />
        </Link>

        <!-- The four totals, one joined panel -->
        <section class="grid overflow-hidden rounded-xl border bg-border sm:grid-cols-2 xl:grid-cols-4" style="gap: 1px">
            <component :is="f.href ? Link : 'div'" v-for="f in figures" :key="f.label" :href="f.href ?? undefined" class="flex flex-col bg-card p-5 transition" :class="f.href && 'hover:bg-accent/40'">
                <span class="text-sm text-muted-foreground">{{ f.label }}</span>
                <span class="mt-1.5 flex items-end justify-between gap-4">
                    <span class="font-display text-3xl font-semibold tracking-tight">{{ num(f.value) }}</span>
                    <svg viewBox="0 0 100 28" preserveAspectRatio="none" class="h-8 w-24 overflow-visible" fill="none" aria-hidden="true">
                        <path :d="spark(f.series)" stroke="var(--viz-1)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
                    </svg>
                </span>
                <span class="mt-2 text-xs text-muted-foreground">
                    <span v-if="f.delta > 0" class="font-semibold text-emerald-700 dark:text-emerald-300">+{{ num(f.delta) }} this week</span>
                    <template v-else>None new this week</template>
                    <template v-if="f.note"> · {{ f.note }}</template>
                </span>
            </component>
        </section>

        <div class="grid gap-5 xl:grid-cols-3">
            <!-- New sign-ups -->
            <section class="rounded-xl border bg-card p-6 xl:col-span-2">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold">New sign-ups</h2>
                        <p class="text-sm text-muted-foreground">{{ num(joined) }} in the last 14 days</p>
                    </div>
                    <div class="flex gap-4 text-xs text-muted-foreground">
                        <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-[3px] bg-(--viz-1)" /> Karigars</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-[3px] bg-(--viz-2)" /> Employers</span>
                    </div>
                </div>

                <div class="mt-6 flex gap-3" aria-hidden="true">
                    <div class="flex h-56 w-7 flex-col justify-between text-right text-xs text-muted-foreground tabular-nums">
                        <span class="-translate-y-1/2">{{ num(axisTop) }}</span><span>{{ num(axisTop / 2) }}</span><span class="translate-y-1/2">0</span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="relative h-56" @mouseleave="hovered = null">
                            <div v-for="line in [0, 50, 100]" :key="line" class="absolute inset-x-0 h-px bg-border" :style="{ top: `${line}%` }" />
                            <div class="absolute inset-0 flex">
                                <div v-for="(d, i) in days" :key="d.date" class="relative flex flex-1 items-end justify-center" @mouseenter="hovered = i" @click="hovered = i">
                                    <div class="flex h-full w-3/5 max-w-6 flex-col justify-end gap-0.5 transition-opacity" :class="hovered !== null && hovered !== i && 'opacity-40'">
                                        <div v-if="d.employers" class="rounded-t bg-(--viz-2)" :style="{ height: `${(d.employers / axisTop) * 100}%` }" />
                                        <div v-if="d.karigars" class="bg-(--viz-1)" :class="!d.employers && 'rounded-t'" :style="{ height: `${(d.karigars / axisTop) * 100}%` }" />
                                    </div>
                                    <div
                                        v-if="hovered === i"
                                        class="pointer-events-none absolute top-0 z-10 w-36 rounded-lg border bg-popover p-2.5 text-xs shadow-md"
                                        :class="i > days.length / 2 ? 'right-full' : 'left-full'"
                                    >
                                        <div class="font-semibold">{{ day(d.date, { weekday: 'short', day: 'numeric', month: 'short' }) }}</div>
                                        <div class="mt-1 flex justify-between"><span class="text-muted-foreground">Karigars</span><span class="font-semibold tabular-nums">{{ d.karigars }}</span></div>
                                        <div class="flex justify-between"><span class="text-muted-foreground">Employers</span><span class="font-semibold tabular-nums">{{ d.employers }}</span></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="mt-2 flex text-xs text-muted-foreground">
                            <span v-for="(d, i) in days" :key="d.date" class="flex-1 text-center whitespace-nowrap"><template v-if="(days.length - 1 - i) % 3 === 0">{{ day(d.date) }}</template></span>
                        </div>
                    </div>
                </div>
                <table class="sr-only">
                    <caption>New sign-ups per day</caption>
                    <thead><tr><th>Day</th><th>Karigars</th><th>Employers</th></tr></thead>
                    <tbody><tr v-for="d in days" :key="d.date"><td>{{ day(d.date) }}</td><td>{{ d.karigars }}</td><td>{{ d.employers }}</td></tr></tbody>
                </table>
            </section>

            <!-- What came of the applications -->
            <section class="flex flex-col rounded-xl border bg-card p-6">
                <h2 class="text-base font-semibold">Applications</h2>
                <p class="text-sm text-muted-foreground">{{ stats.applications ? 'Where they stand now' : 'None sent yet' }}</p>
                <dl class="mt-6 flex flex-1 flex-col justify-around gap-5">
                    <div v-for="o in outcomes" :key="o.label">
                        <div class="flex items-baseline justify-between text-sm">
                            <dt>{{ o.label }}</dt>
                            <dd class="tabular-nums"><span class="text-base font-semibold">{{ num(o.value) }}</span> <span class="ml-1 inline-block w-9 text-right text-xs text-muted-foreground">{{ o.share }}%</span></dd>
                        </div>
                        <div class="mt-1.5 h-1.5 rounded-full bg-muted"><div class="h-full rounded-full bg-(--viz-1)" :style="{ width: `${o.share}%` }" /></div>
                    </div>
                </dl>
            </section>
        </div>

        <div class="grid gap-5 xl:grid-cols-3">
        <!-- Sign-ups by state and city -->
        <div class="self-start overflow-hidden rounded-xl border bg-card xl:col-span-2">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b px-6 py-4">
                <h2 class="text-base font-semibold">Where they are</h2>
                <span class="text-xs text-muted-foreground">People by profile, jobs by the job’s own location</span>
            </div>
            <div class="grid grid-cols-[minmax(0,1fr)_3.75rem_4rem_2.5rem] sm:grid-cols-[minmax(0,1fr)_3.75rem_4rem_2.75rem_2.75rem] gap-x-3 border-b px-6 py-2 text-xs sm:gap-x-6 font-medium text-muted-foreground">
                <span>State and city</span>
                <span class="text-right">Karigars</span>
                <span class="text-right">Employers</span>
                <span class="hidden text-right sm:block" title="Karigars and employers together">Total</span>
                <span class="text-right">Jobs</span>
            </div>
            <div class="divide-y">
                <template v-for="s in signupsByLocation" :key="s.state">
                    <button
                        type="button"
                        class="grid w-full grid-cols-[minmax(0,1fr)_3.75rem_4rem_2.5rem] sm:grid-cols-[minmax(0,1fr)_3.75rem_4rem_2.75rem_2.75rem] items-center gap-x-3 px-6 py-3 text-left text-sm transition hover:bg-muted/50 sm:gap-x-6"
                        :aria-expanded="openStates.has(s.state)"
                        @click="toggleState(s.state)"
                    >
                        <span class="flex items-center gap-2 font-medium">
                            <ChevronUp v-if="openStates.has(s.state)" class="size-4 text-muted-foreground" />
                            <ChevronDown v-else class="size-4 text-muted-foreground" />
                            {{ s.state }}
                            <span v-if="namedCities(s)" class="text-xs font-normal text-muted-foreground">{{ namedCities(s) }} {{ namedCities(s) === 1 ? 'city' : 'cities' }}</span>
                        </span>
                        <span class="text-right tabular-nums">{{ s.karigars }}</span>
                        <span class="text-right tabular-nums">{{ s.employers }}</span>
                        <span class="hidden text-right font-semibold tabular-nums sm:block">{{ s.total }}</span>
                        <span class="text-right tabular-nums">{{ s.jobs }}</span>
                    </button>
                    <template v-if="openStates.has(s.state)">
                        <div
                            v-for="c in s.cities"
                            :key="`${s.state}-${c.city}`"
                            class="grid grid-cols-[minmax(0,1fr)_3.75rem_4rem_2.5rem] sm:grid-cols-[minmax(0,1fr)_3.75rem_4rem_2.75rem_2.75rem] items-center gap-x-3 bg-muted/30 py-2 pr-6 pl-12 text-xs sm:gap-x-6"
                        >
                            <span>{{ c.city }}</span>
                            <span class="text-right tabular-nums">{{ c.karigars }}</span>
                            <span class="text-right tabular-nums">{{ c.employers }}</span>
                            <span class="hidden text-right font-semibold tabular-nums sm:block">{{ c.total }}</span>
                            <span class="text-right tabular-nums">{{ c.jobs }}</span>
                        </div>
                    </template>
                </template>
                <div v-if="signupsByLocation.length === 0" class="px-6 py-12 text-center text-sm text-muted-foreground">
                    No sign-ups yet.
                </div>
            </div>
        </div>

            <!-- The newest accounts -->
            <section class="self-start overflow-hidden rounded-xl border bg-card">
                <div class="flex items-center justify-between border-b px-6 py-4">
                    <h2 class="text-base font-semibold">Just joined</h2>
                    <Link href="/admin/users" class="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline">All users <ArrowRight class="size-3.5" /></Link>
                </div>
                <ul class="divide-y">
                    <li v-for="u in recentUsers" :key="u.id" class="flex items-center gap-3 px-6 py-3">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-accent text-xs font-semibold text-accent-foreground">{{ initials(u.name) }}</span>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium">{{ u.name }}</div>
                            <div class="truncate text-xs text-muted-foreground">{{ u.contact }}</div>
                        </div>
                        <div class="shrink-0 text-right text-xs">
                            <div class="font-medium capitalize" :class="u.suspended_at && 'text-rose-600 dark:text-rose-400'">{{ u.suspended_at ? 'Suspended' : u.role === 'worker' ? 'Karigar' : u.role }}</div>
                            <div class="text-muted-foreground">{{ adminDateTime(u.created_at) }}</div>
                        </div>
                    </li>
                </ul>
                <p v-if="recentUsers.length === 0" class="px-6 py-12 text-center text-sm text-muted-foreground">No one has joined yet.</p>
            </section>
        </div>
    </div>
</template>

<style scoped>
/* Checked for colour-blind separation and contrast on the card, light and dark. */
.overview {
    --viz-1: #bf3a16;
    --viz-2: #257de0;
}

.dark .overview {
    --viz-1: #e0633a;
    --viz-2: #338ced;
}
</style>
