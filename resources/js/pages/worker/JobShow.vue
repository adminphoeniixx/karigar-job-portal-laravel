<script setup lang="ts">
import { craftName } from '@/lib/crafts';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, BadgeCheck, Bookmark, Briefcase, Check, Clock, Gift, Handshake, House, IndianRupee, MapPin, Phone, Sun, Users, Video, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import ApplicationTracker from '@/components/ApplicationTracker.vue';
import CompanyAbout, { type Company } from '@/components/CompanyAbout.vue';
import FormattedText from '@/components/FormattedText.vue';
import JobMap from '@/components/JobMap.vue';
import JobRequirements, { type JobRequirementFields } from '@/components/JobRequirements.vue';
import PageHeader from '@/components/PageHeader.vue';
import ResumeUpload, { type Resume } from '@/components/ResumeUpload.vue';
import { bonusLabel, feePurposeKey } from '@/lib/jobDetails';
import { rupees, wageText } from '@/lib/utils';

interface TrackStep { key: string; state: 'done' | 'current' | 'upcoming' | 'rejected' | 'skipped'; at: string | null; result: string | null }

interface Job extends JobRequirementFields {
    id: number;
    // km from the karigar's point, as on the job card.
    distance_km?: number | null;
    title: string;
    description: string;
    category: string | null;
    skills: string[] | null;
    wage_min: string | null;
    wage_max: string | null;
    wage_type: string | null;
    address: string | null;
    city: string | null;
    state: string | null;
    latitude: string | null;
    longitude: string | null;
    vacancies: number;
    created_at: string;
    expires_at: string | null;
    contact_mode: 'apply' | 'call' | 'both';
    contact_phone: string | null;
    shift: 'day' | 'night' | 'part_time' | 'overtime' | 'rotational' | 'flexible' | null;
    shifts?: string[] | null;
    shift_hours_label?: string | null;
    gender?: 'male' | 'female' | 'both' | null;
    work_mode?: 'on_site' | 'remote' | 'both';
    interview_mode?: 'on_site' | 'remote';
    shift_start?: string | null;
    shift_end?: string | null;
    experience_min?: number | null;
    experience_max?: number | null;
    contact_name?: string | null;
    contact_designation?: string | null;
    perks: string[] | null;
    requires_worker_fee: boolean;
    worker_fee_amount: string | null;
    worker_fee_purpose?: string | null;
    hiring_urgency?: string | null;
    area?: string | null;
    incentive_min?: string | null;
    contact_company?: string | null;
    contact_email?: string | null;
    contact_address?: string | null;
    employer: { id: number; name: string; company_name?: string; logo_url?: string | null; verified?: boolean };
}

const props = defineProps<{
    company: Company | null;
    job: Job;
    employerRating: { average: number; count: number } | null;
    application: { status: string; created_at: string; tracking_steps: TrackStep[] } | null;
    // false once the employer stopped hiring (plan lapsed) or the job expired.
    isOpen: boolean;
    isSaved: boolean;
    resume: Resume | null;
    // can_apply false: the karigar's KYC is not verified yet.
    verification: { required: boolean; can_apply: boolean; message: string | null };
}>();

const employerLine = (() => {
    const r = props.employerRating;
    return r && r.count ? `by ${(props.job.employer.company_name ?? props.job.employer.name)} · ★ ${r.average} (${r.count})` : `by ${(props.job.employer.company_name ?? props.job.employer.name)}`;
})();

defineOptions({ layout: { breadcrumbs: [{ title: 'Browse Jobs', href: '/worker/jobs' }, { title: 'Job', href: '#' }] } });

const statusPill: Record<string, string> = {
    pending: 'border-amber-500/30 bg-amber-500/10 text-amber-600 dark:text-amber-300',
    accepted: 'border-orange-500/30 bg-orange-500/10 text-orange-600 dark:text-orange-300',
    rejected: 'border-rose-500/30 bg-rose-500/10 text-rose-600 dark:text-rose-300',
    withdrawn: 'border-border bg-muted text-muted-foreground',
};

const wage = (() => {
    return wageText(props.job.wage_min, props.job.wage_max, props.job.wage_type) ?? 'Not disclosed';
})();

const canCall = props.job.contact_mode !== 'apply' && !!props.job.contact_phone;
const canApply = props.job.contact_mode !== 'call';

const showForm = ref(false);
const form = useForm({ cover_note: '', expected_wage: '' });

const submitApply = () => {
    form.post(`/jobs/${props.job.id}/apply`, {
        preserveScroll: true,
        onSuccess: () => {
            showForm.value = false;
            form.reset();
        },
    });
};

const toggleSave = () => router.post(`/jobs/${props.job.id}/save`, {}, { preserveScroll: true });

const shiftLabel: Record<string, string> = {
    day: 'jobs.dayShift',
    night: 'jobs.nightShift',
    part_time: 'jobs.partTimeShift',
    overtime: 'jobs.overtimeShift',
    rotational: 'jobs.rotationalShift',
    flexible: 'jobs.flexibleShift',
};
// Every shift the job offers (QA 7 Dec 2026); older jobs have only `shift`.
const shiftKeys = computed(() => (props.job.shifts?.length ? props.job.shifts : props.job.shift ? [props.job.shift] : []).filter((s) => shiftLabel[s]));
const genderLabel: Record<string, string> = { male: 'jobs.genderMale', female: 'jobs.genderFemale', both: 'jobs.genderBoth' };
// Where the work is done and how the interview is held (older jobs: on-site).
const workModeLabel: Record<string, string> = { on_site: 'jobs.workOnSite', remote: 'jobs.workRemote', both: 'jobs.workBoth' };
const interviewModeLabel: Record<string, string> = { on_site: 'jobs.interviewOnSite', remote: 'jobs.interviewRemote' };


// "09:00" → "9:00 AM"
const hour12 = (time: string): string => {
    const [h, m] = time.split(':').map(Number);
    return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
};
// The server's one-line hours cover every shift type (rotational shifts, flexible hours).
const shiftHours =
    props.job.shift_hours_label ?? (props.job.shift_start && props.job.shift_end ? `${hour12(props.job.shift_start)} – ${hour12(props.job.shift_end)}` : null);

// The experience asked for: "2–5", "2+", "0–3"; null when the job does not say.
const experienceRange = (() => {
    const { experience_min: min, experience_max: max } = props.job;
    if (min != null && max != null) return min === max ? `${min}` : `${min}–${max}`;
    if (min != null) return min === 0 ? null : `${min}+`;
    if (max != null) return `0–${max}`;
    return null;
})();
const freshersWelcome = props.job.experience_min === 0 && props.job.experience_max == null;

// Who picks up when a karigar calls.
const { t } = useI18n();

const contactPerson = [props.job.contact_name, props.job.contact_designation].filter(Boolean).join(', ');

// The extra pay under the wage, named by what it is for: "Overtime up to ₹5,000 a month"
// (17 Dec QA: not "Bonus", the employer pays it for overtime). As the app shows it.
const extraPay = bonusLabel(props.job.incentive_min, props.job.incentive_max, props.job.incentive_type, t);

// The company behind a job that takes calls: name, email and office address (16 Dec 2026, as in the app).
const companyRows = [
    { label: 'jobDetail.companyLabel', value: props.job.contact_company },
    { label: 'jobDetail.emailLabel', value: props.job.contact_email },
    { label: 'jobDetail.addressLabel', value: props.job.contact_address },
].filter((row): row is { label: string; value: string } => !!row.value?.trim());


const fmtDate = (iso: string | null): string =>
    iso ? new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) : '';
</script>

<template>
    <Head :title="job.title" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <Link href="/worker/jobs" class="inline-flex items-center gap-1.5 text-sm font-medium text-muted-foreground transition hover:text-foreground">
            <ArrowLeft class="size-4" /> {{ $t('jobs.backToJobs') }}
        </Link>

        <PageHeader :icon="Briefcase" :title="job.title" :description="employerLine">
            <template #action>
                <button
                    class="inline-flex items-center gap-1.5 rounded-xl border px-4 py-2 text-sm font-semibold transition"
                    :class="isSaved ? 'border-orange-500/30 bg-orange-500/10 text-orange-600 dark:text-orange-300' : 'hover:bg-muted'"
                    @click="toggleSave"
                >
                    <Bookmark class="size-4" :fill="isSaved ? 'currentColor' : 'none'" /> {{ isSaved ? $t('jobs.savedJob') : $t('jobs.saveJob') }}
                </button>
            </template>
        </PageHeader>

        <div class="grid gap-6 lg:grid-cols-3">
            <!-- Details -->
            <div class="lg:col-span-2">
                <div class="rounded-2xl border bg-card p-6 shadow-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        <span v-if="job.category" class="rounded-full bg-orange-500/10 px-3 py-1 text-xs font-semibold text-orange-600 dark:text-orange-300">{{ craftName(job.category) }}</span>
                        <span class="inline-flex items-center gap-1 text-sm text-muted-foreground"><MapPin class="size-4" /> <template v-if="job.distance_km != null"><b class="font-semibold text-foreground">{{ $t('jobs.kmAway', { km: job.distance_km < 10 ? job.distance_km : Math.round(job.distance_km) }) }}</b> · </template>{{ [job.area, job.city, job.state].filter(Boolean).join(', ') || $t('jobs.locationNA') }}</span>
                        <span class="inline-flex items-center gap-1 text-sm text-muted-foreground"><Clock class="size-4" /> {{ $t('jobs.posted') }} {{ fmtDate(job.created_at) }}</span>
                        <span class="inline-flex items-center gap-1 rounded-full bg-violet-500/10 px-3 py-1 text-xs font-semibold text-violet-700 dark:text-violet-300"><House class="size-3.5" /> {{ $t(workModeLabel[job.work_mode ?? 'on_site']) }}</span>
                        <span class="inline-flex items-center gap-1 rounded-full bg-violet-500/10 px-3 py-1 text-xs font-semibold text-violet-700 dark:text-violet-300"><component :is="job.interview_mode === 'remote' ? Video : Handshake" class="size-3.5" /> {{ $t(interviewModeLabel[job.interview_mode ?? 'on_site']) }}</span>
                        <span v-if="job.shift" class="inline-flex items-center gap-1 rounded-full bg-amber-500/10 px-3 py-1 text-xs font-semibold text-amber-600 dark:text-amber-300"><Sun class="size-3.5" /> {{ shiftKeys.map((s: string) => $t(shiftLabel[s])).join(' · ') }}<template v-if="shiftHours"> · {{ shiftHours }}</template></span>
                        <span v-if="job.gender" class="inline-flex items-center gap-1 rounded-full bg-sky-500/10 px-3 py-1 text-xs font-semibold text-sky-600 dark:text-sky-300"><Users class="size-3.5" /> {{ $t(genderLabel[job.gender]) }}</span>
                        <span v-if="experienceRange || freshersWelcome" class="inline-flex items-center gap-1 rounded-full bg-sky-500/10 px-3 py-1 text-xs font-semibold text-sky-600 dark:text-sky-300">{{ $t('jobs.experience') }}: {{ freshersWelcome ? $t('jobs.freshersWelcome') : `${experienceRange} ${$t('jobs.yrs')}` }}</span>
                        <span v-if="job.requires_worker_fee" class="inline-flex items-center gap-1 rounded-full bg-amber-500/10 px-3 py-1 text-xs font-semibold text-amber-600 dark:text-amber-300"><Wallet class="size-3.5" /> {{ $t('jobs.joiningFee') }}: ₹{{ rupees(job.worker_fee_amount) }}<template v-if="job.worker_fee_purpose"> · {{ $t('jobDetail.feeFor', { purpose: $t(feePurposeKey(job.worker_fee_purpose)) }) }}</template></span>
                        <span v-else class="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-3 py-1 text-xs font-semibold text-emerald-600 dark:text-emerald-300"><BadgeCheck class="size-3.5" /> {{ $t('jobs.noFee') }}</span>
                        <span v-if="job.expires_at" class="inline-flex items-center gap-1 rounded-full bg-rose-500/10 px-3 py-1 text-xs font-semibold text-rose-600 dark:text-rose-300">{{ $t('jobs.applyBy') }} {{ fmtDate(job.expires_at) }}</span>
                    </div>

                    <div class="mt-5 grid gap-3 sm:grid-cols-2">
                        <div class="flex items-center gap-3 rounded-xl border p-4">
                            <span class="flex size-10 items-center justify-center rounded-xl bg-orange-500/10 text-orange-600 dark:text-orange-300"><IndianRupee class="size-5" /></span>
                            <div>
                                <div class="text-xs text-muted-foreground">{{ $t('jobs.wage') }}</div>
                                <div class="font-semibold">{{ wage }}</div>
                                <div v-if="extraPay" class="mt-0.5 text-xs font-semibold text-emerald-700 dark:text-emerald-300">+ {{ extraPay }}</div>
                            </div>
                        </div>
                        <div class="flex items-center gap-3 rounded-xl border p-4">
                            <span class="flex size-10 items-center justify-center rounded-xl bg-rose-500/10 text-rose-600 dark:text-rose-300"><Users class="size-5" /></span>
                            <div><div class="text-xs text-muted-foreground">{{ $t('jobs.vacancies') }}</div><div class="font-semibold">{{ job.vacancies }}</div></div>
                        </div>
                    </div>

                    <div v-if="job.skills?.length" class="mt-5 flex flex-wrap gap-1.5">
                        <span v-for="s in job.skills" :key="s" class="rounded-full bg-muted px-3 py-1 text-xs font-medium text-muted-foreground">{{ s }}</span>
                    </div>

                    <div v-if="job.perks?.length" class="mt-5 border-t pt-5">
                        <h2 class="mb-2 flex items-center gap-1.5 text-sm font-semibold text-orange-600 dark:text-orange-300"><Gift class="size-4" /> {{ $t('jobs.perks') }}</h2>
                        <div class="flex flex-wrap gap-1.5">
                            <span v-for="perk in job.perks" :key="perk" class="rounded-full bg-emerald-500/10 px-3 py-1 text-xs font-semibold text-emerald-600 dark:text-emerald-300">✓ {{ perk }}</span>
                        </div>
                    </div>

                    <!-- English, age, who it is open to, interview hours… -->
                    <div v-if="job.english || job.interview_start || job.other_requirements || job.work_days?.length || job.reach || job.languages?.length || job.assets?.length" class="mt-5 border-t pt-5">
                        <h2 class="mb-3 text-sm font-semibold text-orange-600 dark:text-orange-300">{{ $t('jobDetail.sectionTitle') }}</h2>
                        <JobRequirements :job="job" />
                    </div>

                    <div class="mt-5 border-t pt-5">
                        <h2 class="mb-2 text-sm font-semibold text-orange-600 dark:text-orange-300">{{ $t('jobs.description') }}</h2>
                        <FormattedText class="text-sm leading-relaxed text-muted-foreground" :text="job.description" />
                    </div>

                    <div v-if="job.latitude && job.longitude" class="mt-5 border-t pt-5">
                        <h2 class="mb-2 flex items-center gap-1.5 text-sm font-semibold text-orange-600 dark:text-orange-300"><MapPin class="size-4" /> {{ $t('jobs.jobLocation') }}</h2>
                        <p v-if="job.address" class="mb-3 text-sm text-muted-foreground">{{ [job.address, job.city, job.state].filter(Boolean).join(', ') }}</p>
                        <JobMap :lat="Number(job.latitude)" :lng="Number(job.longitude)" height="280px" />
                        <a
                            :href="`https://www.google.com/maps?q=${job.latitude},${job.longitude}`"
                            target="_blank"
                            rel="noopener"
                            class="mt-2 inline-block text-xs font-semibold text-primary hover:underline"
                        >{{ $t('jobs.openMaps') }}</a>
                    </div>
                </div>

                <CompanyAbout v-if="company" :company="company" variant="card" class="mt-6" />
            </div>

            <!-- Apply card -->
            <div>
                <div class="sticky top-6 rounded-2xl border bg-card p-6 shadow-sm">
                    <!-- Already applied -->
                    <div v-if="application">
                        <p v-if="!isOpen" class="mb-3 rounded-xl border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-sm text-amber-800 dark:text-amber-300">
                            {{ $t('jobs.noLongerHiring') }}
                        </p>
                        <div class="rounded-xl border p-4" :class="statusPill[application.status] ?? statusPill.withdrawn">
                            <div class="flex items-center gap-2 text-sm font-bold"><Check class="size-4" /> {{ $t('jobs.applied') }}</div>
                            <div class="mt-2 inline-flex items-center gap-1.5 text-sm"><Clock class="size-3.5" /> {{ $t('kyc.status') }}: <b>{{ $t(`workerStatus.${application.status}`) }}</b></div>
                            <div class="mt-1 text-xs opacity-70">{{ $t('jobs.applied') }} {{ application.created_at }}</div>
                        </div>
                        <ApplicationTracker :steps="application.tracking_steps" class="mt-5 rounded-xl border bg-card p-4" />
                        <Link href="/worker/applications" class="mt-4 inline-flex w-full items-center justify-center gap-1 rounded-xl border px-4 py-2.5 text-sm font-semibold transition hover:bg-muted">
                            {{ $t('jobs.trackApplications') }} <ArrowRight class="size-3.5" />
                        </Link>
                    </div>

                    <!-- Apply / call -->
                    <div v-else>
                        <h2 class="text-base font-bold">{{ $t('jobs.interested') }}</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ canCall && !canApply ? $t('jobs.callOnly') : canCall ? $t('jobs.callOrApply') : $t('jobs.applyTrack') }}
                        </p>

                        <a
                            v-if="canCall"
                            :href="`tel:${job.contact_phone}`"
                            class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-semibold text-white shadow-lg shadow-emerald-600/25 transition hover:bg-emerald-700 active:scale-95"
                        >
                            <Phone class="size-4" /> {{ $t('jobs.callNow') }} · {{ job.contact_phone }}
                        </a>
                        <p v-if="canCall && contactPerson" class="mt-2 text-center text-xs text-muted-foreground">{{ $t('jobs.askFor') }}: <span class="font-semibold text-foreground">{{ contactPerson }}</span></p>
                        <dl v-if="canCall && companyRows.length" class="mt-4 grid grid-cols-[5rem_1fr] gap-x-3 gap-y-1.5 border-t pt-3 text-xs">
                            <template v-for="row in companyRows" :key="row.label">
                                <dt class="text-muted-foreground">{{ $t(row.label) }}</dt>
                                <dd class="font-medium break-words">{{ row.value }}</dd>
                            </template>
                        </dl>

                        <div v-if="canApply && !verification.can_apply" class="mt-4">
                            <p class="rounded-xl bg-amber-500/10 px-3 py-2 text-xs text-amber-800 dark:text-amber-300">{{ verification.message }}</p>
                            <Link
                                href="/kyc"
                                class="mt-3 inline-flex w-full items-center justify-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white shadow-lg shadow-orange-600/25 transition hover:opacity-90 active:scale-95"
                            >
                                {{ $t('kyc.completeToApply') }} <ArrowRight class="size-4" />
                            </Link>
                        </div>

                        <button
                            v-else-if="canApply && !showForm"
                            class="mt-4 inline-flex w-full items-center justify-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white shadow-lg shadow-orange-600/25 transition hover:opacity-90 active:scale-95"
                            @click="showForm = true"
                        >
                            {{ $t('jobs.applyNow') }} <ArrowRight class="size-4" />
                        </button>

                        <form v-else-if="canApply" class="mt-4 space-y-3" @submit.prevent="submitApply">
                            <div>
                                <label class="mb-1.5 block text-xs font-medium text-muted-foreground">{{ $t('jobs.coverNote') }}</label>
                                <textarea v-model="form.cover_note" rows="4" :placeholder="$t('jobs.coverNotePlaceholder')" class="w-full rounded-xl border bg-background px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"></textarea>
                                <p v-if="form.errors.cover_note" class="mt-1 text-xs text-rose-500">{{ form.errors.cover_note }}</p>
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-medium text-muted-foreground">{{ $t('jobs.expectedWage') }}</label>
                                <input v-model="form.expected_wage" type="number" min="0" class="w-full rounded-xl border bg-background px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40" />
                                <p v-if="form.errors.expected_wage" class="mt-1 text-xs text-rose-500">{{ form.errors.expected_wage }}</p>
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-medium text-muted-foreground">{{ $t('resume.title') }}</label>
                                <ResumeUpload :resume="resume" compact />
                            </div>
                            <div class="flex gap-2">
                                <button type="submit" :disabled="form.processing" class="flex-1 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-60">{{ $t('common.submit') }}</button>
                                <button type="button" class="rounded-xl border px-4 py-2.5 text-sm font-semibold transition hover:bg-muted" @click="showForm = false">{{ $t('common.cancel') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
