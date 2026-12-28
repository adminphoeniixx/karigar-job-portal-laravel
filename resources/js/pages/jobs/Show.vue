<script setup lang="ts">
import { craftName } from '@/lib/crafts';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, BadgeCheck, Bookmark, Briefcase, Check, Clock, Gift, IndianRupee, MapPin, Phone, Sun, UserPlus, Users, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BrandWordmark from '@/components/BrandWordmark.vue';
import CompanyAbout, { type Company } from '@/components/CompanyAbout.vue';
import CompanyDetails from '@/components/CompanyDetails.vue';
import FormattedText from '@/components/FormattedText.vue';
import JobMap from '@/components/JobMap.vue';
import JobRequirements, { type JobRequirementFields } from '@/components/JobRequirements.vue';
import PublicNav from '@/components/PublicNav.vue';
import ResumeUpload, { type Resume } from '@/components/ResumeUpload.vue';
import { bonusLabel, feePurposeKey } from '@/lib/jobDetails';
import { rupees, wageText } from '@/lib/utils';

interface Job extends JobRequirementFields {
    id: number;
    title: string;
    description: string;
    category: string | null;
    skills: string[] | null;
    wage_min: string | null;
    wage_max: string | null;
    wage_type: string | null;
    address: string | null;
    city: string | null;
    distance_km?: number | null;
    state: string | null;
    latitude: string | null;
    longitude: string | null;
    vacancies: number;
    contact_mode: 'apply' | 'call' | 'both';
    contact_phone: string | null;
    shift: 'day' | 'night' | 'part_time' | 'overtime' | 'rotational' | 'flexible' | null;
    shifts?: string[] | null;
    work_mode?: 'on_site' | 'remote' | 'both';
    interview_mode?: 'on_site' | 'remote' | 'both';
    shift_hours_label?: string | null;
    gender?: 'male' | 'female' | 'both' | null;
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
    canApply: boolean;
    // false once the employer stopped hiring (plan lapsed) or the job expired.
    isOpen: boolean;
    application: { status: string; created_at: string } | null;
    isSaved: boolean;
    resume: Resume | null;
    // can_apply false: the karigar's KYC is not verified yet.
    verification: { required: boolean; can_apply: boolean; message: string | null } | null;
}>();

const page = usePage();
const isAuthed = computed(() => !!page.props.auth?.user);

const registerHref = computed(() => `/worker/register?redirect=/jobs/${props.job.id}`);
const loginHref = computed(() => `/worker/login?redirect=/jobs/${props.job.id}`);

const statusStyles: Record<string, string> = {
    pending: 'border-amber-500/30 bg-amber-500/10 text-amber-700',
    accepted: 'border-primary/30 bg-accent text-accent-foreground',
    rejected: 'border-rose-500/30 bg-rose-500/10 text-rose-700',
    withdrawn: 'border-foreground/15 bg-secondary text-muted-foreground',
};

const wage = computed(() => {
    return wageText(props.job.wage_min, props.job.wage_max, props.job.wage_type) ?? 'Not disclosed';
});

const canCall = props.job.contact_mode !== 'apply' && !!props.job.contact_phone;
const applyAllowed = props.job.contact_mode !== 'call';

const shiftLabel: Record<string, string> = {
    day: 'Day shift',
    night: 'Night shift',
    part_time: 'Part-time',
    overtime: 'Overtime ready',
    rotational: 'Rotational shift',
    flexible: 'Flexible shift',
};
// Every shift the job offers (QA 7 Dec 2026); older jobs have only `shift`.
const shiftNames = (props.job.shifts?.length ? props.job.shifts : props.job.shift ? [props.job.shift] : []).map((s) => shiftLabel[s] ?? s).join(' · ');
const genderLabel: Record<string, string> = { male: 'jobs.genderMale', female: 'jobs.genderFemale', both: 'jobs.genderBoth' };
// Where the work is done and how the interview is held (older jobs: on-site).
const workModeLabel: Record<string, string> = { on_site: 'jobs.workOnSite', remote: 'jobs.workRemote', both: 'jobs.workBoth' };
const interviewModeLabel: Record<string, string> = { on_site: 'jobs.interviewOnSite', remote: 'jobs.interviewRemote', both: 'jobs.interviewBoth' };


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
const contactPerson = [props.job.contact_name, props.job.contact_designation].filter(Boolean).join(', ');

const { t } = useI18n();

// The extra pay under the wage, named by what it is for: "Overtime up to ₹5,000 a month"
// (17 Dec QA: not "Bonus", the employer pays it for overtime). As the app shows it.
const extraPay = bonusLabel(props.job.incentive_min, props.job.incentive_max, props.job.incentive_type, t);

// The company behind a job that takes calls: name, email and office address (16 Dec 2026, as in the app).
const companyRows = [
    { label: 'jobDetail.companyLabel', value: props.job.contact_company },
    { label: 'jobDetail.emailLabel', value: props.job.contact_email },
    { label: 'jobDetail.addressLabel', value: props.job.contact_address },
].filter((row): row is { label: string; value: string } => !!row.value?.trim());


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
</script>

<template>
    <Head :title="job.title" />

    <div class="theme-paper bg-noise min-h-screen bg-background text-foreground antialiased">
        <PublicNav>
            <Link href="/jobs" class="link-underline">{{ $t('nav.browseJobs') }}</Link>
            <Link href="/worker/register" class="link-underline">{{ $t('landing.forWorkers') }}</Link>
            <Link href="/employer/register" class="link-underline">{{ $t('landing.forEmployers') }}</Link>
            <Link href="/pricing" class="link-underline">Pricing</Link>
        </PublicNav>

        <main class="mx-auto max-w-[64rem] px-6 py-14 lg:px-10">
            <Link href="/jobs" class="link-underline inline-flex items-center gap-1.5 text-sm font-medium text-muted-foreground">
                <ArrowLeft class="size-4" /> {{ $t('jobs.backToJobs') }}
            </Link>

            <!-- Masthead -->
            <div class="mt-8 border-b border-foreground/15 pb-8">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="label-rule text-primary">{{ craftName(job.category) || $t('jobs.browseTitle') }}</div>
                    </div>
                    <button
                        v-if="isAuthed"
                        class="inline-flex items-center gap-1.5 rounded-sm border px-3 py-1.5 text-xs font-semibold transition"
                        :class="isSaved ? 'border-primary/40 bg-accent text-accent-foreground' : 'border-foreground/20 hover:bg-foreground/5'"
                        @click="toggleSave"
                    >
                        <Bookmark class="size-3.5" :fill="isSaved ? 'currentColor' : 'none'" /> {{ isSaved ? $t('jobs.savedJob') : $t('jobs.saveJob') }}
                    </button>
                </div>

                <h1 class="display-lg mt-5 max-w-3xl">{{ job.title }}</h1>
                <p class="mt-4 inline-flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
                    <MapPin class="size-4" /> <template v-if="job.distance_km != null"><b class="font-semibold text-foreground">{{ $t('jobs.kmAway', { km: job.distance_km < 10 ? job.distance_km : Math.round(job.distance_km) }) }}</b> · </template>{{ [job.area, job.city, job.state].filter(Boolean).join(', ') || $t('jobs.locationNA') }}
                    <span class="text-foreground/25">·</span> {{ $t('jobs.by') }} <Link :href="`/companies/${job.employer.id}`" class="link-underline font-semibold text-foreground">{{ job.employer.company_name ?? job.employer.name }}</Link><BadgeCheck v-if="job.employer.verified" class="size-4 text-emerald-600" />
                </p>
            </div>

            <!-- Key facts as a ruled row -->
            <div class="grid grid-cols-2 divide-x divide-foreground/10 border-b border-foreground/10 sm:grid-cols-4">
                <div class="py-7 pr-6">
                    <div class="label-rule text-muted-foreground">{{ $t('jobs.wage') }}</div>
                    <div class="mt-2 text-2xl font-bold tracking-tight">{{ wage }}</div>
                    <div v-if="extraPay" class="mt-1 text-xs font-semibold text-primary">+ {{ extraPay }}</div>
                </div>
                <div class="py-7 pl-6 pr-6 max-sm:border-r-0">
                    <div class="label-rule text-muted-foreground">{{ $t('jobs.vacancies') }}</div>
                    <div class="mt-2 text-2xl font-bold tracking-tight">{{ job.vacancies }}</div>
                </div>
                <div class="py-7 pr-6 sm:pl-6">
                    <div class="label-rule text-muted-foreground">{{ $t('jobs.interested') }}</div>
                    <div class="mt-2 text-sm font-semibold">
                        <span v-if="job.requires_worker_fee" class="inline-flex flex-wrap items-center gap-1.5 text-amber-700"><Wallet class="size-4" /> ₹{{ rupees(job.worker_fee_amount) }}<span v-if="job.worker_fee_purpose" class="text-xs font-medium">{{ $t('jobDetail.feeFor', { purpose: $t(feePurposeKey(job.worker_fee_purpose)) }) }}</span></span>
                        <span v-else class="inline-flex items-center gap-1.5 text-primary"><BadgeCheck class="size-4" /> {{ $t('jobs.noFee') }}</span>
                    </div>
                </div>
                <div class="py-7 pl-6">
                    <div class="label-rule text-muted-foreground">{{ $t('jobForm.shift') }}</div>
                    <div class="mt-2 inline-flex items-center gap-1.5 text-sm font-semibold">
                        <Sun class="size-4 text-primary" /> {{ shiftNames || '—' }}
                    </div>
                    <div v-if="shiftHours" class="mt-1 text-xs text-muted-foreground">{{ shiftHours }}</div>
                    <div v-if="job.gender" class="mt-1 text-xs text-muted-foreground">{{ $t(genderLabel[job.gender]) }}</div>
                </div>
            </div>

            <div class="flex flex-wrap gap-x-8 gap-y-2 border-b border-foreground/10 py-6 text-sm">
                <span><span class="label-rule text-muted-foreground">{{ $t('jobs.workMode') }}</span><span class="ml-3 font-semibold">{{ $t(workModeLabel[job.work_mode ?? 'on_site']) }}</span></span>
                <span><span class="label-rule text-muted-foreground">{{ $t('jobs.interviewMode') }}</span><span class="ml-3 font-semibold">{{ $t(interviewModeLabel[job.interview_mode ?? 'on_site']) }}</span></span>
            </div>

            <div v-if="experienceRange || freshersWelcome" class="border-b border-foreground/10 py-6 text-sm">
                <span class="label-rule text-muted-foreground">{{ $t('jobs.experience') }}</span>
                <span class="ml-3 font-semibold">{{ freshersWelcome ? $t('jobs.freshersWelcome') : `${experienceRange} ${$t('jobs.yrs')}` }}</span>
            </div>

            <!-- English, age, who it is open to, interview hours… -->
            <JobRequirements :job="job" variant="ruled" />

            <div v-if="job.skills?.length" class="flex flex-wrap gap-2 border-b border-foreground/10 py-6">
                <span v-for="s in job.skills" :key="s" class="rounded-sm bg-secondary px-3 py-1 text-xs font-medium text-secondary-foreground">{{ s }}</span>
            </div>

            <div v-if="job.perks?.length" class="flex flex-wrap gap-2 border-b border-foreground/10 py-6">
                <span v-for="perk in job.perks" :key="perk" class="inline-flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                    <Gift class="size-3.5 text-primary" /> {{ perk }}
                </span>
            </div>

            <div class="grid gap-12 py-10 lg:grid-cols-[1.4fr_1fr]">
                <div>
                    <h2 class="label-rule inline-flex items-center gap-2 text-primary"><Briefcase class="size-3.5" /> {{ $t('jobs.description') }}</h2>
                    <FormattedText class="mt-5 leading-relaxed text-foreground/85" :text="job.description" />

                    <div v-if="job.latitude && job.longitude || job.address" class="mt-10">
                        <h2 class="label-rule inline-flex items-center gap-2 text-primary"><MapPin class="size-3.5" /> {{ $t('jobs.jobLocation') }}</h2>
                        <p v-if="job.address" class="mt-4 text-sm leading-relaxed">{{ [job.address, job.city, job.state].filter(Boolean).join(', ') }}</p>
                        <div v-if="job.latitude && job.longitude" class="mt-5 overflow-hidden rounded-sm">
                            <JobMap :lat="Number(job.latitude)" :lng="Number(job.longitude)" height="300px" />
                        </div>
                    </div>
                </div>

                <!-- Apply rail -->
                <aside class="lg:border-l lg:border-foreground/10 lg:pl-10">
                    <div v-if="canCall" class="border-b border-foreground/10 pb-7">
                        <h3 class="text-base font-bold tracking-tight">{{ $t('jobs.callNow') }}</h3>
                        <p class="mt-1.5 text-sm text-muted-foreground">{{ applyAllowed ? $t('jobs.interested') : $t('jobs.callOnly') }}</p>
                        <a :href="`tel:${job.contact_phone}`" class="mt-4 inline-flex items-center gap-2 rounded-sm bg-foreground px-5 py-3 text-sm font-bold text-background transition hover:bg-primary">
                            <Phone class="size-4" /> {{ job.contact_phone }}
                        </a>
                        <p v-if="contactPerson" class="mt-2 text-sm text-muted-foreground">{{ $t('jobs.askFor') }}: <span class="font-semibold text-foreground">{{ contactPerson }}</span></p>
                        <dl v-if="companyRows.length" class="mt-4 space-y-2 text-sm">
                            <div v-for="row in companyRows" :key="row.label">
                                <dt class="label-rule text-muted-foreground">{{ $t(row.label) }}</dt>
                                <dd class="font-semibold break-words">{{ row.value }}</dd>
                            </div>
                        </dl>
                    </div>

                    <!-- GUEST -->
                    <div v-if="!isAuthed && applyAllowed" class="pt-7">
                        <h3 class="text-base font-bold tracking-tight">{{ $t('jobs.interested') }}</h3>
                        <p class="mt-1.5 text-sm text-muted-foreground">{{ $t('landing.forWorkersDesc') }}</p>
                        <div class="mt-5 flex flex-col gap-3">
                            <Link :href="registerHref" class="inline-flex items-center justify-center gap-1.5 rounded-sm bg-primary px-5 py-3 text-sm font-bold text-primary-foreground transition hover:bg-foreground">
                                <UserPlus class="size-4" /> {{ $t('landing.joinFree') }}
                            </Link>
                            <Link :href="loginHref" class="link-underline text-center text-sm font-semibold">{{ $t('jobs.loginToApply') }}</Link>
                        </div>
                    </div>

                    <!-- Already applied -->
                    <div v-else-if="application" class="mt-7 rounded-sm border p-5" :class="statusStyles[application.status] ?? statusStyles.withdrawn">
                        <div class="flex items-center gap-2 text-sm font-bold"><Check class="size-4" /> {{ $t('jobs.applied') }}</div>
                        <p v-if="!isOpen" class="mt-2 text-sm">{{ $t('jobs.noLongerHiring') }}</p>
                        <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                            <span class="inline-flex items-center gap-1.5"><Clock class="size-3.5" /> {{ $t(`workerStatus.${application.status}`) }}</span>
                            <span class="text-xs opacity-70">{{ application.created_at }}</span>
                        </div>
                        <Link href="/worker/applications" class="link-underline mt-3 inline-flex items-center gap-1 text-sm font-semibold">
                            {{ $t('jobs.trackApplications') }} <ArrowRight class="size-3.5" />
                        </Link>
                    </div>

                    <!-- Non-worker -->
                    <p v-else-if="isAuthed && !canApply" class="pt-7 text-sm text-muted-foreground">{{ $t('jobs.loginToApply') }}</p>

                    <!-- Worker, KYC not verified yet -->
                    <div v-else-if="isAuthed && applyAllowed && verification && !verification.can_apply" class="pt-7">
                        <p class="text-sm text-muted-foreground">{{ verification.message }}</p>
                        <Link
                            href="/kyc"
                            class="mt-4 inline-flex w-full items-center justify-center gap-1.5 rounded-sm bg-primary px-6 py-3.5 text-sm font-bold text-primary-foreground transition hover:bg-foreground"
                        >
                            {{ $t('kyc.completeToApply') }} <ArrowRight class="size-4" />
                        </Link>
                    </div>

                    <!-- Worker, not applied -->
                    <div v-else-if="isAuthed && applyAllowed" class="pt-7">
                        <button
                            v-if="!showForm"
                            class="inline-flex w-full items-center justify-center gap-1.5 rounded-sm bg-primary px-6 py-3.5 text-sm font-bold text-primary-foreground transition hover:bg-foreground"
                            @click="showForm = true"
                        >
                            {{ $t('jobs.applyNow') }} <ArrowRight class="size-4" />
                        </button>

                        <form v-else class="space-y-5" @submit.prevent="submitApply">
                            <div>
                                <label class="label-rule block text-muted-foreground">{{ $t('jobs.coverNote') }}</label>
                                <textarea
                                    v-model="form.cover_note"
                                    rows="4"
                                    :placeholder="$t('jobs.coverNotePlaceholder')"
                                    class="mt-2 w-full border-b border-foreground/20 bg-transparent py-2 text-sm outline-none transition placeholder:text-muted-foreground/70 focus:border-primary"
                                ></textarea>
                                <p v-if="form.errors.cover_note" class="mt-1 text-xs text-rose-600">{{ form.errors.cover_note }}</p>
                            </div>
                            <div>
                                <label class="label-rule block text-muted-foreground">{{ $t('jobs.expectedWage') }}</label>
                                <input
                                    v-model="form.expected_wage"
                                    type="number"
                                    min="0"
                                    class="mt-2 w-full border-b border-foreground/20 bg-transparent py-2 text-sm outline-none transition focus:border-primary"
                                />
                                <p v-if="form.errors.expected_wage" class="mt-1 text-xs text-rose-600">{{ form.errors.expected_wage }}</p>
                            </div>
                            <div>
                                <label class="label-rule block text-muted-foreground">{{ $t('resume.title') }}</label>
                                <div class="mt-2"><ResumeUpload :resume="resume" compact /></div>
                            </div>
                            <div class="flex items-center gap-3">
                                <button type="submit" :disabled="form.processing" class="rounded-sm bg-primary px-6 py-3 text-sm font-bold text-primary-foreground transition hover:bg-foreground disabled:opacity-60">
                                    {{ $t('common.submit') }}
                                </button>
                                <button type="button" class="link-underline text-sm font-semibold" @click="showForm = false">
                                    {{ $t('common.cancel') }}
                                </button>
                            </div>
                        </form>
                    </div>
                </aside>
            </div>

            <CompanyAbout v-if="company" :company="company" />
        </main>

        <!-- Footer -->
        <footer class="bg-foreground text-background/70">
            <div class="mx-auto flex max-w-[88rem] flex-wrap items-center justify-between gap-4 px-6 py-10 text-sm lg:px-10">
                <div class="text-[18px] text-background">
                    <BrandWordmark tone="plain" />
                </div>
                <div class="flex flex-wrap gap-6">
                    <Link href="/jobs" class="transition hover:text-background">{{ $t('nav.browseJobs') }}</Link>
                    <Link href="/worker/register" class="transition hover:text-background">{{ $t('landing.joinAsWorker') }}</Link>
                    <Link href="/employer/register" class="transition hover:text-background">{{ $t('nav.postJob') }}</Link>
                    <Link href="/privacy" class="transition hover:text-background">Privacy</Link>
                    <Link href="/delete-account" class="transition hover:text-background">Delete account</Link>
                </div>
            </div>
            <div class="mx-auto max-w-[88rem] border-t border-background/15 px-6 py-6 lg:px-10">
                <CompanyDetails variant="line" />
            </div>
        </footer>
    </div>
</template>
