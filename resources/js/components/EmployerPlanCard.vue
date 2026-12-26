<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Bot, BriefcaseBusiness, Crown, LockOpen } from '@lucide/vue';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

// The employer app's Home "My plan" card on the web dashboard: the same
// numbers from App\Support\PlanCard (QA 4 Dec 2026).

interface Meter {
    limit: number;
    used: number;
    remaining: number;
}

export interface PlanSummary {
    name: string;
    type: string;
    ends_at: string | null;
    days_left: number | null;
    renews: boolean;
    job_posts: Meter | null;
    unlocks: Meter | null;
}

export interface AiCreditSummary {
    available: number;
    minutes: number;
    low: boolean;
}

export interface RecentApplicant {
    id: number;
    name: string;
    place: string | null;
    job_id: number;
    job: string | null;
    stage: string;
    ai_score: number | null;
    applied: string | null;
}

const props = defineProps<{
    plan: PlanSummary | null;
    aiCredits: AiCreditSummary | null;
    applicants: RecentApplicant[];
}>();

const { t } = useI18n();

// They had a job plan and it ran out: say that, not "No plan yet".
const page = usePage();
const ended = computed(() => Boolean(page.props.employerPlanEnded));

const endsLabel = computed(() =>
    props.plan?.ends_at ? new Date(props.plan.ends_at).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' }) : null,
);

const meters = computed(() =>
    [
        props.plan?.job_posts ? { key: 'posts', icon: BriefcaseBusiness, label: t('dashboard.planCard.jobPosts'), meter: props.plan.job_posts } : null,
        props.plan?.unlocks ? { key: 'unlocks', icon: LockOpen, label: t('dashboard.planCard.contactUnlocks'), meter: props.plan.unlocks } : null,
    ].filter((m) => m !== null),
);

const percent = (m: Meter) => (m.limit > 0 ? Math.min(100, Math.round((m.used / m.limit) * 100)) : 0);

const stageLabel = (stage: string) =>
    ({
        pending: t('status.pending'),
        shortlisted: t('dashboard.planCard.shortlisted'),
        interview: t('applicants.stage.interview'),
        hired: t('applicants.stage.hired'),
        rejected: t('status.rejected'),
        withdrawn: t('status.withdrawn'),
    })[stage] ?? stage;

const stageClass = (stage: string) =>
    ({
        shortlisted: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
        interview: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
        hired: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
        rejected: 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
    })[stage] ?? 'bg-muted text-muted-foreground';
</script>

<template>
    <div class="grid gap-4 lg:grid-cols-5">
        <!-- My plan -->
        <div class="rounded-2xl border bg-card p-5 shadow-sm lg:col-span-3">
            <div class="flex items-start gap-3">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                    <Crown class="size-5" />
                </span>
                <div class="min-w-0 flex-1">
                    <div class="text-lg font-bold">{{ plan ? plan.name : ended ? $t('dashboard.planCard.ended') : $t('dashboard.planCard.noPlan') }}</div>
                    <div class="text-sm text-muted-foreground">
                        <template v-if="!plan">{{ ended ? $t('dashboard.planCard.endedHint') : $t('dashboard.planCard.noPlanHint') }}</template>
                        <template v-else>
                            {{ plan.days_left === 1 ? $t('dashboard.planCard.oneDayLeft') : $t('dashboard.planCard.daysLeft', { n: plan.days_left ?? 0 }) }}
                            <template v-if="endsLabel">
                                · {{ plan.renews ? $t('dashboard.planCard.renewsOn', { date: endsLabel }) : $t('dashboard.planCard.endsOn', { date: endsLabel }) }}
                            </template>
                        </template>
                    </div>
                </div>
                <Link href="/subscription" class="shrink-0 text-sm font-semibold text-primary hover:underline">
                    {{ plan ? $t('dashboard.viewPlans') : ended ? $t('myJobs.renewPlan') : $t('dashboard.planCard.buyPlan') }}
                </Link>
            </div>

            <div v-if="meters.length || aiCredits" class="mt-4 grid gap-3 sm:grid-cols-3">
                <div v-for="m in meters" :key="m.key" class="rounded-xl border p-3">
                    <div class="flex items-center gap-1.5 text-xs text-muted-foreground">
                        <component :is="m.icon" class="size-3.5" />
                        {{ m.label }}
                    </div>
                    <div class="mt-1 text-xl font-bold">{{ $t('dashboard.planCard.left', { n: m.meter.remaining.toLocaleString('en-IN') }) }}</div>
                    <div class="text-xs text-muted-foreground">
                        {{ $t('dashboard.planCard.used', { used: m.meter.used.toLocaleString('en-IN'), limit: m.meter.limit.toLocaleString('en-IN') }) }}
                    </div>
                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-muted">
                        <div class="h-full rounded-full bg-primary" :style="{ width: percent(m.meter) + '%' }" />
                    </div>
                </div>
                <div v-if="aiCredits" class="rounded-xl border p-3">
                    <div class="flex items-center gap-1.5 text-xs text-muted-foreground">
                        <Bot class="size-3.5" />
                        {{ $t('nav.aiCredits') }}
                    </div>
                    <div class="mt-1 text-xl font-bold" :class="aiCredits.low ? 'text-rose-700 dark:text-rose-400' : ''">
                        {{ aiCredits.available.toLocaleString('en-IN') }}
                    </div>
                    <div class="text-xs text-muted-foreground">{{ $t('dashboard.planCard.minutes', { n: aiCredits.minutes.toLocaleString('en-IN') }) }}</div>
                    <Link href="/employer/ai-credits" class="mt-1.5 inline-block text-xs font-semibold text-primary hover:underline">
                        {{ $t('dashboard.planCard.buyCredits') }}
                    </Link>
                </div>
            </div>
        </div>

        <!-- Recent applicants -->
        <div class="rounded-2xl border bg-card p-5 shadow-sm lg:col-span-2">
            <h2 class="text-lg font-bold">{{ $t('dashboard.planCard.recentApplicants') }}</h2>
            <p v-if="applicants.length === 0" class="mt-6 text-center text-sm text-muted-foreground">{{ $t('dashboard.planCard.noApplicants') }}</p>
            <ul v-else class="mt-2 divide-y">
                <li v-for="a in applicants" :key="a.id">
                    <Link :href="`/employer/jobs/${a.job_id}/applicants`" class="flex items-center gap-3 py-2.5 transition hover:opacity-80">
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-semibold">{{ a.name }}</div>
                            <div class="truncate text-xs text-muted-foreground">
                                {{ [a.job, a.place, a.applied].filter(Boolean).join(' · ') }}
                            </div>
                        </div>
                        <span
                            v-if="a.ai_score !== null && a.stage === 'pending'"
                            class="shrink-0 rounded-md bg-violet-500/10 px-2 py-0.5 text-[11px] font-semibold text-violet-700 dark:text-violet-300"
                            >{{ $t('dashboard.planCard.match', { score: a.ai_score }) }}</span
                        >
                        <span v-else class="shrink-0 rounded-md px-2 py-0.5 text-[11px] font-semibold" :class="stageClass(a.stage)">{{
                            stageLabel(a.stage)
                        }}</span>
                    </Link>
                </li>
            </ul>
        </div>
    </div>
</template>
