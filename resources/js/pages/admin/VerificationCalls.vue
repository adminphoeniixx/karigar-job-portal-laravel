<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, CalendarClock, ChevronDown, Pencil, PhoneCall, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminFilterBar from '@/components/AdminFilterBar.vue';
import AdminPager from '@/components/AdminPager.vue';
import DateRangeFilter from '@/components/DateRangeFilter.vue';
import FilterSearch from '@/components/FilterSearch.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useAdminAccess } from '@/composables/useAdminAccess';
import { useListFilters } from '@/composables/useListFilters';
import { adminDateTime } from '@/lib/adminDate';

type Paginated<T> = { data: T[]; links: { url: string | null; label: string; active: boolean }[]; total?: number };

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
    recording_url: string | null;
    response: 'positive' | 'neutral' | 'negative' | null;
    problems: string[];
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
    // When the next call goes, or why none is coming.
    next_call: { state: string; label: string };
}

interface Analysis {
    rung: number;
    talked: number;
    responses: Record<'positive' | 'neutral' | 'negative', number>;
    problems: { key: string; label: string; count: number }[];
    people: number;
    sent_kyc: number;
    can_report: boolean;
    report: { overview: string; problems: { title: string; calls: number; fix: string }[]; do_first: string; calls: number; written_at: string } | null;
}

interface Settings {
    timing: 'instant' | 'delay' | 'next_day';
    delay_minutes: number;
    next_day_at: string;
    attempts: number;
    retry_minutes: number;
    enabled: boolean;
    include_older: boolean;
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
    tab: 'accounts' | 'calls' | 'analysis';
    filterRole: 'all' | 'worker' | 'employer';
    search: string;
    result: 'all' | 'booked' | 'ringing' | 'picked_up' | 'not_picked' | 'failed';
    dates: { from: string | null; to: string | null };
    accounts: Paginated<AccountRow> | null;
    notListed: { id: number; name: string; phone: string | null; role: string; reason: string }[];
    calls: Paginated<CallRow> | null;
    summary: Summary;
    analysis: Analysis | null;
    settings: Settings;
    // The saved rule in words: "The call goes 1 day after sign-up, between ..."
    rule: { on: boolean; when: string; text: string };
    dialling: boolean;
    verificationEnabled: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'AI Verification Calls', href: '/admin/verification-calls' }] },
});

const { canManage } = useAdminAccess();

const open = ref<number | null>(null);
const calling = ref<number | null>(null);

const { form: filter, countOf } = useListFilters('/admin/verification-calls', ['tab', 'role', 'result', 'q', 'from', 'to'] as const, {
    tab: props.tab === 'accounts' ? '' : props.tab,
    role: props.filterRole === 'all' ? '' : props.filterRole,
    result: props.result === 'all' ? '' : props.result,
    q: props.search,
    ...props.dates,
});

const clearBox = () => Object.assign(filter, { q: '', from: '', to: '' });

// The two lists mean different things by a day (signed up, called), so it does not carry over.
const showTab = (tab: string) => Object.assign(filter, { tab: tab === 'accounts' ? '' : tab, result: '', from: '', to: '' });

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

// Settings form, in a dialog. Delay is typed in a number with a unit; it is stored in minutes.
const unitFor = (minutes: number): { value: number; unit: 'minutes' | 'hours' | 'days' } => {
    if (minutes > 0 && minutes % 1440 === 0) return { value: minutes / 1440, unit: 'days' };
    if (minutes > 0 && minutes % 60 === 0) return { value: minutes / 60, unit: 'hours' };

    return { value: minutes, unit: 'minutes' };
};

const startingUnit = unitFor(props.settings.delay_minutes);

const form = useForm({
    enabled: props.settings.enabled,
    include_older: props.settings.include_older,
    timing: props.settings.timing,
    delay_value: startingUnit.value,
    delay_unit: startingUnit.unit as 'minutes' | 'hours' | 'days',
    next_day_at: props.settings.next_day_at,
    attempts: props.settings.attempts,
    retry_minutes: props.settings.retry_minutes,
});

const timingOpen = ref(false);

const openTiming = () => {
    form.reset();
    form.clearErrors();
    timingOpen.value = true;
};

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
            include_older: data.include_older,
            timing: data.timing,
            delay_minutes: Math.round(Number(data.delay_value) * unitMinutes[data.delay_unit]),
            next_day_at: data.next_day_at,
            attempts: data.attempts,
            retry_minutes: data.retry_minutes,
        }))
        .patch('/admin/verification-calls/settings', {
            preserveScroll: true,
            onSuccess: () => {
                form.defaults();
                timingOpen.value = false;
            },
        });
};

const date = (iso: string | null) => adminDateTime(iso, '');

const timeOnly = (hhmm: string) => {
    const [h, m] = hhmm.split(':').map(Number);
    const period = h >= 12 ? 'PM' : 'AM';
    const hour = h % 12 === 0 ? 12 : h % 12;

    return `${hour}:${String(m).padStart(2, '0')} ${period}`;
};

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
    worker_unavailable: 'Karigar is not available for work',
    nothing_to_explain: 'Verified or under review by now',
    no_phone: 'No phone number',
    already_calling: 'Another call was already booked',
    dial_failed: 'The voice server did not answer, so the phone never rang',
    no_report: 'The voice server sent no result for this call',
    no_answer: 'Nobody picked up, or the phone was off',
    answer_timeout: 'Nobody picked up',
    busy: 'On another call',
    declined: 'They cut the call',
    empty_transcript: 'Picked up, but nothing was said',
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

const responseLook = {
    positive: { label: 'Positive', class: 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-300' },
    neutral: { label: 'Neutral', class: 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-300' },
    negative: { label: 'Negative', class: 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300' },
} as const;

const responses = ['positive', 'neutral', 'negative'] as const;

const share = (n: number, of: number) => (of > 0 ? Math.round((n / of) * 100) : 0);

const writingReport = ref(false);

const writeReport = () => {
    router.post('/admin/verification-calls/report', {}, {
        preserveScroll: true,
        onStart: () => (writingReport.value = true),
        onFinish: () => (writingReport.value = false),
    });
};

const minutes = (s: number | null) => (s === null ? '' : s < 60 ? `${s}s` : `${Math.floor(s / 60)}m ${s % 60}s`);

const sourceText = (c: CallRow) => {
    // A call that never reached the line was only booked.
    if (c.source === 'admin') return `${c.started_at ? 'Rung' : 'Booked'} by ${c.requested_by ?? 'an admin'}`;
    if (c.source === 'retry') return `Try ${c.attempt} (retry)`;

    return c.attempt > 1 ? `Try ${c.attempt}` : 'Automatic';
};

</script>

<template>
    <Head title="AI Verification Calls" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader
            :icon="PhoneCall"
            title="AI Verification Calls"
            description="Karigars and employers whose KYC is not done get a call that explains, step by step, how to verify. Here is when they are called and what came of it."
            :count="(accounts ?? calls)?.total"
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

        <!-- When the calls go: ON or OFF first, then the rule. The form opens from the button. -->
        <section class="rounded-2xl border bg-card p-5" :class="settings.enabled ? '' : 'border-rose-500/30'">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-60 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <CalendarClock class="size-4 text-primary" />
                        <h2 class="font-semibold">When the KYC call goes</h2>
                        <span
                            class="rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1"
                            :class="settings.enabled ? 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-300' : 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300'"
                        >
                            Automatic calls {{ settings.enabled ? 'ON' : 'OFF' }}
                        </span>
                    </div>
                    <template v-if="settings.enabled">
                        <p class="mt-2 text-sm">{{ rule.text }}</p>
                        <p v-if="settings.include_older" class="mt-1 text-xs text-muted-foreground">
                            Accounts that signed up before calls were turned on are booked too, after the new sign-ups.
                        </p>
                        <p v-else-if="settings.since" class="mt-1 text-xs text-muted-foreground">
                            This is for accounts that signed up after {{ date(settings.since) }}, when automatic calls were turned on. Press "Call now" for anyone older, or include them all under Change timing.
                        </p>
                    </template>
                    <template v-else>
                        <p class="mt-2 text-sm">No call goes to anyone by itself. Only "Call now" in the list below rings a person.</p>
                        <p class="mt-1 text-sm text-muted-foreground">Once turned on: {{ rule.text }} {{ settings.include_older ? 'Earlier sign-ups are called too.' : 'Only people who sign up after that are called.' }}</p>
                    </template>
                </div>
                <button
                    v-if="canManage"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg px-4 py-2 text-sm font-semibold transition"
                    :class="settings.enabled ? 'border bg-card hover:bg-muted' : 'bg-primary text-white hover:bg-primary/90'"
                    @click="openTiming"
                >
                    <Pencil class="size-4" /> {{ settings.enabled ? 'Change timing' : 'Turn on or change timing' }}
                </button>
            </div>
        </section>

        <Dialog :open="timingOpen" @update:open="(value: boolean) => { if (!value) timingOpen = false; }">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>When the KYC call goes</DialogTitle>
                    <DialogDescription>
                        Calls go out only between {{ timeOnly(settings.window.start) }} and {{ timeOnly(settings.window.end) }} IST, the calling hours in Settings. A call due outside them waits for the next opening.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-5" @submit.prevent="saveSettings">
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 text-sm" :class="form.enabled ? 'border-emerald-500/40 bg-emerald-500/5' : ''">
                        <input v-model="form.enabled" type="checkbox" class="mt-0.5 size-4 accent-primary" />
                        <span>
                            <span class="font-semibold">Automatic calls {{ form.enabled ? 'on' : 'off' }}</span>
                            <span class="block text-xs text-muted-foreground">On: the AI rings every new karigar and employer whose KYC is not done, by itself.</span>
                        </span>
                    </label>

                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 text-sm" :class="form.include_older ? 'border-emerald-500/40 bg-emerald-500/5' : ''">
                        <input v-model="form.include_older" type="checkbox" class="mt-0.5 size-4 accent-primary" />
                        <span>
                            <span class="font-semibold">Also call earlier sign-ups</span>
                            <span class="block text-xs text-muted-foreground">Everyone without KYC who signed up before automatic calls were turned on is booked too, one call at a time, 5 minutes apart.</span>
                        </span>
                    </label>

                    <p v-if="form.enabled && form.include_older && !settings.include_older" class="flex items-start gap-2 rounded-xl bg-amber-500/10 px-3 py-2 text-sm text-amber-800 dark:text-amber-200">
                        <AlertTriangle class="mt-0.5 size-4 shrink-0" />
                        These are real phone calls. The earlier sign-ups are booked within a minute of saving.
                    </p>

                    <p v-if="form.enabled && !settings.enabled" class="flex items-start gap-2 rounded-xl bg-amber-500/10 px-3 py-2 text-sm text-amber-800 dark:text-amber-200">
                        <AlertTriangle class="mt-0.5 size-4 shrink-0" />
                        These are real phone calls. They start for everyone who signs up from the moment you save.
                    </p>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <fieldset class="space-y-2.5 text-sm">
                            <legend class="mb-1 font-medium">First call</legend>
                            <label class="flex items-center gap-2">
                                <input v-model="form.timing" type="radio" value="instant" class="accent-primary" />
                                Right after sign-up <span class="text-xs text-muted-foreground">(when the line is free, inside calling hours)</span>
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
                        </div>
                    </div>

                    <ul v-if="otherErrors.length" class="space-y-1 text-xs text-rose-600">
                        <li v-for="(message, i) in otherErrors" :key="i">{{ message }}</li>
                    </ul>

                    <div class="flex justify-end gap-2 border-t pt-4">
                        <button type="button" class="rounded-lg border px-4 py-2 text-sm font-medium transition hover:bg-muted" @click="timingOpen = false">Cancel</button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-primary/90 disabled:opacity-50"
                        >
                            {{ form.enabled && !settings.enabled ? 'Turn on and save' : 'Save timing' }}
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <div v-if="!verificationEnabled" class="rounded-2xl border bg-card px-5 py-6 text-sm text-muted-foreground">KYC verification is switched off in Settings, so there is nobody to call.</div>

        <div class="flex flex-wrap items-center gap-2">
            <button
                v-for="t in [
                    { key: 'accounts', label: 'Need verification' },
                    { key: 'calls', label: 'Every call and its result' },
                    { key: 'analysis', label: 'Analysis' },
                ]"
                :key="t.key"
                class="rounded-full px-4 py-1.5 text-sm font-medium transition"
                :class="tab === t.key ? 'bg-primary text-white shadow-md shadow-orange-600/25' : 'border bg-card text-muted-foreground hover:bg-muted'"
                @click="showTab(t.key)"
            >
                {{ t.label }}
            </button>
            <span class="mx-1 h-6 w-px bg-border" />
            <button
                v-for="r in analysis ? [] : ['all', 'worker', 'employer'] as const"
                :key="r"
                class="rounded-full px-4 py-1.5 text-sm font-medium transition"
                :class="(filter.role || 'all') === r ? 'bg-foreground text-background' : 'border bg-card text-muted-foreground hover:bg-muted'"
                @click="filter.role = r === 'all' ? '' : r"
            >
                {{ r === 'all' ? 'Everyone' : r === 'worker' ? 'Karigars' : 'Employers' }}
            </button>
        </div>

        <AdminFilterBar v-if="!analysis" :active="countOf(['q', 'from', 'to'])" @clear="clearBox">
            <FilterSearch v-model="filter.q" placeholder="Name, company, phone or email…" />
            <DateRangeFilter :key="tab" v-model:from="filter.from" v-model:to="filter.to" :label="tab === 'calls' ? 'Called' : 'Signed up'" />
        </AdminFilterBar>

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
                            <template v-if="row.last_call && row.last_call.status !== 'scheduled'">
                                <span class="rounded-full px-2 py-0.5 ring-1" :class="pill(row.last_call)">Last call: {{ callText(row.last_call) }}</span>
                                <span class="text-muted-foreground">{{ date(row.last_call.started_at ?? row.last_call.created_at) }} · {{ row.calls_count }} {{ row.calls_count === 1 ? 'call' : 'calls' }} so far</span>
                            </template>
                            <span v-else class="text-muted-foreground">Not called yet</span>
                            <span
                                class="inline-flex items-center gap-1"
                                :class="['planned', 'booked', 'ringing'].includes(row.next_call.state) ? 'font-semibold text-emerald-700 dark:text-emerald-300' : 'text-muted-foreground'"
                            >
                                <CalendarClock class="size-3.5" /> {{ row.next_call.label }}
                            </span>
                        </div>
                    </div>
                    <button
                        v-if="canManage && !row.opted_out && !['booked', 'ringing'].includes(row.next_call.state)"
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
                        { key: 'positive', label: 'Positive' },
                        { key: 'neutral', label: 'Neutral' },
                        { key: 'negative', label: 'Negative' },
                    ]"
                    :key="b.key"
                    class="rounded-full px-3 py-1 text-xs font-medium transition"
                    :class="(filter.result || 'all') === b.key ? 'bg-foreground text-background' : 'border bg-card text-muted-foreground hover:bg-muted'"
                    @click="filter.result = b.key === 'all' ? '' : b.key"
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
                            <span v-if="c.response" class="rounded-full px-2 py-0.5 text-xs ring-1" :class="responseLook[c.response].class">{{ responseLook[c.response].label }}</span>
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
                        <p v-if="c.problems.length" class="mt-1 text-xs text-muted-foreground">Problems: {{ c.problems.join(', ') }}</p>
                        <p v-if="!c.summary && c.failure_reason" class="mt-2 text-sm text-muted-foreground">Why: {{ failureLabel[c.failure_reason] ?? c.failure_reason.replaceAll('_', ' ') }}</p>

                        <audio v-if="c.recording_url" :src="c.recording_url" controls preload="none" class="mt-2 h-10 w-full max-w-md" :aria-label="`Recording of the call with ${c.user?.name ?? 'a deleted account'}`" />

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
                                v-if="canManage && c.can_cancel"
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

        <!-- How the calls went, and what to improve -->
        <template v-if="analysis">
            <div v-if="analysis.rung === 0" class="rounded-2xl border bg-card px-5 py-12 text-center text-sm text-muted-foreground">
                No call has rung yet. Once people are called, this shows who answered well, who did not, and what stops them.
            </div>
            <template v-else>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div v-for="r in responses" :key="r" class="rounded-2xl border bg-card p-4">
                        <span class="rounded-full px-2 py-0.5 text-xs ring-1" :class="responseLook[r].class">{{ responseLook[r].label }}</span>
                        <div class="mt-2 text-2xl font-bold">{{ analysis.responses[r] }}</div>
                        <div class="mt-0.5 text-xs text-muted-foreground">{{ share(analysis.responses[r], analysis.talked) }}% of {{ analysis.talked }} answered calls</div>
                    </div>
                    <div class="rounded-2xl border bg-card p-4">
                        <div class="text-xs text-muted-foreground">Sent KYC after the call</div>
                        <div class="mt-2 text-2xl font-bold">{{ analysis.sent_kyc }}</div>
                        <div class="mt-0.5 text-xs text-muted-foreground">of {{ analysis.people }} people who talked</div>
                    </div>
                </div>

                <section class="rounded-2xl border bg-card p-5">
                    <h2 class="font-semibold">What stops them</h2>
                    <p v-if="analysis.problems.length === 0" class="mt-2 text-sm text-muted-foreground">No problem has come up in a call yet.</p>
                    <ul v-else class="mt-3 space-y-3">
                        <li v-for="p in analysis.problems" :key="p.key" class="text-sm">
                            <div class="flex justify-between gap-3"><span>{{ p.label }}</span><span class="font-semibold">{{ p.count }}</span></div>
                            <div class="mt-1 h-2 rounded-full bg-muted"><div class="h-2 rounded-full bg-primary" :style="{ width: `${share(p.count, analysis.problems[0].count)}%` }" /></div>
                        </li>
                    </ul>
                </section>

                <section class="rounded-2xl border bg-card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="font-semibold">What to improve, by AI</h2>
                            <p v-if="analysis.report" class="text-xs text-muted-foreground">From {{ analysis.report.calls }} calls, written {{ date(analysis.report.written_at) }}</p>
                        </div>
                        <button
                            v-if="canManage"
                            :disabled="writingReport || !analysis.can_report"
                            class="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-primary/90 disabled:opacity-50"
                            @click="writeReport"
                        >
                            {{ writingReport ? 'Reading the calls…' : analysis.report ? 'Write it again' : 'Write the report' }}
                        </button>
                    </div>
                    <div v-if="analysis.report" class="mt-4 space-y-4 text-sm">
                        <p>{{ analysis.report.overview }}</p>
                        <ol class="list-decimal space-y-2 pl-5">
                            <li v-for="(p, i) in analysis.report.problems" :key="i">
                                <span class="font-medium">{{ p.title }}</span> <span class="text-muted-foreground">({{ p.calls }} {{ p.calls === 1 ? 'call' : 'calls' }})</span>
                                <p class="text-muted-foreground">{{ p.fix }}</p>
                            </li>
                        </ol>
                        <p v-if="analysis.report.do_first" class="rounded-xl bg-muted px-3 py-2"><span class="font-semibold">Do first:</span> {{ analysis.report.do_first }}</p>
                    </div>
                    <p v-else class="mt-2 text-sm text-muted-foreground">The AI reads the notes of the latest calls and lists the biggest problems with a fix for each.</p>
                </section>
            </template>
        </template>

        <AdminPager v-if="accounts ?? calls" :paginator="(accounts ?? calls)!" :noun="accounts ? 'accounts' : 'calls'" />
    </div>
</template>
