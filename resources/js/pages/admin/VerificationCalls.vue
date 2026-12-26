<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, CalendarClock, ChevronDown, PhoneCall, Search, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AdminPager from '@/components/AdminPager.vue';
import PageHeader from '@/components/PageHeader.vue';

type Paginated<T> = { data: T[]; links: { url: string | null; label: string; active: boolean }[] };

interface CallRow {
    id: number;
    status: string;
    outcome: string | null;
    kyc_state: 'not_started' | 'rejected';
    source: 'auto' | 'admin' | 'retry';
    requested_by: string | null;
    attempt: number;
    language: string;
    summary: string | null;
    transcript: string | null;
    failure_reason: string | null;
    duration_seconds: number | null;
    scheduled_at: string | null;
    started_at: string | null;
    ended_at: string | null;
    can_cancel: boolean;
    created_at: string | null;
    user: { id: number; name: string; phone: string | null; role: string } | null;
}

interface AccountRow {
    id: number;
    name: string;
    phone: string | null;
    role: 'worker' | 'employer';
    state: 'not_started' | 'rejected';
    remarks: string | null;
    opted_out: boolean;
    signed_up_at: string | null;
    calls_count: number;
    last_call: CallRow | null;
}

interface Settings {
    timing: 'instant' | 'delay' | 'next_day';
    delay_minutes: number;
    next_day_at: string;
    attempts: number;
    retry_minutes: number;
    enabled: boolean;
    since: string | null;
    window: { start: string; end: string };
}

interface Summary {
    calls: number;
    people: number;
    today: number;
    booked: number;
    next_booked_at: string | null;
    ringing: number;
    picked_up: number;
    not_picked: number;
    failed: number;
    outcomes: Record<'will_verify' | 'needs_help' | 'callback_later' | 'not_interested' | 'unclear', number>;
}

const props = defineProps<{
    tab: 'accounts' | 'calls';
    filterRole: 'all' | 'worker' | 'employer';
    search: string;
    result: 'all' | 'booked' | 'ringing' | 'picked_up' | 'not_picked' | 'failed';
    accounts: Paginated<AccountRow> | null;
    notListed: { id: number; name: string; phone: string | null; role: string; reason: string }[];
    calls: Paginated<CallRow> | null;
    summary: Summary;
    settings: Settings;
    dialling: boolean;
    verificationEnabled: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Admin — AI Verification Calls', href: '/admin/verification-calls' }] },
});

const term = ref(props.search);
const open = ref<number | null>(null);
const calling = ref<number | null>(null);

const go = (changes: Record<string, string | null>) => {
    const current: Record<string, string | null> = {
        tab: props.tab === 'accounts' ? null : props.tab,
        role: props.filterRole === 'all' ? null : props.filterRole,
        result: props.result === 'all' ? null : props.result,
        q: term.value.trim() || null,
        ...changes,
    };

    router.get('/admin/verification-calls', Object.fromEntries(Object.entries(current).filter(([, v]) => v)) as Record<string, string>, {
        preserveState: true,
    });
};

// Clearing the box (its ✕, or deleting the text) drops the search at once.
watch(term, (value) => {
    if (value.trim() === '' && props.search !== '') {
        go({ q: null });
    }
});

const call = (row: AccountRow) => {
    calling.value = row.id;
    router.post(`/admin/verification-calls/${row.id}`, {}, { preserveScroll: true, onFinish: () => (calling.value = null) });
};

const cancel = (row: CallRow) => {
    if (!window.confirm(`Cancel the call to ${row.user?.name ?? 'this account'} booked for ${date(row.scheduled_at)}?`)) {
        return;
    }

    router.post(`/admin/verification-calls/calls/${row.id}/cancel`, {}, { preserveScroll: true });
};

// Settings form. Delay is typed in a number with a unit; it is stored in minutes.
const unitFor = (minutes: number): { value: number; unit: 'minutes' | 'hours' | 'days' } => {
    if (minutes > 0 && minutes % 1440 === 0) return { value: minutes / 1440, unit: 'days' };
    if (minutes > 0 && minutes % 60 === 0) return { value: minutes / 60, unit: 'hours' };

    return { value: minutes, unit: 'minutes' };
};

const startingUnit = unitFor(props.settings.delay_minutes);

const form = useForm({
    enabled: props.settings.enabled,
    timing: props.settings.timing,
    delay_value: startingUnit.value,
    delay_unit: startingUnit.unit as 'minutes' | 'hours' | 'days',
    next_day_at: props.settings.next_day_at,
    attempts: props.settings.attempts,
    retry_minutes: props.settings.retry_minutes,
});

const unitMinutes = { minutes: 1, hours: 60, days: 1440 } as const;

// The server checks the stored minutes, so its message is keyed by that name, not by the typed value.
const delayError = computed(() => (form.errors as Record<string, string | undefined>).delay_minutes);

// The longest first-call delay the server takes: 7 days, whichever unit is typed.
const delayMax = computed(() => ({ minutes: 10080, hours: 168, days: 7 })[form.delay_unit]);

// Any other refused field is listed under the form, so a refused save never fails silently.
const otherErrors = computed(() =>
    Object.entries(form.errors as Record<string, string | undefined>)
        .filter(([field]) => field !== 'delay_minutes')
        .map(([, message]) => message),
);

const saveSettings = () => {
    form
        .transform((data) => ({
            enabled: data.enabled,
            timing: data.timing,
            delay_minutes: Math.round(Number(data.delay_value) * unitMinutes[data.delay_unit]),
            next_day_at: data.next_day_at,
            attempts: data.attempts,
            retry_minutes: data.retry_minutes,
        }))
        .patch('/admin/verification-calls/settings', { preserveScroll: true });
};

const date = (iso: string | null) =>
    iso ? new Date(iso).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', timeZone: 'Asia/Kolkata' }) : '';

const timeOnly = (hhmm: string) => {
    const [h, m] = hhmm.split(':').map(Number);
    const period = h >= 12 ? 'PM' : 'AM';
    const hour = h % 12 === 0 ? 12 : h % 12;

    return `${hour}:${String(m).padStart(2, '0')} ${period}`;
};

const minutesText = (m: number) => {
    if (m % 1440 === 0) return `${m / 1440} day${m / 1440 === 1 ? '' : 's'}`;
    if (m % 60 === 0) return `${m / 60} hour${m / 60 === 1 ? '' : 's'}`;

    return `${m} minutes`;
};

// The rule in one plain sentence, so the admin can read what will happen.
const howItRuns = computed(() => {
    const s = props.settings;
    const when =
        s.timing === 'instant'
            ? 'right after sign-up'
            : s.timing === 'delay'
              ? `${minutesText(s.delay_minutes)} after sign-up`
              : `the next day at ${timeOnly(s.next_day_at)}`;

    return `A new karigar or employer whose KYC is not done gets a call ${when}, between ${timeOnly(s.window.start)} and ${timeOnly(s.window.end)} IST. If nobody picks up, it is tried again after ${minutesText(s.retry_minutes)}, up to ${s.attempts} ${s.attempts === 1 ? 'try' : 'tries'} in all. A rejected account is called on the same rule, counted from the rejection.`;
});

const stateLabel = { not_started: 'KYC not started', rejected: 'KYC rejected' } as const;

const outcomeLabel: Record<string, string> = {
    will_verify: 'Will verify',
    needs_help: 'Needs help',
    not_interested: 'Not interested',
    callback_later: 'Call back later',
    unclear: 'Unclear',
};

const statusLabel: Record<string, string> = {
    scheduled: 'Booked',
    queued: 'Queued',
    dialing: 'Ringing',
    in_progress: 'On the line',
    completed: 'Picked up',
    no_answer: 'No answer',
    busy: 'Busy',
    failed: 'Failed',
    cancelled: 'Cancelled',
};

const failureLabel: Record<string, string> = {
    cancelled_by_admin: 'Cancelled by an admin',
    account_gone: 'Account was deleted',
    opted_out: 'Karigar turned AI calls off',
    nothing_to_explain: 'Verified or under review by now',
    no_phone: 'No phone number',
    already_calling: 'Another call was already booked',
    dial_failed: 'The line did not connect',
};

const pill = (call: CallRow) => {
    if (call.outcome === 'will_verify') return 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-300';
    if (call.outcome === 'needs_help') return 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-300';
    if (['failed', 'cancelled', 'no_answer', 'busy'].includes(call.status) || call.outcome === 'not_interested')
        return 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300';

    return 'bg-muted text-muted-foreground ring-border';
};

const callText = (call: CallRow) => {
    if (call.outcome) return outcomeLabel[call.outcome] ?? call.outcome;

    return statusLabel[call.status] ?? call.status;
};

const minutes = (s: number | null) => (s === null ? '' : s < 60 ? `${s}s` : `${Math.floor(s / 60)}m ${s % 60}s`);

const sourceText = (c: CallRow) => {
    if (c.source === 'admin') return `Rung by ${c.requested_by ?? 'an admin'}`;
    if (c.source === 'retry') return `Try ${c.attempt} (retry)`;

    return c.attempt > 1 ? `Try ${c.attempt}` : 'Automatic';
};

</script>

<template>
    <Head title="Admin — AI Verification Calls" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader
            :icon="PhoneCall"
            title="AI Verification Calls"
            description="Karigars and employers whose KYC is not done get a call that explains, step by step, how to verify. Here is when they are called and what came of it."
        />

        <div v-if="!dialling" class="flex items-start gap-3 rounded-2xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-800 dark:text-amber-200">
            <AlertTriangle class="mt-0.5 size-4 shrink-0" />
            <p>No voice provider is set up here, so calls are recorded but nobody's phone rings.</p>
        </div>

        <!-- What happened so far -->
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-8">
            <div class="rounded-2xl border bg-card p-4">
                <div class="text-xs text-muted-foreground">Booked, not rung yet</div>
                <div class="mt-1 text-2xl font-bold">{{ summary.booked }}</div>
                <div class="mt-0.5 text-xs text-muted-foreground">
                    <template v-if="summary.next_booked_at">next {{ date(summary.next_booked_at) }}</template>
                    <template v-else>none queued</template>
                </div>
            </div>
            <div class="rounded-2xl border bg-card p-4">
                <div class="text-xs text-muted-foreground">People called</div>
                <div class="mt-1 text-2xl font-bold">{{ summary.people }}</div>
                <div class="mt-0.5 text-xs text-muted-foreground">{{ summary.calls }} calls in all</div>
            </div>
            <div class="rounded-2xl border bg-card p-4">
                <div class="text-xs text-muted-foreground">Calls today</div>
                <div class="mt-1 text-2xl font-bold">{{ summary.today }}</div>
                <div class="mt-0.5 text-xs text-muted-foreground">{{ summary.ringing }} ringing now</div>
            </div>
            <div class="rounded-2xl border bg-card p-4">
                <div class="text-xs text-muted-foreground">Picked up</div>
                <div class="mt-1 text-2xl font-bold text-emerald-700 dark:text-emerald-300">{{ summary.picked_up }}</div>
                <div class="mt-0.5 text-xs text-muted-foreground">talked to the AI</div>
            </div>
            <div class="rounded-2xl border bg-card p-4">
                <div class="text-xs text-muted-foreground">Not picked up</div>
                <div class="mt-1 text-2xl font-bold">{{ summary.not_picked }}</div>
                <div class="mt-0.5 text-xs text-muted-foreground">no answer or busy</div>
            </div>
            <div class="rounded-2xl border bg-card p-4">
                <div class="text-xs text-muted-foreground">Failed or cancelled</div>
                <div class="mt-1 text-2xl font-bold">{{ summary.failed }}</div>
                <div class="mt-0.5 text-xs text-muted-foreground">line error or stopped</div>
            </div>
            <div class="rounded-2xl border bg-card p-4 md:col-span-2 xl:col-span-2">
                <div class="text-xs text-muted-foreground">What they said (picked-up calls)</div>
                <div class="mt-2 flex flex-wrap gap-1.5 text-xs">
                    <span class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-emerald-700 ring-1 ring-emerald-500/20 dark:text-emerald-300">Will verify {{ summary.outcomes.will_verify }}</span>
                    <span class="rounded-full bg-amber-500/10 px-2 py-0.5 text-amber-700 ring-1 ring-amber-500/20 dark:text-amber-300">Needs help {{ summary.outcomes.needs_help }}</span>
                    <span class="rounded-full bg-muted px-2 py-0.5 text-muted-foreground ring-1 ring-border">Call back {{ summary.outcomes.callback_later }}</span>
                    <span class="rounded-full bg-rose-500/10 px-2 py-0.5 text-rose-600 ring-1 ring-rose-500/20 dark:text-rose-300">Not interested {{ summary.outcomes.not_interested }}</span>
                    <span class="rounded-full bg-muted px-2 py-0.5 text-muted-foreground ring-1 ring-border">Unclear {{ summary.outcomes.unclear }}</span>
                </div>
            </div>
        </div>

        <!-- The rule, and the switch that turns it on -->
        <form class="rounded-2xl border bg-card p-5" @submit.prevent="saveSettings">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <CalendarClock class="size-4 text-primary" />
                        <h2 class="font-semibold">When the AI calls</h2>
                        <span
                            class="rounded-full px-2 py-0.5 text-xs ring-1"
                            :class="settings.enabled ? 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-300' : 'bg-muted text-muted-foreground ring-border'"
                        >
                            {{ settings.enabled ? 'Automatic calls on' : 'Automatic calls off' }}
                        </span>
                    </div>
                    <p class="mt-2 text-sm text-muted-foreground">{{ howItRuns }}</p>
                    <p v-if="settings.since" class="mt-1 text-xs text-muted-foreground">Only accounts that signed up after {{ date(settings.since) }} are called automatically.</p>
                </div>
                <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-medium">
                    <input v-model="form.enabled" type="checkbox" class="size-4 accent-primary" />
                    Automatic calls on
                </label>
            </div>

            <div class="mt-5 grid gap-5 md:grid-cols-2 xl:grid-cols-3">
                <fieldset class="space-y-2.5 text-sm">
                    <legend class="mb-1 font-medium">First call</legend>
                    <label class="flex items-center gap-2">
                        <input v-model="form.timing" type="radio" value="instant" class="accent-primary" />
                        Right after sign-up <span class="text-xs text-muted-foreground">(within 5 minutes, inside calling hours)</span>
                    </label>
                    <label class="flex flex-wrap items-center gap-2">
                        <input v-model="form.timing" type="radio" value="delay" class="accent-primary" />
                        After
                        <input v-model.number="form.delay_value" type="number" min="0" :max="delayMax" class="w-20 rounded-lg border bg-background px-2 py-1" :disabled="form.timing !== 'delay'" />
                        <select v-model="form.delay_unit" class="rounded-lg border bg-background px-2 py-1" :disabled="form.timing !== 'delay'">
                            <option value="minutes">minutes</option>
                            <option value="hours">hours</option>
                            <option value="days">days</option>
                        </select>
                    </label>
                    <label class="flex flex-wrap items-center gap-2">
                        <input v-model="form.timing" type="radio" value="next_day" class="accent-primary" />
                        The next day at
                        <input v-model="form.next_day_at" type="time" class="rounded-lg border bg-background px-2 py-1" :disabled="form.timing !== 'next_day'" />
                    </label>
                    <p v-if="delayError" class="text-xs text-rose-600">{{ delayError }}</p>
                </fieldset>

                <div class="space-y-2.5 text-sm">
                    <label class="block font-medium">
                        Tries in all
                        <input v-model.number="form.attempts" type="number" min="1" max="5" class="mt-1.5 w-24 rounded-lg border bg-background px-2 py-1.5" />
                        <span class="ml-1 text-xs text-muted-foreground">(1 to 5, counting the first)</span>
                    </label>
                    <label class="block font-medium">
                        Wait before the next try
                        <input v-model.number="form.retry_minutes" type="number" min="15" max="1440" class="mt-1.5 w-24 rounded-lg border bg-background px-2 py-1.5" />
                        <span class="ml-1 text-xs text-muted-foreground">minutes</span>
                    </label>
                    <p class="text-xs text-muted-foreground">
                        Calls go out only between {{ timeOnly(settings.window.start) }} and {{ timeOnly(settings.window.end) }} IST, the calling hours in Settings. A call due outside them waits for the next opening.
                    </p>
                </div>

                <div class="flex items-end">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-primary/90 disabled:opacity-50"
                    >
                        Save timing
                    </button>
                    <ul v-if="otherErrors.length" class="mt-2 space-y-1 text-xs text-rose-600">
                        <li v-for="(message, i) in otherErrors" :key="i">{{ message }}</li>
                    </ul>
                </div>
            </div>
        </form>

        <div v-if="!verificationEnabled" class="rounded-2xl border bg-card px-5 py-6 text-sm text-muted-foreground">KYC verification is switched off in Settings, so there is nobody to call.</div>

        <div class="flex flex-wrap items-center gap-2">
            <button
                v-for="t in [
                    { key: 'accounts', label: 'Need verification' },
                    { key: 'calls', label: 'Every call and its result' },
                ]"
                :key="t.key"
                class="rounded-full px-4 py-1.5 text-sm font-medium transition"
                :class="tab === t.key ? 'bg-primary text-white shadow-md shadow-orange-600/25' : 'border bg-card text-muted-foreground hover:bg-muted'"
                @click="go({ tab: t.key === 'accounts' ? null : t.key })"
            >
                {{ t.label }}
            </button>
            <span class="mx-1 h-6 w-px bg-border" />
            <button
                v-for="r in ['all', 'worker', 'employer'] as const"
                :key="r"
                class="rounded-full px-4 py-1.5 text-sm font-medium transition"
                :class="filterRole === r ? 'bg-foreground text-background' : 'border bg-card text-muted-foreground hover:bg-muted'"
                @click="go({ role: r === 'all' ? null : r })"
            >
                {{ r === 'all' ? 'Everyone' : r === 'worker' ? 'Karigars' : 'Employers' }}
            </button>
            <form class="relative ml-auto w-full sm:w-64" @submit.prevent="go({})">
                <Search class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <input
                    v-model="term"
                    type="search"
                    placeholder="Name or phone"
                    class="w-full rounded-full border bg-background py-1.5 pr-3 pl-9 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                />
            </form>
        </div>

        <!-- Accounts with KYC still to do -->
        <div v-if="accounts" class="overflow-hidden rounded-2xl border bg-card">
            <div v-if="accounts.data.length === 0 && notListed.length > 0" class="px-5 py-8 text-sm">
                <p class="mb-3 text-center text-muted-foreground">Nobody to call for “{{ search }}”. These accounts match, but are not on the list:</p>
                <ul class="mx-auto max-w-xl divide-y rounded-xl border">
                    <li v-for="row in notListed" :key="row.id" class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5">
                        <span class="font-medium">{{ row.name }}</span>
                        <span class="text-muted-foreground">{{ row.phone }}</span>
                        <span class="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">{{ row.role === 'worker' ? 'Karigar' : row.role === 'employer' ? 'Employer' : row.role }}</span>
                        <span class="w-full text-xs text-muted-foreground sm:ml-auto sm:w-auto">{{ row.reason }}</span>
                    </li>
                </ul>
            </div>
            <div v-else-if="accounts.data.length === 0" class="px-5 py-16 text-center text-sm text-muted-foreground">
                {{ search ? `No account matches “${search}”.` : 'Everyone in this filter has sent their KYC.' }}
            </div>
            <ul v-else class="divide-y">
                <li v-for="row in accounts.data" :key="row.id" class="flex flex-wrap items-center gap-3 px-5 py-3.5">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <Link :href="`/admin/${row.role === 'worker' ? 'karigars' : 'employers'}/${row.id}`" class="font-medium text-primary hover:underline">{{ row.name }}</Link>
                            <span class="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">{{ row.role === 'worker' ? 'Karigar' : 'Employer' }}</span>
                            <span
                                class="rounded-full px-2 py-0.5 text-xs ring-1"
                                :class="row.state === 'rejected' ? 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300' : 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-300'"
                            >
                                {{ stateLabel[row.state] }}
                            </span>
                        </div>
                        <div class="mt-0.5 text-sm text-muted-foreground">
                            {{ row.phone ?? 'No phone' }} · signed up {{ date(row.signed_up_at) }}
                            <template v-if="row.state === 'rejected' && row.remarks"> · reason: {{ row.remarks }}</template>
                        </div>
                        <div class="mt-1 flex flex-wrap items-center gap-2 text-xs">
                            <template v-if="row.last_call">
                                <span class="rounded-full px-2 py-0.5 ring-1" :class="pill(row.last_call)">
                                    {{ row.last_call.status === 'scheduled' ? `Booked for ${date(row.last_call.scheduled_at)}` : `Last call: ${callText(row.last_call)}` }}
                                </span>
                                <span class="text-muted-foreground">{{ date(row.last_call.created_at) }} · {{ row.calls_count }} {{ row.calls_count === 1 ? 'call' : 'calls' }} so far</span>
                            </template>
                            <span v-else class="text-muted-foreground">Not called yet</span>
                        </div>
                    </div>
                    <span v-if="row.opted_out" class="text-xs text-muted-foreground">Turned AI calls off</span>
                    <button
                        v-else
                        :disabled="calling === row.id || !row.phone"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-primary/90 disabled:opacity-40"
                        @click="call(row)"
                    >
                        <PhoneCall class="size-3.5" /> {{ calling === row.id ? 'Calling…' : 'Call now' }}
                    </button>
                </li>
            </ul>
        </div>

        <!-- Every call and its result -->
        <template v-if="calls">
            <div class="flex flex-wrap gap-2">
                <button
                    v-for="b in [
                        { key: 'all', label: 'All' },
                        { key: 'booked', label: 'Booked' },
                        { key: 'ringing', label: 'Ringing' },
                        { key: 'picked_up', label: 'Picked up' },
                        { key: 'not_picked', label: 'Not picked up' },
                        { key: 'failed', label: 'Failed or cancelled' },
                    ]"
                    :key="b.key"
                    class="rounded-full px-3 py-1 text-xs font-medium transition"
                    :class="result === b.key ? 'bg-foreground text-background' : 'border bg-card text-muted-foreground hover:bg-muted'"
                    @click="go({ result: b.key === 'all' ? null : b.key })"
                >
                    {{ b.label }}
                </button>
            </div>

            <div class="overflow-hidden rounded-2xl border bg-card">
                <div v-if="calls.data.length === 0" class="px-5 py-16 text-center text-sm text-muted-foreground">No calls match.</div>
                <ul v-else class="divide-y">
                    <li v-for="c in calls.data" :key="c.id" class="px-5 py-3.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <Link
                                v-if="c.user"
                                :href="`/admin/${c.user.role === 'worker' ? 'karigars' : 'employers'}/${c.user.id}`"
                                class="font-medium text-primary hover:underline"
                            >{{ c.user.name }}</Link>
                            <span v-else class="font-medium">Deleted account</span>
                            <span v-if="c.user" class="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">{{ c.user.role === 'worker' ? 'Karigar' : 'Employer' }}</span>
                            <span class="rounded-full px-2 py-0.5 text-xs ring-1" :class="pill(c)">{{ callText(c) }}</span>
                            <span v-if="c.duration_seconds" class="text-xs text-muted-foreground">talked {{ minutes(c.duration_seconds) }}</span>
                        </div>

                        <div class="mt-1 grid gap-x-5 gap-y-0.5 text-xs text-muted-foreground sm:grid-cols-2 xl:grid-cols-4">
                            <span>{{ stateLabel[c.kyc_state] }} · {{ sourceText(c) }}</span>
                            <span v-if="c.scheduled_at">Booked for {{ date(c.scheduled_at) }}</span>
                            <span v-if="c.started_at">Rang at {{ date(c.started_at) }}</span>
                            <span v-if="c.ended_at">Ended {{ date(c.ended_at) }}</span>
                        </div>
                        <p v-if="c.user?.phone" class="mt-0.5 text-xs text-muted-foreground">{{ c.user.phone }}</p>

                        <p v-if="c.summary" class="mt-2 text-sm">{{ c.summary }}</p>
                        <p v-else-if="c.failure_reason" class="mt-2 text-sm text-muted-foreground">Why: {{ failureLabel[c.failure_reason] ?? c.failure_reason.replaceAll('_', ' ') }}</p>

                        <div class="mt-2 flex flex-wrap items-center gap-3">
                            <button
                                v-if="c.transcript"
                                class="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                                @click="open = open === c.id ? null : c.id"
                            >
                                <ChevronDown class="size-3.5 transition" :class="open === c.id && 'rotate-180'" />
                                {{ open === c.id ? 'Hide conversation' : 'Show conversation' }}
                            </button>
                            <button
                                v-if="c.can_cancel"
                                class="inline-flex items-center gap-1 rounded-lg border border-rose-500/30 px-2.5 py-1 text-xs font-medium text-rose-600 hover:bg-rose-500/10"
                                @click="cancel(c)"
                            >
                                <X class="size-3.5" /> Cancel this call
                            </button>
                        </div>
                        <pre v-if="open === c.id" class="mt-2 max-h-96 overflow-auto rounded-xl bg-muted p-3 text-xs whitespace-pre-wrap">{{ c.transcript }}</pre>
                    </li>
                </ul>
            </div>
        </template>

        <AdminPager v-if="accounts ?? calls" :paginator="(accounts ?? calls)!" :noun="accounts ? 'accounts' : 'calls'" />
    </div>
</template>
