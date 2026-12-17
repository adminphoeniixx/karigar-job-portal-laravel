<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarClock, Check, ChevronDown, FileText, IndianRupee, Lock, Mail, MapPin, MessageSquare, Phone, PhoneCall, Send, Sparkles, Star, TriangleAlert, UserX, Users, UsersRound, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import ApplicationTracker from '@/components/ApplicationTracker.vue';
import PageHeader from '@/components/PageHeader.vue';
import ScreeningConversation from '@/components/ScreeningConversation.vue';
import { rupees } from '@/lib/utils';

interface TrackStep { key: string; state: 'done' | 'current' | 'upcoming' | 'rejected' | 'skipped'; at: string | null; result: string | null }

interface AiMatch {
    score: number | null;
    recommendation: string | null;
    summary: string | null;
    matched_skills: string[];
    red_flags: string[];
}

interface ScreeningCall {
    id: number;
    status: string;
    status_label: string;
    outcome: string | null;
    outcome_label: string | null;
    summary: string | null;
    has_conversation: boolean;
    attempt: number;
    proposed_interview_at: string | null;
    proposed_interview_label: string | null;
    proposed_mode: string | null;
    awaiting_confirmation: boolean;
    created_ago: string | null;
    // A booked call: when it rings (IST), and it can still be taken back.
    scheduled_label: string | null;
    can_cancel: boolean;
}

interface Screening {
    can_call: boolean;
    blocked_because: string | null;
    call: ScreeningCall | null;
}

interface Applicant {
    id: number;
    status: 'pending' | 'accepted' | 'rejected' | 'withdrawn';
    cover_note: string | null;
    expected_wage: string | null;
    // Accepted only: the hire offer sent to the karigar.
    offer: { wage: string | null; start_date: string | null; start_label: string | null; message: string | null } | null;
    shortlisted: boolean;
    created_at: string;
    tracking_steps: TrackStep[];
    ai: AiMatch | null;
    resume: { name: string | null; uploaded_at: string | null } | null;
    screening: Screening | null;
    // Rejected only: who (ai / employer) and why. Never shown to the karigar.
    rejection: { by: 'ai' | 'employer' | null; reason: string | null; label: string | null; note: string | null; at: string | null } | null;
    interview: {
        at: string;
        at_input: string;
        mode: string | null;
        note: string | null;
        reminder: { status: string; status_label: string; outcome: string | null; outcome_label: string | null; summary: string | null; proposed_interview_label: string | null } | null;
    } | null;
    escrow: { id: number; status: string; status_label: string; amount: string; payout_amount: string } | null;
    worker: {
        id: number;
        name: string;
        rating: number;
        skills: string[];
        city: string | null;
        state: string | null;
        // "2.3 km" from the job ("~4 km" while only the city is known), and "Sanganer, Jaipur".
        location_label: string | null;
        distance_label: string | null;
        distance_approx: boolean;
        // Other employers who unlocked this karigar in the Worker Database.
        unlocked_by_count: number | null;
        experience_years: number | null;
        email: string | null;
        phone: string | null;
    };
}

const props = defineProps<{
    // interview_mode: site | phone, from how the job says interviews are held.
    job: { id: number; title: string; interview_mode?: 'site' | 'phone'; open?: boolean; wage_min?: string | number | null; wage_max?: string | number | null };
    applications: Applicant[];
    sort: 'best_match' | 'recent';
    escrowEnabled: boolean;
    // Who is hidden and why: a later batch, or no (or a lapsed) job plan.
    access: {
        total: number;
        visible: number;
        hidden: number;
        reason: 'batch' | 'plan_expired' | 'no_plan' | null;
        undecided: number;
        next_batch: number;
    };
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'My Jobs', href: '/employer/jobs' }, { title: 'Applicants', href: '#' }] } });

const statusPill: Record<string, string> = {
    accepted: 'bg-orange-500/10 text-orange-600 ring-orange-500/20 dark:text-orange-300',
    rejected: 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300',
    withdrawn: 'bg-muted text-muted-foreground ring-border',
    pending: 'bg-amber-500/10 text-amber-600 ring-amber-500/20 dark:text-amber-300',
};

// ── Hire sheet, as in the app: pay, joining date and a note (QA 17 Dec 2026) ──
const hireFor = ref<Applicant | null>(null);
const hireForm = useForm({ status: 'accepted' as const, offered_wage: '' as string | number, start_date: '', message: '' });
const today = new Date().toISOString().slice(0, 10);
const openHire = (a: Applicant) => {
    hireFor.value = a;
    hireForm.clearErrors();
    hireForm.offered_wage = a.offer?.wage ?? a.expected_wage ?? props.job.wage_max ?? props.job.wage_min ?? '';
    hireForm.start_date = a.offer?.start_date ?? '';
    hireForm.message = a.offer?.message ?? '';
};
const submitHire = () => {
    if (hireFor.value === null) return;
    hireForm
        .transform((d) => ({
            status: 'accepted',
            offered_wage: d.offered_wage === '' ? null : Number(d.offered_wage),
            start_date: d.start_date || null,
            message: d.message.trim() || null,
        }))
        .patch(`/employer/applications/${hireFor.value.id}`, { preserveScroll: true, onSuccess: () => (hireFor.value = null) });
};

// ── Reject with a reason (employer-only; the karigar is just "not selected") ──
const rejectReasons = ['skills_mismatch', 'less_experience', 'wage_too_high', 'too_far', 'not_reachable', 'position_filled', 'other'] as const;
const rejectFor = ref<Applicant | null>(null);
const rejectForm = useForm<{ status: 'rejected'; reason: string | null; note: string }>({ status: 'rejected', reason: null, note: '' });
const canReject = computed(() => rejectForm.reason !== null && (rejectForm.reason !== 'other' || rejectForm.note.trim() !== ''));
const openReject = (a: Applicant) => {
    rejectFor.value = a;
    rejectForm.reset();
    rejectForm.clearErrors();
};
const submitReject = () => {
    if (rejectFor.value === null || !canReject.value) return;
    rejectForm
        .transform((d) => ({ ...d, note: d.note.trim() || null }))
        .patch(`/employer/applications/${rejectFor.value.id}`, { preserveScroll: true, onSuccess: () => (rejectFor.value = null) });
};

const { t } = useI18n();

// ── Schedule / reschedule / cancel an interview ──
const interviewFor = ref<Applicant | null>(null);
const interviewForm = useForm({ interview_at: '', mode: (props.job.interview_mode ?? 'site') as string, note: '' });
const openInterview = (a: Applicant) => {
    interviewFor.value = a;
    interviewForm.clearErrors();
    // interview_at is Indian wall-clock as typed: keep the digits.
    interviewForm.interview_at = a.interview?.at_input ?? '';
    interviewForm.mode = a.interview?.mode ?? props.job.interview_mode ?? 'site';
    interviewForm.note = a.interview?.note ?? '';
};
const submitInterview = () => {
    if (interviewFor.value === null) return;
    interviewForm.post(`/employer/applications/${interviewFor.value.id}/interview`, {
        preserveScroll: true,
        onSuccess: () => (interviewFor.value = null),
    });
};
const cancelInterview = (a: Applicant) => {
    // One click used to cancel at once (QA 4 Dec 2026).
    if (!window.confirm(t('applicants.interview.cancelConfirm', { name: a.worker.name }))) return;
    router.delete(`/employer/applications/${a.id}/interview`, { preserveScroll: true });
};

// Opens (or re-opens) the chat thread with this applicant, pinned to this job.
const message = (a: Applicant) => {
    router.post('/messages', { worker_id: a.worker.id, job_id: props.job.id });
};

const toggleShortlist = (id: number) => {
    router.post(`/employer/applications/${id}/shortlist`, {}, { preserveScroll: true });
};

// ── AI match ────────────────────────────────────────────────────────
const scoreTone = (score: number | null) =>
    score === null
        ? 'bg-muted text-muted-foreground ring-border'
        : score >= 80
          ? 'bg-orange-500/10 text-orange-600 ring-orange-500/20 dark:text-orange-300'
          : score >= 60
            ? 'bg-amber-500/10 text-amber-600 ring-amber-500/20 dark:text-amber-300'
            : score >= 40
              ? 'bg-muted text-muted-foreground ring-border'
              : 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300';

const setSort = (sort: 'best_match' | 'recent') => {
    router.get(`/employer/jobs/${props.job.id}/applicants`, { sort }, { preserveScroll: true, preserveState: true });
};

// Queues scoring for applicants that never got a score (e.g. they applied
// before AI matching was switched on). Scores land once the queue runs.
// AI shortlist from the Worker Database: the AI invites the best fits; the
// ones who accept are shortlisted and (if chosen) get an AI call booked.
const pickOpen = ref(false);
const pickForm = useForm({ count: 5, auto_call: true, call_at: '' });
const submitPick = () => {
    pickForm
        .transform((data) => ({ ...data, call_at: data.call_at || null }))
        .post(`/employer/jobs/${props.job.id}/ai-shortlist`, { preserveScroll: true, onSuccess: () => (pickOpen.value = false) });
};

const rescore = () => {
    router.post(`/employer/jobs/${props.job.id}/rescore`, {}, { preserveScroll: true });
};

const unscored = computed(() => props.applications.filter((a) => a.ai === null).length);

const expanded = ref<Set<number>>(new Set());
const toggleTrack = (id: number) => {
    expanded.value.has(id) ? expanded.value.delete(id) : expanded.value.add(id);
};

const fund = (a: Applicant) => {
    const suggested = a.expected_wage ?? '';
    const amount = window.prompt(`Amount to hold in escrow for ${a.worker.name} (₹):`, suggested);
    if (amount && Number(amount) > 0) {
        router.post(`/employer/applications/${a.id}/escrow`, { amount: Number(amount) });
    }
};

const releasePayment = (escrowId: number, name: string) => {
    if (window.confirm(`Confirm the job is done and release payment to ${name}?`)) {
        router.post(`/employer/escrows/${escrowId}/release`, {}, { preserveScroll: true });
    }
};

const escrowBadge: Record<string, string> = {
    pending: 'bg-amber-500/10 text-amber-600 dark:text-amber-300',
    funded: 'bg-rose-500/10 text-rose-600 dark:text-rose-300',
    release_requested: 'bg-amber-500/10 text-amber-600 dark:text-amber-300',
    released: 'bg-orange-500/10 text-orange-600 dark:text-orange-300',
    refunded: 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
    disputed: 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
};

// ── AI screening call ───────────────────────────────────────────────
// The platform rings the worker and asks if they are still interested and
// when they could come in. The agent only proposes a slot — the employer
// confirms it here before it lands on the application.
const calling = ref<Set<number>>(new Set());

// The popup: ring now, or book a date and time (Indian time; calls only go
// out between 10 AM and 7 PM, so a time outside that moves to the next opening).
const callFor = ref<Applicant | null>(null);
const callMode = ref<'now' | 'later'>('now');
const callAt = ref('');

const openCall = (a: Applicant) => {
    callFor.value = a;
    callMode.value = 'now';
    callAt.value = '';
};

const placeCall = () => {
    const a = callFor.value;
    if (a === null || (callMode.value === 'later' && !callAt.value)) return;
    calling.value.add(a.id);
    router.post(`/employer/applications/${a.id}/screening-call`, callMode.value === 'later' ? { at: callAt.value } : {}, {
        preserveScroll: true,
        onSuccess: () => (callFor.value = null),
        onFinish: () => calling.value.delete(a.id),
    });
};

const cancelCall = (call: ScreeningCall) => {
    router.delete(`/employer/screening-calls/${call.id}`, { preserveScroll: true });
};

const screeningTone: Record<string, string> = {
    interested: 'bg-orange-500/10 text-orange-600 ring-orange-500/20 dark:text-orange-300',
    not_interested: 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300',
    callback_later: 'bg-amber-500/10 text-amber-600 ring-amber-500/20 dark:text-amber-300',
    already_placed: 'bg-muted text-muted-foreground ring-border',
    unclear: 'bg-muted text-muted-foreground ring-border',
};

// Confirm-interview modal: pre-filled with what the worker offered, editable
// because the employer may not be free then.
// "View conversation" popup: the call whose transcript is open.
const conversationFor = ref<number | null>(null);

const confirmFor = ref<ScreeningCall | null>(null);
const confirmForm = useForm({ interview_at: '', mode: (props.job.interview_mode ?? 'site') as string });

const openConfirm = (call: ScreeningCall) => {
    confirmFor.value = call;
    confirmForm.clearErrors();
    confirmForm.interview_at = call.proposed_interview_at ?? '';
    confirmForm.mode = call.proposed_mode ?? props.job.interview_mode ?? 'site';
};

const submitConfirm = () => {
    if (confirmFor.value === null) return;
    confirmForm.post(`/employer/screening-calls/${confirmFor.value.id}/confirm`, {
        preserveScroll: true,
        onSuccess: () => (confirmFor.value = null),
    });
};

// Review modal state
const reviewFor = ref<number | null>(null);
const reviewForm = useForm({ rating: 5, comment: '' });

const openReview = (id: number) => {
    reviewFor.value = id;
    reviewForm.reset();
    reviewForm.rating = 5;
};

const submitReview = () => {
    if (reviewFor.value === null) return;
    reviewForm.post(`/applications/${reviewFor.value}/review`, {
        preserveScroll: true,
        onSuccess: () => (reviewFor.value = null),
    });
};
</script>

<template>
    <Head :title="`Applicants · ${job.title}`" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader :icon="Users" :title="$t('applicants.title')" :description="job.title">
            <template #action>
                <Link
                    v-if="job.open !== false"
                    :href="`/employer/jobs/${job.id}/matches`"
                    class="inline-flex items-center gap-1.5 rounded-xl border bg-card px-4 py-2.5 text-sm font-semibold transition hover:bg-muted"
                >
                    <Sparkles class="size-4 text-orange-500" /> {{ $t('applicants.matchedKarigars') }}
                </Link>
            </template>
        </PageHeader>

        <!-- Applicants arrive in batches, and only with a job plan. -->
        <div v-if="access.reason === 'batch'" class="flex items-start gap-2 rounded-2xl border bg-orange-500/5 px-5 py-4 text-sm">
            <Users class="mt-0.5 size-4 shrink-0 text-orange-600 dark:text-orange-400" />
            <span>
                <strong>{{ $t('applicants.batchInfo', { visible: access.visible, total: access.total }) }}</strong>{{ ' ' }}<span class="text-muted-foreground">{{ $t('applicants.batchNext', { undecided: access.undecided, next: access.next_batch }) }}</span>
            </span>
        </div>
        <div
            v-else-if="access.reason"
            class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-400/40 bg-amber-500/10 p-4 text-sm text-amber-700 dark:text-amber-300"
        >
            <span class="inline-flex items-start gap-2">
                <Lock class="mt-0.5 size-4 shrink-0" />
                {{ access.reason === 'plan_expired' ? $t('applicants.planExpiredInfo', { hidden: access.hidden }, access.hidden) : $t('applicants.noPlanInfo', { hidden: access.hidden }, access.hidden) }}
            </span>
            <Link href="/subscription" class="shrink-0 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white">
                {{ access.reason === 'plan_expired' ? $t('applicants.renewPlan') : $t('applicants.viewPlans') }}
            </Link>
        </div>

        <!-- Sort + AI scoring -->
        <div v-if="applications.length" class="flex flex-wrap items-center gap-2">
            <div class="inline-flex rounded-xl border bg-card p-1">
                <button
                    v-for="opt in (['best_match', 'recent'] as const)"
                    :key="opt"
                    class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                    :class="sort === opt ? 'bg-orange-500/10 text-orange-600 dark:text-orange-300' : 'text-muted-foreground hover:text-foreground'"
                    @click="setSort(opt)"
                >
                    {{ opt === 'best_match' ? $t('applicants.sortBestMatch') : $t('applicants.sortRecent') }}
                </button>
            </div>
            <button
                v-if="unscored"
                class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-semibold text-muted-foreground transition hover:bg-muted hover:text-foreground"
                @click="rescore"
            >
                <Sparkles class="size-3.5 text-orange-500" /> {{ $t('applicants.scoreUnscored', { count: unscored }) }}
            </button>
            <button
                class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-3 py-2 text-xs font-semibold text-white transition hover:opacity-90"
                @click="pickOpen = true"
            >
                <Sparkles class="size-3.5" /> {{ $t('applicants.aiPick.button') }}
            </button>
        </div>

        <div v-if="applications.length" class="grid gap-4">
            <div v-for="a in applications" :key="a.id" class="rounded-2xl border bg-card p-5 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="text-lg font-semibold">{{ a.worker.name }}</h3>
                            <span v-if="a.worker.rating > 0" class="inline-flex items-center gap-0.5 text-sm text-amber-500">
                                <Star class="size-3.5" fill="currentColor" /> {{ a.worker.rating }}
                            </span>
                        </div>
                        <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                            <span class="inline-flex items-center gap-1">
                                        <MapPin class="size-3" />
                                        <span v-if="a.worker.distance_label" class="font-semibold text-foreground" :title="a.worker.distance_approx ? $t('applicants.approxDistance') : undefined">{{ a.worker.distance_label }} ·</span>
                                        {{ a.worker.location_label || [a.worker.city, a.worker.state].filter(Boolean).join(', ') || '—' }}
                                    </span>
                                    <span v-if="a.worker.unlocked_by_count" class="inline-flex items-center gap-1">
                                        <UsersRound class="size-3" /> {{ $t('applicants.unlockedBy', { count: a.worker.unlocked_by_count }, a.worker.unlocked_by_count) }}
                                    </span>
                            <span v-if="a.worker.experience_years != null">{{ a.worker.experience_years }} {{ $t('applicants.yrsExp') }}</span>
                            <span>{{ $t('applications.applied') }} {{ a.created_at }}</span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span
                            v-if="a.shortlisted"
                            class="inline-flex items-center gap-1 rounded-full bg-orange-500/10 px-2.5 py-0.5 text-xs font-semibold text-orange-600 ring-1 ring-inset ring-orange-500/20 dark:text-orange-300"
                        >
                            <Star class="size-3" fill="currentColor" /> {{ $t('applicants.shortlisted') }}
                        </span>
                        <!-- One stage, as in the app: an interview isn't "Pending", a hire reads "Hired" (QA 4 Dec 2026). -->
                        <span
                            v-if="a.status === 'pending' && a.interview"
                            class="inline-flex items-center rounded-full bg-sky-500/10 px-2.5 py-0.5 text-xs font-semibold text-sky-600 ring-1 ring-inset ring-sky-500/20 dark:text-sky-300"
                            >{{ $t('applicants.stage.interview') }}</span
                        >
                        <span
                            v-else-if="!(a.status === 'pending' && a.shortlisted)"
                            class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset"
                            :class="statusPill[a.status]"
                            >{{ a.status === 'accepted' ? $t('applicants.stage.hired') : $t(`status.${a.status}`) }}</span
                        >
                    </div>
                </div>

                <div v-if="a.worker.skills.length" class="mt-3 flex flex-wrap gap-1.5">
                    <span v-for="s in a.worker.skills" :key="s" class="rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium text-muted-foreground">{{ s }}</span>
                </div>

                <!-- AI match -->
                <div v-if="a.ai" class="mt-3 rounded-xl border bg-muted/30 p-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-bold ring-1 ring-inset" :class="scoreTone(a.ai.score)">
                            <Sparkles class="size-3" /> {{ a.ai.score }}/100
                        </span>
                        <span v-if="a.ai.recommendation" class="text-xs font-semibold text-muted-foreground">
                            {{ $t(`applicants.ai.${a.ai.recommendation}`) }}
                        </span>
                    </div>
                    <p v-if="a.ai.summary" class="mt-2 text-sm text-muted-foreground">{{ a.ai.summary }}</p>
                    <div v-if="a.ai.matched_skills.length" class="mt-2 flex flex-wrap items-center gap-1.5">
                        <span class="text-xs text-muted-foreground">{{ $t('applicants.ai.matched') }}:</span>
                        <span v-for="s in a.ai.matched_skills" :key="s" class="rounded-full bg-orange-500/10 px-2 py-0.5 text-xs font-medium text-orange-600 dark:text-orange-300">{{ s }}</span>
                    </div>
                    <div v-if="a.ai.red_flags.length" class="mt-2 flex flex-wrap items-center gap-1.5">
                        <TriangleAlert class="size-3.5 text-rose-500" />
                        <span v-for="f in a.ai.red_flags" :key="f" class="rounded-full bg-rose-500/10 px-2 py-0.5 text-xs font-medium text-rose-600 dark:text-rose-300">{{ f }}</span>
                    </div>
                </div>
                <p v-else class="mt-3 text-xs text-muted-foreground">{{ $t('applicants.ai.notScored') }}</p>

                <!-- AI screening call -->
                <div v-if="a.screening?.call" class="mt-3 rounded-xl border border-orange-500/20 bg-orange-500/5 p-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 text-xs font-semibold">
                            <PhoneCall class="size-3.5 text-orange-600" /> {{ $t('applicants.screening.title') }}
                        </span>
                        <span
                            v-if="a.screening.call.outcome"
                            class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset"
                            :class="screeningTone[a.screening.call.outcome] ?? 'bg-muted text-muted-foreground ring-border'"
                        >
                            {{ a.screening.call.outcome_label }}
                        </span>
                        <span v-else class="rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold text-muted-foreground">{{ a.screening.call.status_label }}</span>
                        <span v-if="a.screening.call.scheduled_label && a.screening.call.can_cancel" class="text-xs font-semibold">
                            {{ $t('applicants.screening.bookedFor', { time: a.screening.call.scheduled_label }) }}
                        </span>
                        <button
                            v-if="a.screening.call.can_cancel"
                            type="button"
                            class="text-xs font-semibold text-rose-600 hover:underline"
                            @click="cancelCall(a.screening.call)"
                        >
                            {{ $t('applicants.screening.cancelCall') }}
                        </button>
                        <span class="text-xs text-muted-foreground">{{ a.screening.call.created_ago }}</span>
                    </div>
                    <p v-if="a.screening.call.summary" class="mt-2 text-sm text-muted-foreground">{{ a.screening.call.summary }}</p>
                    <button
                        v-if="a.screening.call.has_conversation"
                        type="button"
                        class="mt-2 inline-flex items-center gap-1.5 text-xs font-semibold text-orange-700 hover:underline dark:text-orange-300"
                        @click="conversationFor = a.screening.call.id"
                    >
                        <MessageSquare class="size-3.5" /> {{ $t('applicants.screening.viewConversation') }}
                    </button>

                    <!-- The slot the worker offered, waiting on the employer -->
                    <div v-if="a.screening.call.awaiting_confirmation" class="mt-3 flex flex-wrap items-center gap-2 border-t border-orange-500/20 pt-3">
                        <span class="inline-flex items-center gap-1.5 text-sm">
                            <CalendarClock class="size-4 text-orange-600" />
                            <span class="text-muted-foreground">{{ $t('applicants.screening.proposed') }}:</span>
                            <span class="font-semibold">{{ a.screening.call.proposed_interview_label }}</span>
                        </span>
                        <button
                            class="ml-auto inline-flex items-center gap-1.5 rounded-lg bg-orange-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-orange-700"
                            @click="openConfirm(a.screening.call)"
                        >
                            <Check class="size-3.5" /> {{ $t('applicants.screening.confirm') }}
                        </button>
                    </div>
                </div>

                <p v-if="a.interview" class="mt-3 inline-flex items-center gap-1.5 rounded-xl bg-muted/50 px-3 py-2 text-sm">
                    <CalendarClock class="size-4 text-orange-600" />
                    <span class="text-muted-foreground">{{ $t('applicants.screening.booked') }}:</span>
                    <span class="font-semibold">{{ a.interview.at }}</span>
                    <span v-if="a.interview.mode" class="text-muted-foreground">· {{ $t(`applicants.screening.modes.${a.interview.mode}`) }}</span>
                </p>
                <p v-if="a.interview?.note" class="mt-1 text-sm text-muted-foreground">{{ a.interview.note }}</p>
                <div v-if="a.interview && a.status === 'pending' && job.open !== false" class="mt-2 flex flex-wrap gap-2">
                    <button class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition hover:bg-muted" @click="openInterview(a)">
                        <CalendarClock class="size-3.5 text-orange-600" /> {{ $t('applicants.interview.reschedule') }}
                    </button>
                    <button class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 dark:hover:bg-rose-500/10" @click="cancelInterview(a)">
                        {{ $t('applicants.interview.cancel') }}
                    </button>
                </div>

                <!-- Who rejected and why (employer-only). Rejections from before
                     3 Dec 2026 don't say who: no panel rather than a guess. -->
                <div v-if="a.status === 'rejected' && a.rejection?.by" class="mt-3 flex items-start gap-2.5 rounded-xl bg-rose-500/5 p-3 text-sm ring-1 ring-inset ring-rose-500/15">
                    <Sparkles v-if="a.rejection.by === 'ai'" class="mt-0.5 size-4 shrink-0 text-rose-600" />
                    <UserX v-else class="mt-0.5 size-4 shrink-0 text-rose-600" />
                    <div>
                        <p class="font-semibold">
                            {{ a.rejection.by === 'ai' ? $t('applicants.rejection.byAi') : $t('applicants.rejection.byYou') }}<template v-if="a.rejection.reason"> · {{ $te(`applicants.rejection.reasons.${a.rejection.reason}`) ? $t(`applicants.rejection.reasons.${a.rejection.reason}`) : a.rejection.label }}</template>
                        </p>
                        <p v-if="a.rejection.note" class="mt-0.5 text-muted-foreground">{{ a.rejection.note }}</p>
                        <p v-if="a.rejection.by === 'ai'" class="mt-0.5 text-xs text-muted-foreground">{{ $t('applicants.rejection.aiWrong') }}</p>
                    </div>
                </div>
                <!-- What the interview-day reminder call found out -->
                <p v-if="a.interview?.reminder" class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                    <PhoneCall class="size-4 text-orange-600" />
                    <span class="text-muted-foreground">{{ $t('applicants.screening.reminderCall') }}:</span>
                    <span
                        class="font-semibold"
                        :class="{ 'text-emerald-700 dark:text-emerald-300': a.interview.reminder.outcome === 'will_come', 'text-rose-600': a.interview.reminder.outcome === 'not_coming', 'text-amber-700 dark:text-amber-300': a.interview.reminder.outcome === 'reschedule' }"
                    >{{ a.interview.reminder.outcome_label ?? a.interview.reminder.status_label }}</span>
                    <span v-if="a.interview.reminder.proposed_interview_label" class="text-muted-foreground">· {{ $t('applicants.screening.askedFor', { time: a.interview.reminder.proposed_interview_label }) }}</span>
                </p>
                <p v-if="a.interview?.reminder?.summary" class="mt-1 text-sm text-muted-foreground">{{ a.interview.reminder.summary }}</p>

                <p v-if="a.cover_note" class="mt-3 rounded-xl bg-muted/50 p-3 text-sm text-muted-foreground">{{ a.cover_note }}</p>
                <p v-if="a.expected_wage" class="mt-2 text-sm"><span class="text-muted-foreground">{{ $t('applicants.expectedWage') }}:</span> <span class="font-medium">₹{{ rupees(a.expected_wage) }}</span></p>

                <!-- Contact: an applicant's number needs no unlock -->
                <div v-if="a.worker.email || a.worker.phone" class="mt-3 flex flex-wrap gap-4 rounded-xl border border-orange-500/20 bg-orange-500/5 p-3 text-sm">
                    <span v-if="a.worker.email" class="inline-flex items-center gap-1.5"><Mail class="size-4 text-orange-600" /> {{ a.worker.email }}</span>
                    <span v-if="a.worker.phone" class="inline-flex items-center gap-1.5"><Phone class="size-4 text-orange-600" /> {{ a.worker.phone }}</span>
                </div>

                <!-- Actions -->
                <div class="mt-4 flex flex-wrap items-center gap-2 border-t pt-4">
                    <span v-if="a.status === 'withdrawn' || (job.open === false && a.status === 'pending')" class="text-xs text-muted-foreground">
                        {{ a.status === 'withdrawn' ? $t('applicants.withdrewNote') : $t('applicants.jobClosedNote') }}
                    </span>
                    <button
                        v-if="a.status !== 'withdrawn' && job.open !== false"
                        class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                        :class="a.shortlisted && a.status !== 'rejected'
                            ? 'bg-orange-500/10 text-orange-600 ring-1 ring-inset ring-orange-500/30 hover:bg-orange-500/20 dark:text-orange-300'
                            : 'border text-muted-foreground hover:bg-muted hover:text-foreground'"
                        @click="toggleShortlist(a.id)"
                    >
                        <Star class="size-3.5" :fill="a.shortlisted && a.status !== 'rejected' ? 'currentColor' : 'none'" />
                        {{ a.status === 'rejected' ? $t('applicants.rejection.shortlistAgain') : a.shortlisted ? $t('applicants.shortlisted') : $t('applicants.shortlist') }}
                    </button>
                    <button
                        class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold text-muted-foreground transition hover:bg-muted hover:text-foreground"
                        @click="message(a)"
                    >
                        <MessageSquare class="size-3.5" /> {{ $t('applicants.message') }}
                    </button>
                    <button
                        v-if="a.screening && a.status === 'pending' && job.open !== false"
                        :disabled="!a.screening.can_call || calling.has(a.id)"
                        :title="a.screening.blocked_because ?? $t('applicants.screening.hint')"
                        class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold text-muted-foreground transition enabled:hover:bg-muted enabled:hover:text-foreground disabled:cursor-not-allowed disabled:opacity-50"
                        @click="openCall(a)"
                    >
                        <PhoneCall class="size-3.5 text-orange-500" />
                        {{ calling.has(a.id) ? $t('applicants.screening.calling') : $t('applicants.screening.call') }}
                    </button>
                    <a
                        v-if="a.resume"
                        :href="`/employer/applications/${a.id}/resume`"
                        target="_blank"
                        :title="a.resume.name ?? ''"
                        class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    >
                        <FileText class="size-3.5" /> {{ $t('applicants.resume') }}
                    </a>
                    <template v-if="a.status === 'pending' && job.open !== false">
                        <button class="inline-flex items-center gap-1.5 rounded-lg bg-orange-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-orange-700" @click="openHire(a)">
                            <Check class="size-3.5" /> {{ $t('applicants.accept') }}
                        </button>
                        <button v-if="!a.interview" class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold text-muted-foreground transition hover:bg-muted hover:text-foreground" @click="openInterview(a)">
                            <CalendarClock class="size-3.5 text-orange-500" /> {{ $t('applicants.interview.schedule') }}
                        </button>
                        <button class="inline-flex items-center gap-1.5 rounded-lg border border-rose-300 px-3 py-1.5 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 dark:border-rose-500/30 dark:hover:bg-rose-500/10" @click="openReject(a)">
                            <X class="size-3.5" /> {{ $t('applicants.reject') }}
                        </button>
                    </template>
                    <button
                        v-if="a.status === 'accepted' && job.open !== false"
                        class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition hover:bg-muted"
                        @click="openHire(a)"
                    >
                        <IndianRupee class="size-3.5 text-orange-500" /> {{ a.offer?.wage || a.offer?.start_date ? $t('applicants.hire.editOffer') : $t('applicants.hire.addOffer') }}
                    </button>
                    <button
                        v-if="a.status === 'accepted'"
                        class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition hover:bg-muted"
                        @click="openReview(a.id)"
                    >
                        <Star class="size-3.5" /> {{ $t('applicants.leaveReview') }}
                    </button>

                    <!-- Escrow payment -->
                    <template v-if="a.status === 'accepted'">
                        <button
                            v-if="escrowEnabled && (!a.escrow || a.escrow.status === 'pending')"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-white transition hover:opacity-90"
                            @click="fund(a)"
                        >
                            <IndianRupee class="size-3.5" /> {{ a.escrow?.status === 'pending' ? 'Complete payment' : 'Fund payment' }}
                        </button>
                        <button
                            v-else-if="a.escrow && a.escrow.status === 'funded'"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-orange-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-orange-700"
                            @click="releasePayment(a.escrow.id, a.worker.name)"
                        >
                            <Send class="size-3.5" /> Release ₹{{ rupees(a.escrow.payout_amount) }}
                        </button>
                        <span
                            v-else-if="a.escrow"
                            class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold"
                            :class="escrowBadge[a.escrow.status]"
                        >
                            {{ a.escrow.status_label }}
                        </span>
                    </template>


                    <button
                        class="ml-auto inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-orange-600 transition hover:bg-orange-500/10 dark:text-orange-300"
                        @click="toggleTrack(a.id)"
                    >
                        {{ $t('tracker.track') }}
                        <ChevronDown class="size-3.5 transition-transform" :class="{ 'rotate-180': expanded.has(a.id) }" />
                    </button>
                </div>

                <p v-if="a.offer && (a.offer.wage || a.offer.start_label || a.offer.message)" class="mt-3 rounded-xl bg-orange-500/5 px-3 py-2 text-xs text-muted-foreground ring-1 ring-orange-500/15">
                    <span class="font-semibold text-foreground">{{ $t('applicants.hire.offerSent') }}:</span>
                    <template v-if="a.offer.wage"> ₹{{ rupees(a.offer.wage) }}{{ $t('applicants.hire.perMonth') }}</template>
                    <template v-if="a.offer.start_label"> · {{ $t('applicants.hire.joining') }} {{ a.offer.start_label }}</template>
                    <template v-if="a.offer.message"> · “{{ a.offer.message }}”</template>
                </p>

                <div v-if="expanded.has(a.id)" class="mt-4 border-t pt-4">
                    <ApplicationTracker :steps="a.tracking_steps" class="max-w-md" />
                </div>
            </div>
        </div>

        <div v-else-if="!access.hidden" class="rounded-2xl border bg-card px-5 py-16 text-center shadow-sm">
            <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-muted text-muted-foreground"><Users class="size-7" /></div>
            <p class="mt-4 font-medium">{{ $t('applicants.empty') }}</p>
            <p class="mt-1 text-sm text-muted-foreground">{{ $t('applicants.emptyHint') }}</p>
        </div>
    </div>

    <!-- AI shortlist from the Worker Database -->
    <div v-if="pickOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="pickOpen = false">
        <div class="w-full max-w-md rounded-2xl border bg-card p-6 shadow-xl">
            <h3 class="text-lg font-semibold">{{ $t('applicants.aiPick.title') }}</h3>
            <p class="mt-1 text-sm text-muted-foreground">{{ $t('applicants.aiPick.hint') }}</p>

            <label class="mt-4 block text-xs font-semibold text-muted-foreground">{{ $t('applicants.aiPick.count') }}</label>
            <select v-model.number="pickForm.count" class="mt-1 w-full rounded-xl border bg-background px-4 py-2.5 text-sm">
                <option v-for="n in [3, 5, 10]" :key="n" :value="n">{{ n }}</option>
            </select>

            <label class="mt-4 flex items-center gap-2 text-sm">
                <input v-model="pickForm.auto_call" type="checkbox" class="size-4 accent-orange-600" /> {{ $t('applicants.aiPick.autoCall') }}
            </label>
            <div v-if="pickForm.auto_call" class="mt-3">
                <label class="block text-xs font-semibold text-muted-foreground">{{ $t('applicants.aiPick.callAt') }}</label>
                <input v-model="pickForm.call_at" type="datetime-local" class="mt-1 w-full rounded-xl border bg-background px-4 py-2.5 text-sm" />
                <p class="mt-1 text-xs text-muted-foreground">{{ $t('applicants.screening.hoursHint') }}</p>
                <p v-if="pickForm.errors.call_at" class="mt-1 text-xs text-rose-500">{{ pickForm.errors.call_at }}</p>
            </div>

            <div class="mt-5 flex justify-end gap-2">
                <button class="rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted" @click="pickOpen = false">{{ $t('common.cancel') }}</button>
                <button :disabled="pickForm.processing" class="rounded-xl bg-orange-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-orange-700 disabled:opacity-60" @click="submitPick">
                    {{ pickForm.processing ? $t('applicants.aiPick.working') : $t('applicants.aiPick.go') }}
                </button>
            </div>
        </div>
    </div>

    <!-- AI call: now, or at a date and time -->
    <div v-if="callFor !== null" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="callFor = null">
        <div class="w-full max-w-md rounded-2xl border bg-card p-6 shadow-xl">
            <h3 class="text-lg font-semibold">{{ $t('applicants.screening.popupTitle', { name: callFor.worker.name }) }}</h3>
            <p class="mt-1 text-sm text-muted-foreground">{{ $t('applicants.screening.popupHint') }}</p>

            <div class="mt-4 grid gap-2">
                <label class="flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm" :class="callMode === 'now' ? 'border-orange-500 bg-orange-500/5' : ''">
                    <input v-model="callMode" type="radio" value="now" class="accent-orange-600" /> {{ $t('applicants.screening.callNow') }}
                </label>
                <label class="flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm" :class="callMode === 'later' ? 'border-orange-500 bg-orange-500/5' : ''">
                    <input v-model="callMode" type="radio" value="later" class="accent-orange-600" /> {{ $t('applicants.screening.callLater') }}
                </label>
            </div>

            <div v-if="callMode === 'later'" class="mt-3">
                <input
                    v-model="callAt"
                    type="datetime-local"
                    class="w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                />
                <p class="mt-1 text-xs text-muted-foreground">{{ $t('applicants.screening.hoursHint') }}</p>
            </div>

            <div class="mt-5 flex justify-end gap-2">
                <button class="rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted" @click="callFor = null">{{ $t('common.cancel') }}</button>
                <button
                    :disabled="calling.has(callFor.id) || (callMode === 'later' && !callAt)"
                    class="rounded-xl bg-orange-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-orange-700 disabled:opacity-60"
                    @click="placeCall"
                >
                    {{ callMode === 'now' ? $t('applicants.screening.callNow') : $t('applicants.screening.book') }}
                </button>
            </div>
        </div>
    </div>

    <!-- What was said on a screening call -->
    <ScreeningConversation :call-id="conversationFor" @close="conversationFor = null" />

    <!-- Confirm the interview the worker proposed on the screening call -->
    <div v-if="confirmFor !== null" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="confirmFor = null">
        <div class="w-full max-w-md rounded-2xl border bg-card p-6 shadow-xl">
            <h3 class="text-lg font-semibold">{{ $t('applicants.screening.confirmTitle') }}</h3>
            <p class="mt-1 text-sm text-muted-foreground">{{ $t('applicants.screening.confirmHint') }}</p>

            <label class="mt-4 block text-xs font-semibold text-muted-foreground">{{ $t('applicants.screening.when') }}</label>
            <input
                v-model="confirmForm.interview_at"
                type="datetime-local"
                class="mt-1 w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"
            />
            <p v-if="confirmForm.errors.interview_at" class="mt-1 text-xs text-rose-500">{{ confirmForm.errors.interview_at }}</p>

            <label class="mt-4 block text-xs font-semibold text-muted-foreground">{{ $t('applicants.screening.mode') }}</label>
            <div class="mt-1 inline-flex rounded-xl border bg-card p-1">
                <button
                    v-for="m in (['site', 'phone', 'video'] as const)"
                    :key="m"
                    type="button"
                    class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                    :class="confirmForm.mode === m ? 'bg-orange-500/10 text-orange-600 dark:text-orange-300' : 'text-muted-foreground hover:text-foreground'"
                    @click="confirmForm.mode = m"
                >
                    {{ $t(`applicants.screening.modes.${m}`) }}
                </button>
            </div>

            <div class="mt-5 flex justify-end gap-2">
                <button class="rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted" @click="confirmFor = null">{{ $t('common.cancel') }}</button>
                <button :disabled="confirmForm.processing" class="rounded-xl bg-orange-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-orange-700 disabled:opacity-60" @click="submitConfirm">
                    {{ $t('applicants.screening.confirm') }}
                </button>
            </div>
        </div>
    </div>

    <!-- Hire sheet: pay, joining date and a note, as in the app -->
    <div v-if="hireFor !== null" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="hireFor = null">
        <div class="w-full max-w-md rounded-2xl border bg-card p-6 shadow-xl">
            <h3 class="text-lg font-semibold">{{ $t('applicants.hire.title', { name: hireFor.worker.name }) }}</h3>
            <p class="mt-1 text-sm text-muted-foreground">{{ $t('applicants.hire.hint') }}</p>
            <label for="hire-wage" class="mt-4 block text-xs font-semibold text-muted-foreground">{{ $t('applicants.hire.salary') }}</label>
            <div class="relative mt-1">
                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-muted-foreground">₹</span>
                <input id="hire-wage" v-model="hireForm.offered_wage" type="number" min="0" inputmode="numeric" class="w-full rounded-xl border bg-background py-2.5 pl-7 pr-4 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40" />
            </div>
            <p v-if="hireForm.errors.offered_wage" class="mt-1 text-xs text-rose-500">{{ hireForm.errors.offered_wage }}</p>
            <label for="hire-date" class="mt-4 block text-xs font-semibold text-muted-foreground">{{ $t('applicants.hire.joiningDate') }}</label>
            <input id="hire-date" v-model="hireForm.start_date" type="date" :min="today" class="mt-1 w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40" />
            <p v-if="hireForm.errors.start_date" class="mt-1 text-xs text-rose-500">{{ hireForm.errors.start_date }}</p>
            <label for="hire-note" class="mt-4 block text-xs font-semibold text-muted-foreground">{{ $t('applicants.hire.note') }}</label>
            <textarea id="hire-note" v-model="hireForm.message" rows="2" maxlength="1000" :placeholder="$t('applicants.hire.notePlaceholder')" class="mt-1 w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"></textarea>
            <p v-if="hireForm.errors.message" class="mt-1 text-xs text-rose-500">{{ hireForm.errors.message }}</p>
            <div class="mt-5 flex justify-end gap-2">
                <button class="rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted" @click="hireFor = null">{{ $t('common.cancel') }}</button>
                <button :disabled="hireForm.processing" class="inline-flex items-center gap-1.5 rounded-xl bg-orange-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-orange-700 disabled:opacity-50" @click="submitHire">
                    <Check class="size-4" /> {{ hireFor.status === 'accepted' ? $t('applicants.hire.saveOffer') : $t('applicants.hire.confirm') }}
                </button>
            </div>
        </div>
    </div>

    <!-- Reject with a reason -->
    <div v-if="rejectFor !== null" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="rejectFor = null">
        <div class="w-full max-w-md rounded-2xl border bg-card p-6 shadow-xl">
            <h3 class="text-lg font-semibold">{{ $t('applicants.rejection.title', { name: rejectFor.worker.name }) }}</h3>
            <p class="mt-1 text-sm text-muted-foreground">{{ $t('applicants.rejection.hint') }}</p>
            <div class="mt-4 flex flex-wrap gap-2">
                <button
                    v-for="r in rejectReasons"
                    :key="r"
                    type="button"
                    class="rounded-full border px-3 py-1.5 text-xs font-semibold transition"
                    :class="rejectForm.reason === r ? 'border-rose-500/40 bg-rose-500/10 text-rose-600 dark:text-rose-300' : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
                    @click="rejectForm.reason = r"
                >
                    {{ $t(`applicants.rejection.reasons.${r}`) }}
                </button>
            </div>
            <label class="mt-4 block text-xs font-semibold text-muted-foreground">{{ rejectForm.reason === 'other' ? $t('applicants.rejection.noteRequired') : $t('applicants.rejection.noteOptional') }}</label>
            <textarea v-model="rejectForm.note" rows="2" maxlength="500" :placeholder="$t('applicants.rejection.notePlaceholder')" class="mt-1 w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"></textarea>
            <p v-if="rejectForm.errors.reason || rejectForm.errors.note" class="mt-1 text-xs text-rose-500">{{ rejectForm.errors.reason ?? rejectForm.errors.note }}</p>
            <div class="mt-5 flex justify-end gap-2">
                <button class="rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted" @click="rejectFor = null">{{ $t('common.cancel') }}</button>
                <button :disabled="!canReject || rejectForm.processing" class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-rose-700 disabled:opacity-50" @click="submitReject">
                    {{ $t('applicants.reject') }}
                </button>
            </div>
        </div>
    </div>

    <!-- Schedule or move an interview -->
    <div v-if="interviewFor !== null" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="interviewFor = null">
        <div class="w-full max-w-md rounded-2xl border bg-card p-6 shadow-xl">
            <h3 class="text-lg font-semibold">
                {{ interviewFor.interview ? $t('applicants.interview.rescheduleTitle', { name: interviewFor.worker.name }) : $t('applicants.interview.scheduleTitle', { name: interviewFor.worker.name }) }}
            </h3>
            <p v-if="interviewFor.interview" class="mt-1 text-sm text-muted-foreground">{{ $t('applicants.interview.rescheduleHint') }}</p>

            <label class="mt-4 block text-xs font-semibold text-muted-foreground">{{ $t('applicants.screening.when') }}</label>
            <input v-model="interviewForm.interview_at" type="datetime-local" class="mt-1 w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40" />
            <p v-if="interviewForm.errors.interview_at" class="mt-1 text-xs text-rose-500">{{ interviewForm.errors.interview_at }}</p>

            <label class="mt-4 block text-xs font-semibold text-muted-foreground">{{ $t('applicants.screening.mode') }}</label>
            <div class="mt-1 inline-flex rounded-xl border bg-card p-1">
                <button
                    v-for="m in (['site', 'phone', 'video'] as const)"
                    :key="m"
                    type="button"
                    class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                    :class="interviewForm.mode === m ? 'bg-orange-500/10 text-orange-600 dark:text-orange-300' : 'text-muted-foreground hover:text-foreground'"
                    @click="interviewForm.mode = m"
                >
                    {{ $t(`applicants.screening.modes.${m}`) }}
                </button>
            </div>

            <label class="mt-4 block text-xs font-semibold text-muted-foreground">{{ $t('applicants.interview.note') }}</label>
            <textarea v-model="interviewForm.note" rows="2" maxlength="1000" :placeholder="$t('applicants.interview.notePlaceholder')" class="mt-1 w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"></textarea>

            <div class="mt-5 flex justify-end gap-2">
                <button class="rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted" @click="interviewFor = null">{{ $t('common.cancel') }}</button>
                <button :disabled="!interviewForm.interview_at || interviewForm.processing" class="rounded-xl bg-orange-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-orange-700 disabled:opacity-60" @click="submitInterview">
                    {{ $t('applicants.interview.save') }}
                </button>
            </div>
        </div>
    </div>

    <!-- Review modal -->
    <div v-if="reviewFor !== null" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="reviewFor = null">
        <div class="w-full max-w-md rounded-2xl border bg-card p-6 shadow-xl">
            <h3 class="text-lg font-semibold">Leave a review</h3>
            <div class="mt-4 flex items-center gap-1">
                <button v-for="n in 5" :key="n" type="button" @click="reviewForm.rating = n">
                    <Star class="size-7 transition" :class="n <= reviewForm.rating ? 'text-amber-400' : 'text-muted-foreground/30'" :fill="n <= reviewForm.rating ? 'currentColor' : 'none'" />
                </button>
            </div>
            <textarea v-model="reviewForm.comment" rows="4" placeholder="Share your experience…" class="mt-4 w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"></textarea>
            <p v-if="reviewForm.errors.rating" class="mt-1 text-xs text-rose-500">{{ reviewForm.errors.rating }}</p>
            <div class="mt-4 flex justify-end gap-2">
                <button class="rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted" @click="reviewFor = null">Cancel</button>
                <button :disabled="reviewForm.processing" class="rounded-xl bg-primary px-4 py-2 text-sm font-semibold text-white disabled:opacity-60" @click="submitReview">Submit</button>
            </div>
        </div>
    </div>
</template>
