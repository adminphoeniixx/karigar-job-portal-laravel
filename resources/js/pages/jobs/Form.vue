<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    BadgeCheck,
    Bot,
    BriefcaseBusiness,
    Building2,
    CalendarClock,
    CalendarDays,
    Check,
    ClipboardCheck,
    Clock,
    Flame,
    Gift,
    GraduationCap,
    House,
    IndianRupee,
    LifeBuoy,
    ListChecks,
    Lock,
    Mail,
    MapPin,
    Minus,
    Pencil,
    Phone,
    Plus,
    RotateCcw,
    Settings2,
    ShieldAlert,
    Shuffle,
    SlidersHorizontal,
    Sparkles,
    Target,
    TriangleAlert,
    UserRound,
    UserRoundCheck,
    Users,
    Wallet,
    X,
} from '@lucide/vue';
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import CitySelect from '@/components/CitySelect.vue';
import InputError from '@/components/InputError.vue';
import JobMap from '@/components/JobMap.vue';
import JobTitleCombobox, { type JobProfile } from '@/components/JobTitleCombobox.vue';
import ChoiceChips from '@/components/job-form/ChoiceChips.vue';
import DayPicker from '@/components/job-form/DayPicker.vue';
import MatchingKarigarsPanel from '@/components/job-form/MatchingKarigarsPanel.vue';
import PlaceSearch, { type Place } from '@/components/job-form/PlaceSearch.vue';
import RichTextarea from '@/components/job-form/RichTextarea.vue';
import TagPicker from '@/components/job-form/TagPicker.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useMapPin } from '@/composables/useMapPin';
import { citiesFor, indianStates } from '@/data/indianLocations';
import {
    ageRange,
    assetLabel,
    ASSETS,
    assetKey,
    DEFAULT_WORK_DAYS,
    daysLabel,
    ENGLISH_LEVELS,
    englishKey,
    type ExperienceLevel,
    experienceLevelOf,
    FEE_PURPOSES,
    feePurposeKey,
    hoursLabel,
    minutesBetween,
    WORK_DAYS_PER_WEEK,
} from '@/lib/jobDetails';
import { showFormErrors } from '@/lib/formErrors';
import { plainText } from '@/lib/formattedText';
import { keepMobileDigits } from '@/lib/phone';
import { plainNumber } from '@/lib/utils';

interface Job {
    id: number;
    title: string;
    description: string;
    category: string | null;
    skills: string[] | null;
    wage_min: string | null;
    wage_max: string | null;
    wage_type: string | null;
    address: string | null;
    area?: string | null;
    city: string | null;
    state: string | null;
    work_mode: 'on_site' | 'remote' | 'both';
    interview_mode: 'on_site' | 'remote' | 'both';
    latitude: string | null;
    longitude: string | null;
    vacancies: number;
    experience_min: number | null;
    experience_max: number | null;
    status: string;
    published_at?: string | null;
    expires_at: string | null;
    contact_mode: 'apply' | 'call' | 'both';
    contact_phone: string | null;
    contact_name: string | null;
    contact_designation: string | null;
    contact_company?: string | null;
    contact_email?: string | null;
    contact_address?: string | null;
    shift: 'day' | 'night' | 'part_time' | 'overtime' | 'rotational' | 'flexible' | null;
    shifts?: string[] | null;
    shift_start: string | null;
    shift_end: string | null;
    shift_timings: { start: string; end: string }[] | null;
    work_hours: number | null;
    work_hours_period: 'day' | 'week' | null;
    core_start: string | null;
    core_end: string | null;
    gender: 'male' | 'female' | 'both' | null;
    perks: string[] | null;
    requires_worker_fee: boolean;
    worker_fee_amount: string | null;
    worker_fee_purpose?: string | null;
    worker_fee_receiver?: string | null;
    worker_fee_note?: string | null;
    ai_shortlist_enabled: boolean;
    ai_call_enabled: boolean;
    // The job details (2026-11-19, redone 2026-11-22).
    english?: string | null;
    age_min?: number | null;
    age_max?: number | null;
    languages?: string[] | null;
    assets?: string[] | null;
    reach?: 'nearby' | 'city' | null;
    reach_km?: number | null;
    reach_city?: string | null;
    reach_state?: string | null;
    relocation_allowed?: boolean | null;
    incentive_min?: string | null;
    incentive_max?: string | null;
    incentive_type?: string | null;
    work_days?: string[] | null;
    interview_days?: string[] | null;
    interview_start?: string | null;
    interview_end?: string | null;
    interview_address?: string | null;
    hiring_urgency?: 'asap' | 'soon' | 'immediate' | 'can_wait' | null;
    other_requirements?: string | null;
    qualifications?: string[] | null;
    certifications?: string[] | null;
}

type ReqField = 'experience_level' | 'english' | 'gender' | 'reach';

interface RequirementDefaults {
    values: Record<ReqField, string>;
    jobs: number;
    // The requirements the category's jobs answered; the rest are the usual values.
    from_jobs: ReqField[];
}

// A job with no plan live period stays up 30 days unless changed, as in the app.
const defaultExpiry = () => {
    const d = new Date();
    d.setDate(d.getDate() + 30);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

const props = defineProps<{
    defaultExpiresAt?: string | null;
    job: Job | null;
    freePostAvailable?: boolean;
    // Set while the employer's business is not verified yet: the job can only be saved as a draft.
    verificationBlock?: string | null;
    verificationStatus?: string;
    // Skills to suggest per category, and the perks to offer (the usual ones
    // plus this employer's own from earlier jobs).
    categorySkills: Record<string, string[]>;
    // Job titles for the title dropdown, each with its category.
    jobProfiles: JobProfile[];
    perkOptions: string[];
    // Which AI switches the admin has on platform-wide; the rest show disabled.
    aiOptions: {
        shortlist_available: boolean;
        call_available: boolean;
        // AI calls are paid for with credits; `can_enable` false = recharge first.
        credits?: { enabled: boolean; balance: number; min_for_job: number; can_enable: boolean };
    };
    // The lists and limits for the job details.
    detailOptions: {
        spoken_languages: string[];
        max_languages?: number;
        max_assets?: number;
        age_min: number;
        age_max: number;
        nearby_km: number;
        reach_km_min?: number;
        reach_km_max?: number;
        reach_km_quick?: number[];
        qualifications?: string[];
        certifications?: string[];
        max_qualifications?: number;
    };
    // Per category, the requirements most of its jobs ask ('' = the usual ones).
    requirementDefaults: Record<string, RequirementDefaults>;
    // "Need help? Call …"
    support: { phone: string; hours: string };
    // The business name the preview shows under the title.
    companyName?: string | null;
    // "Fill from my business profile" under the contact box.
    savedCompany?: { name: string; address: string } | null;
    // An edited job whose contact email was proved already.
    contactEmailVerified?: boolean;
}>();

const isEdit = props.job !== null;

defineOptions({
    layout: { breadcrumbs: [{ title: 'My Jobs', href: '/employer/jobs' }] },
});

const page = usePage();
const { t } = useI18n();

// Which words the "verify your business" notice uses: not sent yet, being checked, or refused.
const verifyStage = computed(() =>
    props.verificationStatus === 'pending' ? 'Pending' : props.verificationStatus === 'rejected' ? 'Rejected' : 'New',
);
const categories = computed(() => (page.props.categories as string[] | undefined) ?? []);

// "Other (not in the list)": the job goes out with no category. Karigars then
// find it only by searching, since feeds and alerts follow the category. A
// live job saved that way shows Other again when edited.
const OTHER = '__other__';

const form = useForm({
    title: props.job?.title ?? '',
    description: props.job?.description ?? '',
    category: props.job ? (props.job.category ?? (props.job.published_at ? OTHER : '')) : '',
    skills: props.job?.skills ?? [],
    wage_min: plainNumber(props.job?.wage_min),
    wage_max: plainNumber(props.job?.wage_max),
    // Wages are monthly only (App\Support\Wage).
    wage_type: 'monthly',
    address: props.job?.address ?? '',
    // The area / locality under the city (as the app asks it).
    area: props.job?.area ?? '',
    city: props.job?.city ?? '',
    state: props.job?.state ?? '',
    // The interview follows it (the server sets interview_mode from it).
    work_mode: props.job?.work_mode ?? 'on_site',
    latitude: props.job?.latitude ?? '',
    longitude: props.job?.longitude ?? '',
    vacancies: props.job?.vacancies ?? 1,
    experience_min: props.job?.experience_min ?? ('' as number | ''),
    experience_max: props.job?.experience_max ?? ('' as number | ''),
    status: props.job?.status ?? 'active',
    expires_at: props.job ? (props.job.expires_at?.slice(0, 10) ?? '') : (props.defaultExpiresAt ?? defaultExpiry()),
    // "Both" by default, as in the app, so the contact person is asked for.
    contact_mode: props.job?.contact_mode ?? 'both',
    // A new job's contact starts empty; the employer types it (QA 7 Dec 2026).
    contact_phone: props.job?.contact_phone ?? '',
    contact_name: props.job?.contact_name ?? '',
    contact_designation: props.job?.contact_designation ?? '',
    // The company shown with the contact on a job that takes calls (as the app asks it).
    contact_company: props.job?.contact_company ?? '',
    contact_email: props.job?.contact_email ?? '',
    contact_address: props.job?.contact_address ?? '',
    // A new job starts on a day shift, 9 AM – 6 PM.
    shift: props.job?.shift ?? (isEdit ? '' : 'day'),
    // Every shift offered (QA 7 Dec 2026); `shift` is the one the hours follow.
    shifts: props.job?.shifts?.length ? [...props.job.shifts] : props.job?.shift ? [props.job.shift] : isEdit ? [] : ['day'],
    shift_start: props.job?.shift_start ?? (isEdit ? '' : '09:00'),
    shift_end: props.job?.shift_end ?? (isEdit ? '' : '18:00'),
    shift_timings: props.job?.shift_timings?.length ? props.job.shift_timings.map((t) => ({ ...t })) : [{ start: '', end: '' }],
    work_hours: props.job?.work_hours ?? '',
    work_hours_period: props.job?.work_hours_period ?? 'day',
    core_start: props.job?.core_start ?? '',
    core_end: props.job?.core_end ?? '',
    gender: (props.job?.gender ?? '') as string,
    perks: props.job?.perks ?? [],
    requires_worker_fee: props.job?.requires_worker_fee ?? false,
    worker_fee_amount: props.job?.worker_fee_amount ?? '',
    worker_fee_purpose: props.job?.worker_fee_purpose ?? '',
    // Who takes the fee, and why when it is for something else.
    worker_fee_receiver: props.job?.worker_fee_receiver ?? '',
    worker_fee_note: props.job?.worker_fee_note ?? '',
    ai_shortlist_enabled: props.job?.ai_shortlist_enabled ?? true,
    // A new job starts with AI calls on only when there are credits to pay for them.
    ai_call_enabled: props.job?.ai_call_enabled ?? (props.aiOptions.credits?.can_enable ?? true),
    // The job details. A new job starts on Monday–Saturday with interviews
    // 11 AM – 4 PM; an older job keeps whatever it never said.
    english: props.job?.english === 'none' ? 'basic' : (props.job?.english ?? ''),
    age_min: props.job?.age_min ?? ('' as number | ''),
    age_max: props.job?.age_max ?? ('' as number | ''),
    languages: props.job?.languages ?? [],
    assets: props.job?.assets ?? [],
    reach: (props.job?.reach ?? '') as string,
    // Nearby: how far from the pin, in km. City: the city picked.
    reach_km: (props.job?.reach_km ?? props.detailOptions.nearby_km ?? 10) as number,
    reach_city: props.job?.reach_city ?? '',
    reach_state: props.job?.reach_state ?? '',
    relocation_allowed: props.job?.relocation_allowed ?? false,
    incentive_min: plainNumber(props.job?.incentive_min),
    incentive_max: plainNumber(props.job?.incentive_max),
    incentive_type: props.job?.incentive_type ?? '',
    work_days: props.job?.work_days?.length ? [...props.job.work_days] : isEdit ? [] : [...DEFAULT_WORK_DAYS],
    interview_days: props.job?.interview_days?.length ? [...props.job.interview_days] : isEdit ? [] : [...DEFAULT_WORK_DAYS],
    interview_start: props.job?.interview_start ?? (isEdit ? '' : '11:00'),
    interview_end: props.job?.interview_end ?? (isEdit ? '' : '16:00'),
    interview_address: props.job?.interview_address ?? '',
    hiring_urgency: (props.job?.hiring_urgency ?? '') as string,
    other_requirements: props.job?.other_requirements ?? '',
    qualifications: props.job?.qualifications ?? [],
    certifications: props.job?.certifications ?? [],
});

keepMobileDigits(
    () => form.contact_phone,
    (digits) => (form.contact_phone = digits),
);

type JobFormData = ReturnType<typeof form.data>;
type JobFormKey = keyof JobFormData;

// ── Steps ───────────────────────────────────────────────────────────
// The form in four steps (2026-11-22): Work & pay, Karigar profile, Shift &
// interview, then Preview & publish. An edit can open any step; a new job
// opens each in turn.
const STEPS = ['basics', 'requirements', 'details', 'review'] as const;
type Step = (typeof STEPS)[number];

const step = ref<Step>('basics');
const stepIndex = computed(() => STEPS.indexOf(step.value));
const reached = ref(isEdit ? STEPS.length - 1 : 0);
const formTop = ref<HTMLElement | null>(null);

const goTo = (target: Step) => {
    // "From a city" is the default, so start it on the job's own city instead
    // of an empty box that fails the step, as the app does.
    if (target === 'requirements' && form.reach === 'city' && !form.reach_city && form.city) {
        form.reach_city = form.city;
        form.reach_state = form.state;
    }
    step.value = target;
    reached.value = Math.max(reached.value, STEPS.indexOf(target));
    nextTick(() => formTop.value?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
};

const canOpen = (target: Step) => STEPS.indexOf(target) <= reached.value;

// Which step holds each field: a server error opens the step it belongs to.
const STEP_FIELDS: Record<Step, JobFormKey[]> = {
    basics: ['title', 'category', 'vacancies', 'state', 'city', 'area', 'address', 'latitude', 'longitude', 'wage_min', 'wage_max', 'wage_type', 'incentive_min', 'incentive_max', 'incentive_type', 'other_requirements'],
    requirements: ['experience_min', 'experience_max', 'english', 'gender', 'reach', 'reach_km', 'reach_city', 'reach_state', 'relocation_allowed', 'skills', 'qualifications', 'certifications', 'age_min', 'age_max', 'languages', 'assets'],
    details: [
        'shift',
        'shifts',
        'shift_start',
        'shift_end',
        'shift_timings',
        'work_hours',
        'work_hours_period',
        'core_start',
        'core_end',
        'work_days',
        'work_mode',
        'interview_days',
        'interview_start',
        'interview_end',
        'interview_address',
        'perks',
        'requires_worker_fee',
        'worker_fee_amount',
        'worker_fee_purpose',
        'worker_fee_receiver',
        'worker_fee_note',
    ],
    // The description sits on the last step, after every other detail, as in the app.
    review: [
        'description',
        'contact_mode',
        'contact_phone',
        'contact_name',
        'contact_designation',
        'contact_company',
        'contact_email',
        'contact_address',
        'hiring_urgency',
        'ai_shortlist_enabled',
        'ai_call_enabled',
        'status',
        'expires_at',
    ],
};

const stepOfField = (field: string): Step =>
    STEPS.find((s) => STEP_FIELDS[s].some((f) => field === f || field.startsWith(`${String(f)}.`))) ?? 'review';

const stepHasErrors = (s: Step) => Object.keys(form.errors).some((field) => stepOfField(field) === s);

// ── Shifts ──────────────────────────────────────────────────────────
// A day or night shift starts with the usual hours filled in; a rotational
// job lists each shift; a flexible one gives its total hours and, optionally,
// a core window that must fit inside them.
const SHIFT_DEFAULTS: Record<string, { start: string; end: string }> = {
    day: { start: '09:00', end: '18:00' },
    night: { start: '21:00', end: '06:00' },
};
const MAX_SHIFT_TIMINGS = 6;

// Of the shifts picked, the one the hours belong to (as the server picks it).
const SHIFT_PRIORITY = ['rotational', 'day', 'night', 'flexible', 'part_time', 'overtime'];
const toggleShift = (value: string) => {
    const picked = form.shifts.includes(value) ? form.shifts.filter((s) => s !== value) : [...form.shifts, value];
    form.shifts = SHIFT_PRIORITY.filter((s) => picked.includes(s)).sort((a, b) => shiftOptions.value.findIndex((o) => o.value === a) - shiftOptions.value.findIndex((o) => o.value === b));
    form.shift = (SHIFT_PRIORITY.find((s) => picked.includes(s)) ?? '') as typeof form.shift;
};

watch(
    () => form.shift,
    (shift, previous) => {
        const defaults = SHIFT_DEFAULTS[shift as string];
        const wasDefault = previous && SHIFT_DEFAULTS[previous as string];
        const untouched = !form.shift_start || (wasDefault && form.shift_start === wasDefault.start && form.shift_end === wasDefault.end);

        if (defaults && untouched) {
            form.shift_start = defaults.start;
            form.shift_end = defaults.end;
        }
    },
);

const showCoreHours = ref(!!(props.job?.core_start && props.job?.core_end));

// The core window has to fit in a day's working hours, as the server checks:
// 9 AM – 2 PM is 5 hrs, too long for a 4 hrs/day job. Shown as soon as both
// times are in, not only on Next.
const coreHoursCheck = computed((): { field: 'work_hours' | 'core_end'; message: string } | null => {
    if (form.shift !== 'flexible' || !showCoreHours.value || !form.core_start || !form.core_end) return null;

    const hours = Number(form.work_hours);
    if (!(hours > 0)) return { field: 'work_hours', message: t('jobForm.coreNeedsHours') };

    const perDay = form.work_hours_period === 'week' ? hours / WORK_DAYS_PER_WEEK : hours;
    const core = minutesBetween(form.core_start, form.core_end) / 60;
    if (core <= perDay + 1e-9) return null;

    const round = (n: number) => Math.round(n * 10) / 10;
    return { field: 'core_end', message: t('jobForm.coreTooLong', { core: round(core), hours: round(perDay) }) };
});
const coreHoursError = (field: 'work_hours' | 'core_end') => (coreHoursCheck.value?.field === field ? coreHoursCheck.value.message : undefined);
// The check reads all of these, so a change to any one retires its message
// (fixing the hours must clear an error shown under the core end time).
watch(
    () => [form.shift, form.work_hours, form.work_hours_period, form.core_start, form.core_end, showCoreHours.value],
    () => form.clearErrors('work_hours', 'core_end'),
);

const addShiftTiming = () => {
    if (form.shift_timings.length < MAX_SHIFT_TIMINGS) {
        form.shift_timings = [...form.shift_timings, { start: '', end: '' }];
    }
};

const removeShiftTiming = (index: number) => {
    form.shift_timings = form.shift_timings.filter((_, i) => i !== index);
    if (!form.shift_timings.length) {
        form.shift_timings = [{ start: '', end: '' }];
    }
};

// Only the hours that belong to the shift picked go to the server.
const scheduleFields = (data: Record<string, unknown>) => {
    const shift = data.shift;

    if (shift === 'rotational') {
        const timings = form.shift_timings.filter((t) => t.start || t.end);
        Object.assign(data, { shift_start: '', shift_end: '', shift_timings: timings.length ? timings : null });
    } else {
        data.shift_timings = null;
    }

    // Part-time / overtime alone have no fixed hours.
    if (shift === 'part_time' || shift === 'overtime') {
        Object.assign(data, { shift_start: '', shift_end: '' });
    }

    if (shift === 'flexible') {
        Object.assign(data, { shift_start: '', shift_end: '' });
        if (!showCoreHours.value) {
            Object.assign(data, { core_start: '', core_end: '' });
        }
    } else {
        Object.assign(data, { work_hours: '', work_hours_period: '', core_start: '', core_end: '' });
    }

    return data;
};

const errorAt = (field: string) => (form.errors as Record<string, string | undefined>)[field];

// ── Title → category and skills ─────────────────────────────────────
// The job title suggests its category and skills (a picked job profile or a
// title of the employer's own). They fill only what the employer has not
// chosen themselves, and stay editable: a skill tag comes off with its ✕.
interface TitleSuggestion {
    category: string;
    job_profile: string | null;
    skills: string[];
}
const titleSuggestion = ref<TitleSuggestion | null>(null);
const autoCategory = ref<string | null>(null);
const autoSkills = ref<string[] | null>(null);
let titleTimer: ReturnType<typeof setTimeout> | undefined;

const sameList = (a: string[], b: string[]) => a.length === b.length && a.every((x, i) => x === b[i]);

// A job that has been live keeps its title; a new role is a new post.
const titleLocked = isEdit && !!props.job?.published_at;

const applyTitleSuggestion = (s: TitleSuggestion) => {
    if (!form.category || form.category === autoCategory.value) {
        form.category = s.category;
        autoCategory.value = s.category;
    }

    if (form.category === s.category && (!form.skills.length || (autoSkills.value && sameList(form.skills, autoSkills.value)))) {
        const top = s.skills.slice(0, 3);
        form.skills = [...top];
        autoSkills.value = top;
    }
};

watch(
    () => form.title,
    (title) => {
        clearTimeout(titleTimer);
        const typed = title.trim();
        if (titleLocked || typed.length < 3) {
            titleSuggestion.value = null;
            return;
        }

        titleTimer = setTimeout(async () => {
            try {
                const res = await fetch(`/employer/jobs/suggest-category?${new URLSearchParams({ title: typed })}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok || form.title.trim() !== typed) return;

                const data = await res.json();
                titleSuggestion.value = data.suggestion ?? null;
                if (titleSuggestion.value) {
                    applyTitleSuggestion(titleSuggestion.value);
                } else if (form.category && form.category === autoCategory.value) {
                    // An earlier title filled the category; this one fits none, so the
                    // employer picks it (or Other) rather than keep a stale guess.
                    form.category = '';
                    autoCategory.value = null;
                    if (autoSkills.value && sameList(form.skills, autoSkills.value)) {
                        form.skills = [];
                        autoSkills.value = null;
                    }
                }
            } catch {
                // A suggestion is a convenience; posting never waits on it.
            }
        }, 450);
    },
);

// A title picked from the list names its category, so that fills at once
// (unless the employer chose one themselves). A title of their own waits for
// suggest-category above; if that finds nothing, the category box is next.
const categorySelect = ref<HTMLSelectElement | null>(null);

const onTitlePick = (profile: JobProfile | null) => {
    if (profile) {
        if (!form.category || form.category === autoCategory.value) {
            form.category = profile.category;
            autoCategory.value = profile.category;
        }
        return;
    }

    if (!form.category) categorySelect.value?.focus();
};

// The line under the category box.
const categoryHint = computed<'suggested' | 'other' | 'pick' | null>(() => {
    if (form.category === OTHER) return 'other';
    if (autoCategory.value && form.category === autoCategory.value) return 'suggested';
    if (!form.category && form.title.trim().length >= 3) return 'pick';
    return null;
});

watch(
    () => form.category,
    () => form.clearErrors('category'),
);

// The chosen category's skills, ordered for the title when it suggested this
// category; the employer can still type any other.
const skillSuggestions = computed(() =>
    titleSuggestion.value?.category === form.category && titleSuggestion.value.skills.length ? titleSuggestion.value.skills : (props.categorySkills[form.category] ?? []),
);

// ── Karigar profile ─────────────────────────────────────────────────
// Experience: anyone, freshers, or experienced with the years. It is stored
// as the experience range.
const experienceLevel = ref<ExperienceLevel>(experienceLevelOf(form.experience_min, form.experience_max));

watch(experienceLevel, (level) => {
    if (level === 'any') {
        form.experience_min = '';
        form.experience_max = '';
    } else if (level === 'fresher') {
        form.experience_min = 0;
        form.experience_max = 0;
    } else if (form.experience_min === '' || (form.experience_min === 0 && form.experience_max === 0)) {
        form.experience_min = 1;
        form.experience_max = '';
    }
});

// Once a category is picked, a new job takes the requirements most of that
// category's jobs ask (the usual ones until there are enough), for whatever
// the employer has not chosen themselves.
const touched = reactive<Record<ReqField, boolean>>({
    experience_level: isEdit,
    english: isEdit,
    gender: isEdit,
    reach: isEdit,
});

const defaults = computed<RequirementDefaults | null>(
    () => props.requirementDefaults[form.category && form.category !== OTHER ? form.category : ''] ?? props.requirementDefaults[''] ?? null,
);

const applyDefaults = () => {
    const values = defaults.value?.values;
    if (!values || isEdit) return;

    if (!touched.experience_level) experienceLevel.value = values.experience_level as ExperienceLevel;
    if (!touched.english) form.english = values.english === 'none' ? 'basic' : values.english;
    if (!touched.gender) form.gender = values.gender;
    if (!touched.reach) form.reach = values.reach;
};

applyDefaults();
watch(() => form.category, applyDefaults);

const pickRequirement = (field: ReqField, value: string) => {
    touched[field] = true;
    if (field === 'experience_level') experienceLevel.value = value as ExperienceLevel;
    else form[field] = value;
};

// "Popular" on the option the category's jobs pick most; "Usual" where they
// did not say enough and the usual value stands.
const suggested = computed(() => defaults.value?.values ?? null);
const tagFor = (field: ReqField) => (defaults.value?.from_jobs?.includes(field) ? t('jobForm.suggestedTag') : t('jobForm.usualTag'));

// "Tailor jobs", from the job title, where the app says it too ("craft jobs"
// read wrong for a job that is not a craft).
const jobNoun = computed(() => {
    const title = form.title.trim();
    return title ? t('jobForm.jobNounTitle', { title }) : t('jobForm.jobNounNone');
});

const autoFillNote = computed(() =>
    defaults.value?.from_jobs?.length && form.category && form.category !== OTHER
        ? t('jobForm.requirementsAutoFilled', { count: defaults.value.jobs, category: form.category })
        : t('jobForm.requirementsUsual', { jobs: jobNoun.value }),
);

const experienceOptions = computed(() => [
    { value: 'any', label: t('jobForm.expAny') },
    { value: 'fresher', label: t('jobForm.expFresher') },
    { value: 'experienced', label: t('jobForm.expExperienced') },
]);
const englishOptions = computed(() => ENGLISH_LEVELS.map((level) => ({ value: level as string, label: t(englishKey(level)) })));
const genderOptions = computed(() => [
    { value: 'both', label: t('jobForm.genderBoth') },
    { value: 'male', label: t('jobForm.genderMale') },
    { value: 'female', label: t('jobForm.genderFemale') },
]);
const reachOptions = computed(() => [
    { value: 'nearby', label: t('jobForm.reachNearby'), desc: form.area?.trim() ? t('jobForm.reachNearbyDescArea', { area: form.area.trim() }) : t('jobForm.reachNearbyDesc') },
    { value: 'city', label: t('jobForm.reachCity'), desc: t('jobForm.reachCityDesc') },
]);
const relocationOptions = computed(() => [
    { value: true, label: t('jobForm.relocationYes') },
    { value: false, label: t('jobForm.relocationNo') },
]);
const shiftOptions = computed(() => [
    { value: 'day', label: t('jobForm.shiftDay') },
    { value: 'night', label: t('jobForm.shiftNight') },
    { value: 'part_time', label: t('jobForm.shiftPartTime') },
    { value: 'overtime', label: t('jobForm.shiftOvertime') },
    { value: 'rotational', label: t('jobForm.shiftRotational') },
    { value: 'flexible', label: t('jobForm.shiftFlexible') },
]);
const urgencyOptions = computed(() => [
    { value: 'asap', label: t('jobForm.urgencyAsap'), desc: t('jobForm.urgencyAsapDesc') },
    { value: 'soon', label: t('jobForm.urgencySoon'), desc: t('jobForm.urgencySoonDesc') },
    { value: 'can_wait', label: t('jobForm.urgencyCanWait'), desc: t('jobForm.urgencyCanWaitDesc') },
]);
// Who takes a fee or deposit, and the qualifications and certificates to
// suggest (the employer can add their own), as in the app.
const FEE_RECEIVERS = ['employer', 'contractor', 'consultancy', 'other'] as const;
const qualificationOptions = computed(() => props.detailOptions.qualifications ?? ['Not required', '5th pass', '8th pass', '10th pass', '12th pass', 'ITI', 'Diploma', 'Graduate']);
// The certificates that fit the craft, as in the app: a Tailor job was offered
// a wireman licence, and a driving licence is under "Must have" already.
// What comes with the pay, each asked on its own under Pay on step 1
// (29 Dec 2026), and saved with the perks. As in the app.
const PAY_EXTRAS = ['Overtime pay', 'PF', 'ESI', 'Travel allowance', 'Accommodation'];
const isPayExtra = (perk: string) => PAY_EXTRAS.some((extra) => extra.toLowerCase() === perk.toLowerCase());
const hasPerk = (perk: string) => form.perks.some((p) => p.toLowerCase() === perk.toLowerCase());
const togglePayExtra = (extra: string) => {
    form.perks = hasPerk(extra) ? form.perks.filter((p) => p.toLowerCase() !== extra.toLowerCase()) : [...form.perks, extra];
};
// The other perks (step 3); the bonus has its own switch.
const otherPerks = computed({
    get: () => form.perks.filter((p) => !isPayExtra(p)),
    set: (perks: string[]) => {
        const typed = perks.filter((p) => isPayExtra(p) && !hasPerk(p));
        form.perks = [...form.perks.filter(isPayExtra), ...typed, ...perks.filter((p) => !isPayExtra(p))];
    },
});
const perkChoices = computed(() =>
    props.perkOptions.filter((p) => !isPayExtra(p) && (form.perks.includes(p) || !['bonus', 'overtime'].includes(p.toLowerCase()))),
);
const certificationOptions = computed(() =>
    (props.detailOptions.certifications ?? []).filter((c) => {
        if (form.certifications.includes(c)) return true;
        const name = c.toLowerCase();
        if (name.includes('driving')) return false;
        if (name.includes('wireman') || name.includes('electric')) return (form.category ?? '').toLowerCase().includes('electric');
        return true;
    }),
);
const yesNo = computed(() => [
    { value: true, label: t('jobForm.yes') },
    { value: false, label: t('jobForm.no') },
]);

// ── Get karigars from ───────────────────────────────────────────────
// Nearby takes a range on a slider (1–50 km, 10 to start); "From a city"
// needs a city picked, from any state. "Same as the job" picks the job's own.
const rangeMin = computed(() => props.detailOptions.reach_km_min ?? 1);
const rangeMax = computed(() => props.detailOptions.reach_km_max ?? 50);
const rangeQuick = computed(() => props.detailOptions.reach_km_quick ?? [5, 10, 20, 30]);

watch(
    () => form.reach,
    (reach) => {
        if (reach === 'nearby' && !(Number(form.reach_km) >= rangeMin.value)) form.reach_km = props.detailOptions.nearby_km ?? 10;
        form.clearErrors('reach_city', 'reach_km');
    },
);

const pickReachCity = (place: Place) => {
    form.reach_city = place.city;
    form.reach_state = place.state;
    form.clearErrors('reach_city');
};

const reachIsJobCity = computed(() => !!form.city && form.reach_city === form.city && (!form.reach_state || form.reach_state === form.state));
const reachSameAsJob = () => {
    if (form.city) pickReachCity({ city: form.city, state: form.state });
};

// Age, languages and documents sit behind "More requirements", opened by
// tapping each; closing one clears it.
const extras = reactive({
    age: !!(props.job?.age_min || props.job?.age_max),
    languages: !!props.job?.languages?.length,
    assets: !!props.job?.assets?.length,
});

const closeExtra = (extra: keyof typeof extras) => {
    extras[extra] = false;
    if (extra === 'age') {
        form.age_min = '';
        form.age_max = '';
    } else {
        form[extra] = [];
    }
};

// The usual "must have" items by key, shown by name; the employer's own as written.
const assetOptions = computed(() => ASSETS.map((asset) => ({ value: asset as string, label: t(assetKey(asset)) })));

// ── Pay ─────────────────────────────────────────────────────────────
// A bonus or incentive on top of the monthly pay, asked right under it: up
// to how much, and what for.
const hasIncentive = ref(!!(props.job?.incentive_max || props.job?.incentive_min));
const INCENTIVE_TYPES = ['Per-piece rate', 'Performance bonus', 'Festival bonus', 'Commission'];

// The typed amount read back with commas: 1500 vs 15000 is easy to miss in the box.
const amountEcho = (low: unknown, high: unknown) => {
    const parts = [low, high].filter((v) => v !== '' && v !== null && v !== undefined && Number(v) > 0);
    return parts.length ? parts.map(money).join(' – ') : '';
};

// The "Note for karigars" moved into the description (as in the app); a job
// saved with a note still shows its box.
const showNote = !!props.job?.other_requirements?.trim();

// How many karigars: − and + around the number.
const stepOpenings = (by: number) => {
    form.vacancies = Math.min(10000, Math.max(1, (Number(form.vacancies) || 1) + by));
};

// ── AI switches ─────────────────────────────────────────────────────
// Switching AI calls on needs credits, unless the job already had them on.
const credits = computed(() => props.aiOptions.credits);
const needsRecharge = computed(() => !!credits.value?.enabled && !credits.value.can_enable && !(props.job?.ai_call_enabled && props.job?.published_at));

// A switch the admin has off stays visible but disabled, with the reason.
const aiSwitches = computed(() => [
    {
        key: 'ai_shortlist_enabled' as const,
        title: 'jobForm.aiShortlist',
        desc: 'jobForm.aiShortlistDesc',
        available: props.aiOptions.shortlist_available,
        note: props.aiOptions.shortlist_available ? null : 'jobForm.aiOffByAdmin',
    },
    {
        key: 'ai_call_enabled' as const,
        title: 'jobForm.aiCall',
        desc: 'jobForm.aiCallDesc',
        available: props.aiOptions.call_available && form.ai_shortlist_enabled && (!needsRecharge.value || form.ai_call_enabled),
        note: !props.aiOptions.call_available ? 'jobForm.aiOffByAdmin' : !form.ai_shortlist_enabled ? 'jobForm.aiCallNeedsShortlist' : null,
    },
]);

const contactModes = [
    { value: 'apply', label: 'jobForm.applyThroughApp', desc: 'jobForm.applyThroughAppDesc' },
    { value: 'call', label: 'jobForm.directCall', desc: 'jobForm.directCallDesc' },
    { value: 'both', label: 'jobForm.both', desc: 'jobForm.bothDesc' },
] as const;

// The contact person's designation (required on a job that takes calls): a
// tap fills the usual roles.
const DESIGNATIONS = ['Owner', 'Manager', 'Supervisor', 'HR'];

// An apply-only job shows no contact, so it asks for none (as in the app): their old messages go.
watch(
    () => form.contact_mode,
    (mode) => {
        if (mode === 'apply') form.clearErrors('contact_designation', 'contact_phone', 'contact_name', 'contact_company', 'contact_email', 'contact_address');
    },
);

const fillFromBusinessProfile = () => {
    const saved = props.savedCompany;
    if (!saved) return;
    if (saved.name) form.contact_company = saved.name;
    if (saved.address) form.contact_address = saved.address;
};

// ── Contact email, proved with a code ───────────────────────────────
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
const normalEmail = (email: string) => email.trim().toLowerCase();
const looksLikeEmail = (email: string) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim());

const verifiedEmail = ref(props.contactEmailVerified && props.job?.contact_email ? normalEmail(props.job.contact_email) : '');
const emailVerified = computed(() => !!form.contact_email.trim() && normalEmail(form.contact_email) === verifiedEmail.value);
const emailCodeSent = ref(false);
const emailCode = ref('');
const emailBusy = ref(false);
const emailNote = ref('');
const emailProblem = ref('');

watch(
    () => form.contact_email,
    () => {
        emailCodeSent.value = false;
        emailCode.value = '';
        emailNote.value = '';
        emailProblem.value = '';
    },
);

const postJson = async (url: string, body: Record<string, string>) => {
    const res = await fetch(url, {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    return { ok: res.ok, data: data as { verified?: boolean; message?: string } };
};

const sendEmailCode = async () => {
    if (!looksLikeEmail(form.contact_email)) {
        emailProblem.value = t('jobForm.emailInvalid');
        return;
    }
    emailBusy.value = true;
    emailProblem.value = '';
    try {
        const { ok, data } = await postJson('/employer/contact-email/send-code', { email: form.contact_email.trim() });
        if (!ok) {
            emailProblem.value = data.message ?? t('jobForm.emailSendFailed');
        } else if (data.verified) {
            verifiedEmail.value = normalEmail(form.contact_email);
            form.clearErrors('contact_email');
        } else {
            emailCodeSent.value = true;
            emailNote.value = data.message ?? '';
        }
    } catch {
        emailProblem.value = t('jobForm.emailSendFailed');
    } finally {
        emailBusy.value = false;
    }
};

const verifyEmailCode = async () => {
    if (!/^\d{6}$/.test(emailCode.value.trim())) {
        emailProblem.value = t('jobForm.emailCodeRequired');
        return;
    }
    emailBusy.value = true;
    emailProblem.value = '';
    try {
        const { ok, data } = await postJson('/employer/contact-email/verify', { email: form.contact_email.trim(), code: emailCode.value.trim() });
        if (ok && data.verified) {
            verifiedEmail.value = normalEmail(form.contact_email);
            emailCodeSent.value = false;
            emailCode.value = '';
            form.clearErrors('contact_email');
        } else {
            emailProblem.value = data.message ?? t('jobForm.emailCodeWrong');
        }
    } catch {
        emailProblem.value = t('jobForm.emailCodeWrong');
    } finally {
        emailBusy.value = false;
    }
};

// Where the work is done. The interview follows it: in person for work at
// the workplace, on phone or video for work from home, the karigar's choice
// for both. The job post no longer asks it (2026-11-22).
const workModes = [
    { value: 'on_site', label: 'jobs.workOnSite', desc: 'jobForm.workOnSiteDesc', icon: Building2 },
    { value: 'remote', label: 'jobs.workRemote', desc: 'jobForm.workRemoteDesc', icon: House },
    { value: 'both', label: 'jobs.workBoth', desc: 'jobForm.workBothDesc', icon: Shuffle },
] as const;

// The interview is at the job address unless the employer gives another.
const interviewAtJobAddress = ref(!props.job?.interview_address);

const cities = computed(() => citiesFor(form.state));
watch(
    () => form.state,
    () => {
        if (form.city && !cities.value.includes(form.city)) form.city = '';
    },
);

// ── Area / locality ─────────────────────────────────────────────────
// The city's areas (post offices) for "State → City → Area", as in the app.
// Picking one moves the pin there, unless the employer placed it by hand.
interface Area {
    name: string;
    pincode?: string | null;
    latitude?: number | null;
    longitude?: number | null;
}
const areas = ref<Area[]>([]);
const areasLoading = ref(false);
let areasFor = '';

const loadAreas = async () => {
    const key = `${form.state}|${form.city}`;
    if (!form.state || !form.city) {
        areas.value = [];
        areasFor = '';
        return;
    }
    if (key === areasFor) return;
    areasLoading.value = true;
    try {
        const res = await fetch(`/api/v1/reference/areas?${new URLSearchParams({ state: form.state, city: form.city })}`, { headers: { Accept: 'application/json' } });
        const data = res.ok ? await res.json() : { areas: [] };
        if (`${form.state}|${form.city}` !== key) return;
        areas.value = (data.areas ?? []) as Area[];
        areasFor = key;
    } catch {
        areas.value = [];
    } finally {
        areasLoading.value = false;
    }
};

watch(
    () => [form.state, form.city],
    (now, before) => {
        // Another city picked: its areas are other ones. A city filled in from
        // nothing (a restored draft) keeps the area that came with it.
        if (before?.[1] && (now[0] !== before[0] || now[1] !== before[1])) form.area = '';
        loadAreas();
    },
);
onMounted(loadAreas);

// An older job's area that is not in the list still shows.
const areaChoices = computed(() => {
    const names = areas.value.map((a) => a.name);
    return form.area && !names.includes(form.area) ? [form.area, ...names] : names;
});

// ── Map picker ──────────────────────────────────────────────────────
// The pin follows the city and the address as they are filled in: on the
// city's centre at once, then on the address when it is found. The employer
// can always drag it, and a pin they placed stays when the address changes.
const {
    lat: mapLat,
    lng: mapLng,
    source: pinSource,
    locating,
    moveByHand,
    placeAtArea,
    placeAtNamedArea,
    reset: resetPin,
} = useMapPin({
    lat: form.latitude ? Number(form.latitude) : null,
    lng: form.longitude ? Number(form.longitude) : null,
    place: () => ({ city: form.city, state: form.state }),
    address: () => form.address,
    onChange: (lat, lng) => {
        form.latitude = String(lat);
        form.longitude = String(lng);
    },
});

watch(
    () => form.area,
    (name) => {
        const area = areas.value.find((a) => a.name === name);
        const postOffice = area?.latitude != null && area?.longitude != null ? { latitude: Number(area.latitude), longitude: Number(area.longitude) } : null;
        if (name) placeAtNamedArea(name, postOffice);
    },
);

const mapNote = computed(() => {
    if (locating.value) return t('jobForm.locating');
    if (pinSource.value === 'area') return t('jobForm.pinArea', { area: form.area });
    if (pinSource.value === 'city') return t('jobForm.pinCity', { city: form.city });
    if (pinSource.value === 'address') return t('jobForm.pinAddress');
    if (pinSource.value === 'manual' || pinSource.value === 'saved') return t('jobForm.pinSet');
    return t('jobForm.mapHint');
});

// ── AI description drafts ───────────────────────────────────────────
// The employer types a title, then lands in the description box — that is the
// moment to offer drafts, so the fetch fires on focus rather than on a click
// they have to discover. One fetch per title; the server caches the rest.
const suggestions = ref<string[]>([]);
const suggesting = ref(false);
const suggestError = ref(false);
const suggestedFor = ref('');
// Drafts in English or Hindi (Devanagari).
const aiLanguage = ref<'en' | 'hi'>('en');

const canSuggest = computed(() => form.title.trim().length >= 3);

// Everything filled in so far, for the AI draft (as the app sends it): it
// wrote "timings can be discussed" about a job that gave its timings.
const aiDetails = () =>
    [
        form.area && `Area: ${form.area}`,
        `Openings: ${form.vacancies || 1}`,
        payRange.value && `Monthly pay: ${payRange.value}`,
        bonusText.value && `Bonus: ${bonusText.value}`,
        `Experience: ${experienceText.value}`,
        `Who can apply: ${genderOptions.value.find((g) => g.value === form.gender)?.label ?? t('jobForm.genderBoth')}`,
        shiftText.value && `Shift: ${shiftText.value}`,
        workDaysText.value && `Working days: ${workDaysText.value}`,
        `Work place: ${t(workModes.find((m) => m.value === form.work_mode)?.label ?? 'jobs.workOnSite')}`,
        form.perks.length && `Perks: ${form.perks.join(', ')}`,
        form.qualifications.length && `Qualification: ${form.qualifications.join(', ')}`,
        form.requires_worker_fee
            ? `Fee or deposit from the karigar: ${money(form.worker_fee_amount)}${form.worker_fee_purpose ? ` (${form.worker_fee_purpose === 'other' ? form.worker_fee_note.trim() : t(feePurposeKey(form.worker_fee_purpose))})` : ''}`
            : 'Fee: none, free to join',
        form.other_requirements.trim() && `Note: ${plainText(form.other_requirements).trim()}`,
    ]
        .filter((line): line is string => typeof line === 'string' && line !== '')
        .map((line) => line.slice(0, 200));

const fetchSuggestions = async () => {
    const title = form.title.trim();
    const details = aiDetails();
    const key = `${aiLanguage.value}:${title}:${details.join('|')}`;
    if (!canSuggest.value || suggesting.value || suggestedFor.value === key) return;

    suggesting.value = true;
    suggestError.value = false;
    try {
        const params = new URLSearchParams({ title, language: aiLanguage.value });
        if (form.category && form.category !== OTHER) params.set('category', form.category);
        if (form.city) params.set('city', form.city);
        if (form.state) params.set('state', form.state);
        form.skills.forEach((s) => params.append('skills[]', s));
        details.forEach((d) => params.append('details[]', d));

        const res = await fetch(`/employer/jobs/suggest-description?${params}`, {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) throw new Error(String(res.status));

        const data = await res.json();
        suggestions.value = data.suggestions ?? [];
        suggestedFor.value = key;
    } catch {
        // Drafting is a convenience — a failure must never block posting.
        suggestError.value = true;
    } finally {
        suggesting.value = false;
    }
};

// Only volunteer drafts into an empty box; never over an employer's own words.
const onDescriptionFocus = () => {
    if (!form.description.trim()) fetchSuggestions();
};

const setAiLanguage = (language: 'en' | 'hi') => {
    aiLanguage.value = language;
    fetchSuggestions();
};

const useSuggestion = (text: string) => {
    form.description = text;
    suggestions.value = [];
};

const money = (n: unknown) => `₹${Number(n).toLocaleString('en-IN')}`;

// ── Unfinished job, kept in the browser ─────────────────────────────
// As WorkIndia's "Restore your … job": a new job being typed is kept in this
// browser, and offered back next time until it is posted or set aside.
const userId = (page.props.auth as { user?: { id: number } | null } | undefined)?.user?.id ?? 'me';
const DRAFT_KEY = `karigar.jobDraft.${userId}`;
const DRAFT_DAYS = 7;

interface SavedDraft {
    at: number;
    step: Step;
    data: Partial<JobFormData>;
    hasIncentive?: boolean;
}

const savedDraft = ref<SavedDraft | null>(null);
// Off while an earlier draft is on offer, so typing does not overwrite it.
let autosave = false;
let saveTimer: ReturnType<typeof setTimeout> | undefined;

onMounted(() => {
    if (isEdit) return;
    try {
        const raw = localStorage.getItem(DRAFT_KEY);
        const parsed = raw ? (JSON.parse(raw) as SavedDraft) : null;
        if (parsed?.data?.title && Date.now() - parsed.at < DRAFT_DAYS * 864e5) {
            savedDraft.value = parsed;
        } else if (raw) {
            localStorage.removeItem(DRAFT_KEY);
        }
    } catch {
        // Storage blocked: nothing to offer, nothing kept.
    }
    autosave = savedDraft.value === null;
});

watch(
    () => form.data(),
    (data) => {
        if (isEdit || !autosave) return;
        clearTimeout(saveTimer);
        saveTimer = setTimeout(() => {
            try {
                if (String(data.title).trim().length >= 2) {
                    localStorage.setItem(DRAFT_KEY, JSON.stringify({ at: Date.now(), step: step.value, data, hasIncentive: hasIncentive.value }));
                }
            } catch {
                // Storage full or blocked: the form still works.
            }
        }, 800);
    },
    { deep: true },
);

const forgetDraft = () => {
    try {
        localStorage.removeItem(DRAFT_KEY);
    } catch {
        // Nothing kept to forget.
    }
};

const restoreDraft = () => {
    const draft = savedDraft.value;
    if (!draft) return;

    // Keep the restored answers: the category's suggestions must not replace them.
    (Object.keys(touched) as ReqField[]).forEach((field) => (touched[field] = true));

    const fields = form.data();
    for (const [key, value] of Object.entries(draft.data)) {
        if (key in fields && key !== 'status') (form as unknown as Record<string, unknown>)[key] = value;
    }

    experienceLevel.value = experienceLevelOf(form.experience_min, form.experience_max);
    hasIncentive.value = draft.hasIncentive ?? !!(form.incentive_max || form.incentive_min);
    interviewAtJobAddress.value = !form.interview_address;
    extras.age = form.age_min !== '' || form.age_max !== '';
    extras.languages = form.languages.length > 0;
    extras.assets = form.assets.length > 0;
    resetPin(form.latitude ? Number(form.latitude) : null, form.longitude ? Number(form.longitude) : null);

    savedDraft.value = null;
    autosave = true;
    reached.value = STEPS.indexOf(draft.step);
    goTo(draft.step);
};

const dismissDraft = () => {
    forgetDraft();
    savedDraft.value = null;
    autosave = true;
};

const draftSummary = computed(() => {
    const d = savedDraft.value?.data;
    if (!d) return '';
    const pay = d.wage_min || d.wage_max ? [d.wage_min, d.wage_max].filter(Boolean).map(money).join(' – ') : null;
    return [pay, d.city, d.vacancies ? t('jobForm.openingsCount', { n: d.vacancies }, Number(d.vacancies)) : null].filter(Boolean).join(' · ');
});

// ── Step checks ─────────────────────────────────────────────────────
// What a step needs before the next one opens, and before posting.
const stepError = ref(false);

const checkStep = (s: Step): boolean => {
    const errors: Partial<Record<JobFormKey, string>> = {};
    const filled = (v: unknown) => v !== '' && v !== null && v !== undefined;

    if (s === 'basics') {
        if (!form.title.trim()) errors.title = t('jobForm.titleRequired');
        if (!form.category) errors.category = t('jobForm.categoryRequired');
        if (!form.state) errors.state = t('jobForm.stateRequired');
        if (!form.city) errors.city = t('jobForm.cityRequired');
        else if (!form.area.trim()) errors.area = t('jobForm.areaRequired');
        if (!(Number(form.vacancies) >= 1)) errors.vacancies = t('jobForm.vacanciesRequired');
        if (filled(form.wage_min) && filled(form.wage_max) && Number(form.wage_max) < Number(form.wage_min)) errors.wage_max = t('jobForm.wageMaxBelowMin');
        if (hasIncentive.value) {
            if (!(Number(form.incentive_min) > 0)) errors.incentive_min = t('jobForm.incentiveMinRequired');
            else if (!(Number(form.incentive_max) > 0)) errors.incentive_max = t('jobForm.incentiveMaxRequired');
            else if (Number(form.incentive_max) < Number(form.incentive_min)) errors.incentive_max = t('jobForm.incentiveMaxBelowMin');
        }
    }

    if (s === 'requirements') {
        if (experienceLevel.value === 'experienced' && !filled(form.experience_min)) errors.experience_min = t('jobForm.experienceMinRequired');
        else if (experienceLevel.value === 'experienced' && filled(form.experience_max) && Number(form.experience_max) < Number(form.experience_min)) errors.experience_max = t('jobForm.experienceMaxBelowMin');
        if (form.reach === 'nearby' && !(Number(form.reach_km) >= rangeMin.value && Number(form.reach_km) <= rangeMax.value)) errors.reach_km = t('jobForm.reachRangeRequired');
        if (form.reach === 'city' && !form.reach_city) errors.reach_city = t('jobForm.reachCityRequired');
        if (filled(form.age_min) && Number(form.age_min) < props.detailOptions.age_min) errors.age_min = t('jobForm.ageHint', { min: props.detailOptions.age_min });
        if (filled(form.age_min) && filled(form.age_max) && Number(form.age_max) < Number(form.age_min)) errors.age_max = t('jobForm.ageMaxBelowMin');
    }

    if (s === 'details') {
        if (!!form.interview_start !== !!form.interview_end) errors.interview_end = t('jobForm.interviewHoursBoth');
        else if (form.interview_start && form.interview_end && form.interview_end <= form.interview_start) errors.interview_end = t('jobForm.interviewEndAfterStart');
        if (form.requires_worker_fee && !(Number(form.worker_fee_amount) > 0)) errors.worker_fee_amount = t('jobForm.feeAmountRequired');
        if (form.requires_worker_fee && form.worker_fee_purpose === 'other' && !form.worker_fee_note.trim()) errors.worker_fee_note = t('jobForm.feeNoteRequired');
        if (form.requires_worker_fee && !form.worker_fee_receiver) errors.worker_fee_receiver = t('jobForm.feeReceiverRequired');
        if (coreHoursCheck.value) errors[coreHoursCheck.value.field] = coreHoursCheck.value.message;
    }

    if (s === 'review' && !form.description.trim()) errors.description = t('jobForm.descriptionRequired');

    // A job that takes calls needs the whole contact, the email proved with a code (as in the app).
    if (s === 'review' && form.contact_mode !== 'apply') {
        if (!form.contact_name.trim()) errors.contact_name = t('jobForm.contactNameRequired');
        if (!form.contact_designation.trim()) errors.contact_designation = t('jobForm.designationRequired');
        if (form.contact_phone.replace(/\D/g, '').length < 10) errors.contact_phone = t('jobForm.phoneRequired');
        if (!form.contact_company.trim()) errors.contact_company = t('jobForm.companyRequired');
        if (!looksLikeEmail(form.contact_email)) errors.contact_email = t('jobForm.emailInvalid');
        else if (!emailVerified.value) errors.contact_email = t('jobForm.emailNotVerified');
        if (!form.contact_address.trim()) errors.contact_address = t('jobForm.companyAddressRequired');
    }

    // When the karigar should join: asked, not assumed (as in the app).
    if (s === 'review' && !form.hiring_urgency) errors.hiring_urgency = t('jobForm.urgencyRequired');

    form.clearErrors(...STEP_FIELDS[s]);
    form.setError(errors);
    stepError.value = Object.keys(errors).length > 0;

    return !stepError.value;
};

const next = () => {
    if (checkStep(step.value)) {
        goTo(STEPS[stepIndex.value + 1]);
    } else {
        // Back up to the note and the first field that needs filling.
        nextTick(() => formTop.value?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    }
};

const back = () => goTo(STEPS[Math.max(0, stepIndex.value - 1)]);

const openStep = (target: Step) => {
    if (canOpen(target)) goTo(target);
};

watch(step, () => (stepError.value = false));

// A field filled in after an error loses its message, and the note at the top
// goes once the step has none left.
watch(
    () => JSON.parse(JSON.stringify(form.data())) as Record<string, unknown>,
    (now, before) => {
        for (const key of Object.keys(form.errors)) {
            if (key in now && JSON.stringify(now[key]) !== JSON.stringify(before?.[key])) form.clearErrors(key as JobFormKey);
        }
        if (stepError.value && !stepHasErrors(step.value)) stepError.value = false;
    },
);

// ── Review ──────────────────────────────────────────────────────────

const payRange = computed(() => {
    const parts = [form.wage_min, form.wage_max].filter((v) => v !== '' && v !== null);
    return parts.length ? parts.map(money).join(' – ') : '';
});

const salaryText = computed(() => (payRange.value ? `${payRange.value} ${t('jobForm.perMonth')}` : t('jobForm.notDisclosed')));

// "Bonus up to ₹2,000 a month · Per-piece rate", under the pay.
const bonusText = computed(() => {
    if (!hasIncentive.value || !(Number(form.incentive_max) > 0 || Number(form.incentive_min) > 0)) return '';
    const amount = amountEcho(form.incentive_min, form.incentive_max);
    return [t('jobForm.bonusRange', { amount }), form.incentive_type.trim()].filter(Boolean).join(' · ');
});

const reachText = computed(() => {
    if (form.reach === 'nearby') return t('jobForm.reachWithinJob', { km: form.reach_km });
    if (form.reach === 'city' && form.reach_city) return t('jobForm.reachAnywhereIn', { city: form.reach_city });
    return '';
});

const experienceText = computed(() => {
    if (experienceLevel.value === 'any') return t('jobForm.expAny');
    if (experienceLevel.value === 'fresher') return t('jobForm.expFresher');
    const range = ageRange(form.experience_min, form.experience_max);
    return range ? t('jobForm.yearsRange', { range }) : t('jobForm.expExperienced');
});

const shiftHoursText = computed(() => {
    if (form.shift === 'rotational') {
        return form.shift_timings
            .filter((s) => s.start && s.end)
            .map((s, i) => `${t('jobForm.shiftNumber', { n: i + 1 })}: ${hoursLabel(s.start, s.end)}`)
            .join(' · ');
    }
    if (form.shift === 'flexible') {
        return [form.work_hours ? `${form.work_hours} ${form.work_hours_period === 'week' ? t('jobForm.perWeek') : t('jobForm.perDay')}` : null, showCoreHours.value ? hoursLabel(form.core_start, form.core_end) : null]
            .filter(Boolean)
            .join(' · ');
    }
    return form.shift === 'day' || form.shift === 'night' ? (hoursLabel(form.shift_start, form.shift_end) ?? '') : '';
});
// "Day · Overtime ready — 9:00 AM – 6:00 PM".
const shiftText = computed(() =>
    [
        shiftOptions.value
            .filter((o) => form.shifts.includes(o.value))
            .map((o) => o.label)
            .join(' · '),
        shiftHoursText.value,
    ]
        .filter(Boolean)
        .join(' — '),
);

const workDaysText = computed(() => daysLabel(form.work_days, t) ?? '');

const interviewText = computed(() => [daysLabel(form.interview_days, t), hoursLabel(form.interview_start, form.interview_end)].filter(Boolean).join(' · '));

interface ReviewRow {
    label: string;
    value: string;
}

const rows = (list: (ReviewRow | null | false)[]) => list.filter((r): r is ReviewRow => !!r && !!r.value);

// The preview, as karigars will read the job: a card with the title on top,
// then each step's answers with Edit.
const review = computed<Record<Exclude<Step, 'review'>, ReviewRow[]>>(() => ({
    basics: rows([
        { label: t('jobForm.rowCraft'), value: form.category === OTHER ? t('jobForm.categoryOther') : form.category },
        { label: t('jobForm.rowOpenings'), value: String(form.vacancies) },
        { label: t('jobForm.areaLabel'), value: form.area },
        { label: t('jobForm.address'), value: [form.address, form.city, form.state].filter(Boolean).join(', ') },
        { label: t('jobForm.payTitle'), value: salaryText.value },
        { label: t('jobForm.incentiveShort'), value: bonusText.value },
        { label: t('jobForm.otherRequirementsShort'), value: plainText(form.other_requirements) },
    ]),
    requirements: rows([
        { label: t('jobForm.experience'), value: experienceText.value },
        form.gender !== '' && { label: t('jobForm.gender'), value: genderOptions.value.find((g) => g.value === form.gender)?.label ?? '' },
        form.english !== '' && { label: t('jobForm.englishLabel'), value: t(englishKey(form.english)) },
        { label: t('jobForm.rowKarigarsFrom'), value: reachText.value },
        { label: t('jobForm.relocationShort'), value: form.relocation_allowed ? t('jobForm.relocationYesShort') : t('jobForm.relocationNo') },
        { label: t('jobForm.skills'), value: form.skills.join(', ') },
        { label: t('jobForm.qualification'), value: form.qualifications.join(', ') },
        { label: t('jobForm.certification'), value: form.certifications.join(', ') },
        { label: t('jobForm.age'), value: ageRange(form.age_min, form.age_max) ? t('jobForm.yearsRange', { range: ageRange(form.age_min, form.age_max) }) : '' },
        { label: t('jobForm.languages'), value: form.languages.join(', ') },
        { label: t('jobForm.assets'), value: form.assets.map((a) => assetLabel(a, t)).join(', ') },
    ]),
    details: rows([
        { label: t('jobForm.shift'), value: shiftText.value },
        { label: t('jobForm.workDays'), value: daysLabel(form.work_days, t) ?? '' },
        { label: t('jobForm.rowWorkPlace'), value: t(workModes.find((m) => m.value === form.work_mode)?.label ?? 'jobs.workOnSite') },
        { label: t('jobForm.interviewTitle'), value: interviewText.value },
        form.work_mode !== 'remote' && { label: t('jobForm.rowInterviewAt'), value: interviewAtJobAddress.value ? t('jobForm.theWorkAddress') : form.interview_address },
        { label: t('jobs.perks'), value: form.perks.join(', ') },
        {
            label: t('jobForm.feeShort'),
            value: form.requires_worker_fee ? [money(form.worker_fee_amount), form.worker_fee_purpose ? t(feePurposeKey(form.worker_fee_purpose)) : null].filter(Boolean).join(' · ') : t('jobForm.noFeeOption'),
        },
        form.requires_worker_fee && form.worker_fee_purpose === 'other' && { label: t('jobForm.feeReasonShort'), value: form.worker_fee_note },
        form.requires_worker_fee && { label: t('jobForm.feeReceiverShort'), value: form.worker_fee_receiver ? t(`jobForm.feeReceivers.${form.worker_fee_receiver}`) : '' },
    ]),
}));

const matchParams = computed(() => ({
    category: form.category === OTHER ? '' : form.category,
    skills: form.skills,
    latitude: form.latitude,
    longitude: form.longitude,
    city: form.city,
    reach: form.reach,
    reach_km: form.reach === 'nearby' ? form.reach_km : '',
    reach_city: form.reach === 'city' ? form.reach_city : '',
    reach_state: form.reach === 'city' ? form.reach_state : '',
    gender: form.gender,
    experience_level: experienceLevel.value,
    experience_min: form.experience_min,
}));

// ── Save ────────────────────────────────────────────────────────────
const selectClass =
    'flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-500/20';
const textareaClass =
    'flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-500/20';

// A job that has never been live is still a draft in the making: it gets
// "Save as draft" next to "Post job", and no status picker. Once published, the
// picker is back for closing and reopening.
const neverPublished = !isEdit || !props.job?.published_at;

const submitAs = (status: 'draft' | 'active') => {
    form.status = status;
    submit();
};

// Opens the step that stops the save and says what is missing: an address
// changed on step 1 looked unsaved when step 4 lacked an answer (29 Dec 2026).
const refuse = (at: Step, errors: Record<string, string> = form.errors as Record<string, string>) => {
    goTo(at);
    nextTick(() => {
        stepError.value = true;
        showFormErrors(errors);
    });
};

const submit = () => {
    if (form.status === 'draft') {
        if (!form.title.trim()) {
            form.setError('title', t('jobForm.titleRequired'));
            refuse('basics');
            return;
        }
    } else if (neverPublished) {
        // Going live: every step must be complete.
        for (const s of ['basics', 'requirements', 'details', 'review'] as const) {
            if (!checkStep(s)) {
                refuse(s);
                return;
            }
        }
    } else {
        // A live job needs a category or a conscious "Other", a city to get
        // karigars from when it asks for one, and the contact person's
        // designation; an older job may lack the last two.
        if (!form.category) {
            form.setError('category', t('jobForm.categoryRequired'));
            refuse('basics');
            return;
        }
        if (form.reach === 'city' && !form.reach_city) {
            form.setError('reach_city', t('jobForm.reachCityRequired'));
            refuse('requirements');
            return;
        }
        if (!checkStep('review')) {
            refuse('review');
            return;
        }
    }

    form.transform((data) =>
        scheduleFields({
            ...data,
            category: data.category === OTHER ? '' : data.category,
            // A draft without a phone yet is kept as "apply in the app", as the
            // app does, instead of failing on the missing number.
            contact_mode: data.status === 'draft' && !/^[6-9]\d{9}$/.test(String(data.contact_phone ?? '').replace(/\D/g, '').replace(/^91(?=\d{10}$)/, '')) ? 'apply' : data.contact_mode,
            incentive_min: hasIncentive.value ? data.incentive_min : '',
            incentive_max: hasIncentive.value ? data.incentive_max : '',
            incentive_type: hasIncentive.value ? data.incentive_type : '',
            // The interview is held where the work is (the server sets interview_mode from work_mode).
            interview_address: interviewAtJobAddress.value || data.work_mode === 'remote' ? '' : data.interview_address,
            worker_fee_purpose: data.requires_worker_fee ? data.worker_fee_purpose : '',
            worker_fee_receiver: data.requires_worker_fee ? data.worker_fee_receiver : '',
            worker_fee_note: data.requires_worker_fee && data.worker_fee_purpose === 'other' ? data.worker_fee_note : '',
            // Only the reach picked keeps its field.
            reach_km: data.reach === 'nearby' ? data.reach_km : '',
            reach_city: data.reach === 'city' ? data.reach_city : '',
            reach_state: data.reach === 'city' ? data.reach_state : '',
        }),
    );

    const options = {
        preserveScroll: true,
        // Refused for now (not verified, no plan): the server keeps the job as a
        // draft and opens it, so the form must start afresh as that draft's edit.
        preserveState: 'errors' as const,
        onError: (errors: Record<string, string>) => {
            const first = Object.keys(errors)[0];
            if (first) refuse(stepOfField(first), errors);
        },
        onSuccess: () => forgetDraft(),
    };

    if (isEdit) {
        form.patch(`/employer/jobs/${props.job!.id}`, options);
    } else {
        form.post('/employer/jobs', options);
    }
};

// Enter in a field: a live job's edit saves; a new job only moves on, and
// never posts by accident from the review step.
const onEnter = () => {
    if (!neverPublished) submit();
    else if (step.value !== 'review') next();
};

const stepIcons = { basics: BriefcaseBusiness, requirements: UserRoundCheck, details: CalendarClock, review: ClipboardCheck } as const;
</script>

<template>
    <Head :title="isEdit ? 'Edit Job' : 'Post a Job'" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader :icon="BriefcaseBusiness" :title="isEdit ? $t('jobForm.editTitle') : $t('jobForm.postTitle')" :description="$t('jobForm.subtitle')">
            <template #action>
                <Link href="/employer/jobs" class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-sm font-medium text-muted-foreground transition hover:bg-muted">
                    <ArrowLeft class="size-4" /> {{ $t('common.back') }}
                </Link>
            </template>
        </PageHeader>

        <Link
            v-if="verificationBlock"
            href="/kyc"
            class="flex flex-col gap-3 rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3.5 text-sm text-amber-900 transition hover:bg-amber-500/15 sm:flex-row sm:items-center dark:text-amber-200"
        >
            <span class="flex flex-1 items-start gap-3">
                <ShieldAlert class="mt-0.5 size-5 shrink-0" />
                <span class="space-y-1">
                    <span class="block font-semibold">{{ $t(`jobForm.verify${verifyStage}Title`) }}</span>
                    <span class="block leading-relaxed">{{ $t(`jobForm.verify${verifyStage}Text`) }}</span>
                </span>
            </span>
            <span class="shrink-0 rounded-xl bg-primary px-4 py-2 text-center font-semibold text-primary-foreground">
                {{ $t(`jobForm.verify${verifyStage}Button`) }}
            </span>
        </Link>

        <div
            v-if="!isEdit && freePostAvailable"
            class="flex items-center gap-3 rounded-2xl border border-emerald-500/25 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-700 dark:text-emerald-300"
        >
            <Gift class="size-5 shrink-0" />
            <span>{{ $t('jobForm.freePost') }}</span>
        </div>

        <!-- An unfinished job from last time, kept in this browser -->
        <div v-if="savedDraft" class="flex flex-wrap items-center gap-3 rounded-2xl border border-orange-500/25 bg-orange-500/5 px-4 py-3">
            <RotateCcw class="size-5 shrink-0 text-orange-600" />
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold">{{ $t('jobForm.restoreTitle', { title: savedDraft.data.title }) }}</p>
                <p v-if="draftSummary" class="text-xs text-muted-foreground">{{ draftSummary }}</p>
            </div>
            <button type="button" class="rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-white transition hover:opacity-90" @click="restoreDraft">
                {{ $t('jobForm.restoreBtn') }}
            </button>
            <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2 py-1.5 text-xs font-medium text-muted-foreground transition hover:text-foreground" @click="dismissDraft">
                <X class="size-3.5" /> {{ $t('jobForm.restoreDismiss') }}
            </button>
        </div>

        <form class="mx-auto flex w-full max-w-5xl flex-col gap-5" @submit.prevent="onEnter">
            <!-- The steps: each opens once reached (an edit, any) -->
            <div ref="formTop" class="scroll-mt-20">
                <ol class="grid grid-cols-4 gap-2" :aria-label="$t('jobForm.stepsLabel')">
                    <li v-for="(s, i) in STEPS" :key="s">
                        <button
                            type="button"
                            :disabled="!canOpen(s)"
                            :aria-current="step === s ? 'step' : undefined"
                            class="flex w-full flex-col items-start gap-1.5 rounded-xl border px-3 py-2.5 text-left transition disabled:cursor-not-allowed disabled:opacity-50"
                            :class="step === s ? 'border-orange-500 bg-orange-500/5 ring-2 ring-orange-500/20' : 'hover:border-orange-300'"
                            @click="openStep(s)"
                        >
                            <span class="flex items-center gap-2">
                                <span
                                    class="flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-bold"
                                    :class="
                                        stepHasErrors(s)
                                            ? 'bg-rose-500 text-white'
                                            : i < stepIndex || (isEdit && step !== s)
                                              ? 'bg-emerald-500 text-white'
                                              : step === s
                                                ? 'bg-orange-500 text-white'
                                                : 'bg-muted text-muted-foreground'
                                    "
                                >
                                    <Check v-if="!stepHasErrors(s) && i < stepIndex" class="size-3.5" />
                                    <template v-else>{{ i + 1 }}</template>
                                </span>
                                <component :is="stepIcons[s]" class="hidden size-4 text-orange-500 sm:block" />
                            </span>
                            <span class="text-xs font-semibold leading-tight sm:text-sm">{{ $t(`jobForm.steps.${s}`) }}</span>
                        </button>
                    </li>
                </ol>
            </div>

            <p v-if="support.phone" class="-mt-2 flex items-center justify-end gap-1.5 text-xs text-muted-foreground">
                <LifeBuoy class="size-3.5 text-orange-500" />
                {{ $t('jobForm.needHelp') }}
                <a :href="`tel:${support.phone.replace(/\s+/g, '')}`" class="font-semibold text-foreground underline-offset-2 hover:underline">{{ support.phone }}</a>
                <span v-if="support.hours">· {{ support.hours }}</span>
            </p>

            <p v-if="stepError" class="flex items-center gap-2 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-2.5 text-sm text-rose-700 dark:text-rose-300">
                <TriangleAlert class="size-4 shrink-0" /> {{ $t('jobForm.stepIncomplete') }}
            </p>

            <!-- ── Step 1: Work & pay ───────────────────────────── -->
            <template v-if="step === 'basics'">
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <div class="space-y-5">
                        <!-- The title on top, the craft it belongs to beside it: picking a title fills its craft -->
                        <div class="grid items-start gap-4 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="title">{{ $t('jobForm.titleLabel') }} <span class="text-rose-600">*</span></Label>
                                <JobTitleCombobox
                                    id="title"
                                    v-model="form.title"
                                    required
                                    :disabled="titleLocked"
                                    :profiles="jobProfiles"
                                    :placeholder="$t('jobForm.titlePlaceholder')"
                                    @pick="onTitlePick"
                                />
                                <p v-if="titleLocked" class="flex items-start gap-1.5 text-xs text-muted-foreground"><Lock class="mt-0.5 size-3 shrink-0" /> {{ $t('jobForm.titleLocked') }}</p>
                                <p v-else class="text-xs text-muted-foreground">{{ $t('jobForm.titleProfileHint') }}</p>
                                <InputError :message="form.errors.title" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="category">{{ $t('jobForm.categoryLabel') }} <span class="text-rose-600">*</span></Label>
                                <select id="category" ref="categorySelect" v-model="form.category" :class="selectClass">
                                    <option value="">{{ $t('jobForm.selectCategory') }}</option>
                                    <!-- An older job's category that is no longer offered still shows -->
                                    <option v-if="form.category && form.category !== OTHER && !categories.includes(form.category)" :value="form.category">{{ form.category }}</option>
                                    <option v-for="c in categories" :key="c" :value="c">{{ c }}</option>
                                    <option :value="OTHER">{{ $t('jobForm.categoryOther') }}</option>
                                </select>
                                <p v-if="categoryHint === 'suggested'" class="flex items-center gap-1 text-xs text-orange-600 dark:text-orange-300">
                                    <Sparkles class="size-3 shrink-0" /> {{ $t('jobForm.categorySuggested') }}
                                </p>
                                <p v-else-if="categoryHint === 'pick'" class="text-xs text-orange-600 dark:text-orange-300">{{ $t('jobForm.categoryPickHint') }}</p>
                                <p v-else-if="categoryHint === 'other'" class="text-xs text-muted-foreground">{{ $t('jobForm.categoryOtherHint') }}</p>
                                <InputError :message="form.errors.category" />
                            </div>
                        </div>

                        <div class="grid gap-2">
                            <Label for="vacancies">{{ $t('jobForm.openingsQuestion') }} <span class="text-rose-600">*</span></Label>
                            <div class="inline-flex w-fit items-center overflow-hidden rounded-xl border">
                                <button type="button" class="flex size-10 items-center justify-center bg-muted transition hover:bg-muted/60" :aria-label="$t('jobForm.fewer')" @click="stepOpenings(-1)">
                                    <Minus class="size-4" />
                                </button>
                                <input
                                    id="vacancies"
                                    v-model.number="form.vacancies"
                                    type="number"
                                    min="1"
                                    max="10000"
                                    class="h-10 w-16 border-x bg-transparent text-center text-base font-bold [appearance:textfield] focus:outline-none [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                                />
                                <button type="button" class="flex size-10 items-center justify-center bg-muted transition hover:bg-muted/60" :aria-label="$t('jobForm.more')" @click="stepOpenings(1)">
                                    <Plus class="size-4" />
                                </button>
                            </div>
                            <InputError :message="form.errors.vacancies" />
                        </div>
                    </div>
                </section>

                <!-- Where is the work? -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                        <MapPin class="size-4 text-orange-500" /> {{ $t('jobForm.whereWork') }}
                    </h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="state">{{ $t('jobs.filters.state') }} <span class="text-rose-600">*</span></Label>
                            <CitySelect id="state" v-model="form.state" :cities="indianStates" :placeholder="$t('jobForm.selectState')" :search-placeholder="$t('jobForm.stateSearch')" no-match-key="jobForm.stateNoMatch" />
                            <InputError :message="form.errors.state" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="city">{{ $t('jobs.filters.city') }} <span class="text-rose-600">*</span></Label>
                            <CitySelect
                                id="city"
                                v-model="form.city"
                                :cities="cities"
                                :disabled="!form.state"
                                :placeholder="form.state ? $t('jobForm.selectCity') : $t('jobForm.selectStateFirst')"
                            />
                            <InputError :message="form.errors.city" />
                        </div>
                    </div>

                    <div class="mt-4 grid gap-2 sm:max-w-[calc(50%-0.5rem)]">
                        <Label for="area">{{ $t('jobForm.areaLabel') }} <span class="text-rose-600">*</span></Label>
                        <!-- A city has hundreds of areas (Jaipur 2,000+): searchable, as in the app -->
                        <CitySelect
                            id="area"
                            v-model="form.area"
                            :cities="areaChoices"
                            :disabled="!form.city || areasLoading"
                            :placeholder="!form.city ? $t('jobForm.areaPickCity') : areasLoading ? $t('jobForm.areaLoading') : $t('jobForm.areaSelect')"
                            :search-placeholder="$t('jobForm.areaSearch')"
                            no-match-key="jobForm.areaNoMatch"
                            allow-custom
                        />
                        <InputError :message="form.errors.area" />
                    </div>

                    <div class="mt-4 grid gap-2">
                        <Label for="address">{{ $t('jobForm.address') }}</Label>
                        <Input id="address" v-model="form.address" :placeholder="$t('jobForm.addressPlaceholder')" />
                        <p class="text-xs text-muted-foreground">{{ $t('jobForm.addressHint') }}</p>
                        <InputError :message="form.errors.address" />
                    </div>

                    <div class="mt-4 grid gap-2">
                        <Label>{{ $t('jobForm.locationOnMap') }}</Label>
                        <JobMap :lat="mapLat" :lng="mapLng" editable height="300px" @move="moveByHand" />
                        <p class="text-xs text-muted-foreground" aria-live="polite">{{ mapNote }}</p>
                        <InputError :message="form.errors.latitude || form.errors.longitude" />
                    </div>
                </section>

                <!-- Pay: the monthly amount, and any bonus right under it -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                        <IndianRupee class="size-4 text-orange-500" /> {{ $t('jobForm.payTitle') }}
                    </h2>
                    <Label class="mb-2 block">{{ $t('jobForm.salaryLabel') }}</Label>
                    <div class="grid max-w-lg grid-cols-2 gap-4">
                        <div class="grid gap-1">
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-muted-foreground">₹</span>
                                <Input id="wage_min" v-model="form.wage_min" type="number" min="0" step="100" class="pl-7" :placeholder="$t('jobForm.salaryFrom')" :aria-label="$t('jobForm.salaryFromAria')" />
                            </div>
                            <InputError :message="form.errors.wage_min" />
                        </div>
                        <div class="grid gap-1">
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-muted-foreground">₹</span>
                                <Input id="wage_max" v-model="form.wage_max" type="number" min="0" step="100" class="pl-7" :placeholder="$t('jobForm.salaryTo')" :aria-label="$t('jobForm.salaryToAria')" />
                            </div>
                            <InputError :message="form.errors.wage_max" />
                        </div>
                    </div>
                    <p v-if="amountEcho(form.wage_min, form.wage_max)" class="mt-2 text-sm font-semibold">{{ amountEcho(form.wage_min, form.wage_max) }} {{ $t('jobForm.perMonth') }}</p>
                    <p class="mt-1 text-xs text-muted-foreground">{{ $t('jobForm.salaryHint') }}</p>

                    <label class="mt-5 flex cursor-pointer items-center justify-between gap-4 rounded-xl border p-4 transition" :class="hasIncentive ? 'border-orange-500/40 bg-orange-500/5' : 'hover:border-orange-300'">
                        <span class="grid gap-0.5">
                            <span class="text-sm font-semibold">{{ $t('jobForm.incentiveQuestion') }}</span>
                            <span class="text-xs text-muted-foreground">{{ $t('jobForm.incentiveHint') }}</span>
                        </span>
                        <input v-model="hasIncentive" type="checkbox" role="switch" class="size-5 shrink-0 accent-orange-600" />
                    </label>
                    <div v-if="hasIncentive" class="mt-4 grid items-start gap-4 border-t border-dashed pt-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="incentive_min">{{ $t('jobForm.incentiveAmount') }} <span class="text-rose-600">*</span></Label>
                            <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-2">
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-muted-foreground">₹</span>
                                    <Input id="incentive_min" v-model="form.incentive_min" type="number" min="1" step="100" class="pl-7" :placeholder="$t('jobForm.incentiveMinimum')" />
                                </div>
                                <span class="text-sm text-muted-foreground">{{ $t('jobForm.to') }}</span>
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-muted-foreground">₹</span>
                                    <Input id="incentive_max" v-model="form.incentive_max" type="number" min="1" step="100" class="pl-7" :placeholder="$t('jobForm.incentiveMaximum')" />
                                </div>
                            </div>
                            <p v-if="amountEcho(form.incentive_min, form.incentive_max)" class="text-sm font-semibold">{{ amountEcho(form.incentive_min, form.incentive_max) }} {{ $t('jobForm.bonusAMonth') }}</p>
                            <InputError :message="form.errors.incentive_min || form.errors.incentive_max" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="incentive_type">{{ $t('jobForm.incentiveType') }}</Label>
                            <Input id="incentive_type" v-model="form.incentive_type" maxlength="100" :placeholder="$t('jobForm.incentiveTypePlaceholder')" />
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="type in INCENTIVE_TYPES"
                                    :key="type"
                                    type="button"
                                    class="rounded-full border px-2.5 py-1 text-xs transition"
                                    :class="form.incentive_type === type ? 'border-orange-500 bg-orange-500/10 text-orange-700 dark:text-orange-300' : 'text-muted-foreground hover:border-orange-300 hover:text-foreground'"
                                    @click="form.incentive_type = form.incentive_type === type ? '' : type"
                                >
                                    {{ type }}
                                </button>
                            </div>
                            <InputError :message="form.errors.incentive_type" />
                        </div>
                    </div>

                    <fieldset class="mt-5">
                        <legend class="text-sm font-semibold">{{ $t('jobForm.payExtras') }}</legend>
                        <p class="mt-0.5 text-xs text-muted-foreground">{{ $t('jobForm.payExtrasHint') }}</p>
                        <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            <label
                                v-for="extra in PAY_EXTRAS"
                                :key="extra"
                                class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border px-4 py-3 text-sm transition"
                                :class="hasPerk(extra) ? 'border-orange-500/40 bg-orange-500/5 font-semibold' : 'hover:border-orange-300'"
                            >
                                {{ $t(`jobForm.payExtra.${extra}`) }}
                                <input type="checkbox" :checked="hasPerk(extra)" class="size-4 shrink-0 accent-orange-600" @change="togglePayExtra(extra)" />
                            </label>
                        </div>
                    </fieldset>
                </section>

                <!-- Note for karigars: now part of the description (as in the app); a job saved with a note keeps its box -->
                <section v-if="showNote" class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <Label for="other_requirements" class="flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                        <ListChecks class="size-4 text-orange-500" /> {{ $t('jobForm.otherRequirements') }}
                        <span class="font-normal">{{ $t('jobForm.optional') }}</span>
                    </Label>
                    <RichTextarea
                        id="other_requirements"
                        v-model="form.other_requirements"
                        rows="4"
                        maxlength="500"
                        class="mt-3"
                        :placeholder="$t('jobForm.otherRequirementsPlaceholder')"
                    />
                    <p class="mt-1 text-right text-xs text-muted-foreground">{{ form.other_requirements.length }}/500</p>
                    <InputError :message="form.errors.other_requirements" />
                </section>
            </template>

            <!-- ── Step 2: Karigar profile ──────────────────────── -->
            <template v-else-if="step === 'requirements'">
                <p v-if="!isEdit" class="flex items-start gap-2 rounded-xl border border-emerald-500/25 bg-emerald-500/5 px-4 py-2.5 text-sm text-emerald-800 dark:text-emerald-300">
                    <Sparkles class="mt-0.5 size-4 shrink-0" /> {{ autoFillNote }}
                </p>

                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <div class="space-y-5">
                        <div class="grid gap-2">
                            <Label>{{ $t('jobForm.experience') }}</Label>
                            <ChoiceChips
                                :model-value="experienceLevel"
                                name="experience_level"
                                :options="experienceOptions"
                                :suggested="suggested?.experience_level"
                                :suggested-label="tagFor('experience_level')"
                                @update:model-value="pickRequirement('experience_level', $event)"
                            />
                            <div v-if="experienceLevel === 'experienced'" class="mt-1 grid max-w-md grid-cols-2 gap-3">
                                <div class="grid gap-1">
                                    <Label for="experience_min" class="text-xs text-muted-foreground">{{ $t('jobForm.experienceMin') }} <span class="text-rose-600">*</span></Label>
                                    <Input id="experience_min" v-model="form.experience_min" type="number" min="0" max="60" placeholder="1" />
                                    <InputError :message="form.errors.experience_min" />
                                </div>
                                <div class="grid gap-1">
                                    <Label for="experience_max" class="text-xs text-muted-foreground">{{ $t('jobForm.experienceMax') }}</Label>
                                    <Input id="experience_max" v-model="form.experience_max" type="number" min="0" max="60" placeholder="5" />
                                    <InputError :message="form.errors.experience_max" />
                                </div>
                            </div>
                        </div>

                        <div class="grid gap-2">
                            <Label>{{ $t('jobForm.gender') }}</Label>
                            <ChoiceChips
                                :model-value="form.gender"
                                name="gender"
                                :options="genderOptions"
                                :suggested="suggested?.gender"
                                :suggested-label="tagFor('gender')"
                                @update:model-value="pickRequirement('gender', $event)"
                            />
                            <InputError :message="form.errors.gender" />
                        </div>

                        <div class="grid gap-2">
                            <Label>{{ $t('jobForm.englishLabel') }}</Label>
                            <ChoiceChips
                                :model-value="form.english"
                                name="english"
                                :options="englishOptions"
                                :suggested="suggested?.english"
                                :suggested-label="tagFor('english')"
                                @update:model-value="pickRequirement('english', $event)"
                            />
                            <p class="text-xs text-muted-foreground">{{ $t('jobForm.englishHint', { jobs: jobNoun }) }}</p>
                            <InputError :message="form.errors.english" />
                        </div>
                    </div>
                </section>

                <!-- Get karigars from: a range around the job, or a city to pick -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                        <Target class="size-4 text-orange-500" /> {{ $t('jobForm.reachTitle') }}
                    </h2>
                    <ChoiceChips
                        cards
                        :model-value="form.reach"
                        name="reach"
                        :options="reachOptions"
                        :suggested="suggested?.reach"
                        :suggested-label="tagFor('reach')"
                        @update:model-value="pickRequirement('reach', $event)"
                    />
                    <InputError class="mt-2" :message="form.errors.reach" />

                    <!-- Nearby: how far, on a slider -->
                    <div v-if="form.reach === 'nearby'" class="mt-4 border-t border-dashed pt-4">
                        <div class="flex items-baseline justify-between gap-3">
                            <Label for="reach_km">{{ $t('jobForm.reachRange') }}</Label>
                            <i18n-t keypath="jobForm.reachWithinKm" tag="span" scope="global" class="text-sm text-muted-foreground">
                                <template #km><b class="text-xl tracking-tight text-foreground">{{ form.reach_km }}</b></template>
                            </i18n-t>
                        </div>
                        <input
                            id="reach_km"
                            v-model.number="form.reach_km"
                            type="range"
                            :min="rangeMin"
                            :max="rangeMax"
                            step="1"
                            class="mt-3 w-full accent-orange-600"
                            :aria-valuetext="`${form.reach_km} km`"
                        />
                        <div class="flex justify-between text-xs text-muted-foreground">
                            <span>{{ rangeMin }} km</span><span>{{ Math.round(rangeMax / 2) }} km</span><span>{{ rangeMax }} km</span>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button
                                v-for="km in rangeQuick"
                                :key="km"
                                type="button"
                                class="rounded-full border px-3 py-1 text-xs font-semibold transition"
                                :class="form.reach_km === km ? 'border-orange-500 bg-orange-500/10 text-orange-700 dark:text-orange-300' : 'text-muted-foreground hover:border-orange-300 hover:text-foreground'"
                                @click="form.reach_km = km"
                            >
                                {{ km }} km
                            </button>
                        </div>
                        <p class="mt-2 text-xs text-muted-foreground">{{ $t('jobForm.reachRangeHint', { km: form.reach_km }) }}</p>
                        <InputError :message="form.errors.reach_km" />
                    </div>

                    <!-- From a city: the city has to be picked -->
                    <div v-else-if="form.reach === 'city'" class="mt-4 border-t border-dashed pt-4">
                        <div class="grid max-w-md gap-2">
                            <Label for="reach_city">{{ $t('jobForm.reachCityPick') }} <span class="text-rose-600">*</span></Label>
                            <PlaceSearch
                                id="reach_city"
                                :city="form.reach_city"
                                :state="form.reach_state"
                                :placeholder="$t('jobForm.reachCityPlaceholder')"
                                :invalid="!!form.errors.reach_city"
                                @pick="pickReachCity"
                            />
                            <p v-if="form.reach_city && form.reach_state" class="text-xs text-muted-foreground">{{ form.reach_city }}, {{ form.reach_state }}</p>
                            <InputError :message="form.errors.reach_city" />
                        </div>
                        <button
                            v-if="form.city"
                            type="button"
                            class="mt-3 rounded-full border px-3 py-1 text-xs font-semibold transition"
                            :class="reachIsJobCity ? 'border-orange-500 bg-orange-500/10 text-orange-700 dark:text-orange-300' : 'text-muted-foreground hover:border-orange-300 hover:text-foreground'"
                            @click="reachSameAsJob"
                        >
                            {{ $t('jobForm.reachSameCity', { city: form.city }) }}
                        </button>
                        <p class="mt-2 text-xs text-muted-foreground">{{ $t('jobForm.reachCityHint') }}</p>
                    </div>

                    <div class="mt-5 grid gap-2">
                        <Label class="leading-snug">{{ $t('jobForm.relocationQuestionLong') }}</Label>
                        <ChoiceChips v-model="form.relocation_allowed" name="relocation_allowed" :options="relocationOptions" />
                        <InputError :message="form.errors.relocation_allowed" />
                    </div>
                </section>

                <!-- Skills -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <h2 class="mb-3 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                        <Sparkles class="size-4 text-orange-500" /> {{ $t('jobForm.skills') }}
                    </h2>
                    <TagPicker
                        id="skills"
                        v-model="form.skills"
                        :options="skillSuggestions"
                        :placeholder="$t('jobForm.addSkillPlaceholder')"
                        :add-label="$t('jobForm.add')"
                        :max="30"
                        :max-length="50"
                    />
                    <p class="mt-2 text-xs text-muted-foreground">{{ form.category && form.category !== OTHER ? $t('jobForm.skillsHint') : $t('jobForm.skillsPickCategory') }}</p>
                    <InputError :message="form.errors.skills" />
                </section>

                <!-- Qualification and certification, as in the app -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <h2 class="mb-1 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                        <GraduationCap class="size-4 text-orange-500" /> {{ $t('jobForm.qualification') }}
                        <span class="font-normal">{{ $t('jobForm.optional') }}</span>
                    </h2>
                    <p class="mb-3 text-xs text-muted-foreground">{{ $t('jobForm.qualificationHint', { jobs: jobNoun }) }}</p>
                    <TagPicker
                        id="qualifications"
                        v-model="form.qualifications"
                        small
                        :options="qualificationOptions"
                        :placeholder="$t('jobForm.addQualificationPlaceholder')"
                        :add-label="$t('jobForm.add')"
                        :max="detailOptions.max_qualifications ?? 10"
                        :max-length="60"
                    />
                    <InputError :message="form.errors.qualifications" />

                    <h2 class="mt-6 mb-3 flex items-center gap-2 border-t border-dashed pt-5 text-sm font-semibold text-muted-foreground">
                        <BadgeCheck class="size-4 text-orange-500" /> {{ $t('jobForm.certification') }}
                        <span class="font-normal">{{ $t('jobForm.optional') }}</span>
                    </h2>
                    <TagPicker
                        id="certifications"
                        v-model="form.certifications"
                        small
                        :options="certificationOptions"
                        :placeholder="$t('jobForm.addCertificationPlaceholder')"
                        :add-label="$t('jobForm.add')"
                        :max="detailOptions.max_qualifications ?? 10"
                        :max-length="60"
                    />
                    <InputError :message="form.errors.certifications" />
                </section>

                <!-- More filters: age, languages, must have -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <h2 class="mb-1 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                        <SlidersHorizontal class="size-4 text-orange-500" /> {{ $t('jobForm.moreRequirements') }}
                        <span class="font-normal">{{ $t('jobForm.optional') }}</span>
                    </h2>
                    <p class="mb-4 text-xs text-muted-foreground">{{ $t('jobForm.moreRequirementsHint') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="extra in (['age', 'languages', 'assets'] as const)"
                            :key="extra"
                            type="button"
                            class="inline-flex items-center gap-1 rounded-full border px-3 py-1.5 text-xs font-semibold transition"
                            :class="extras[extra] ? 'border-orange-500 bg-orange-500/10 text-orange-700 dark:text-orange-300' : 'text-muted-foreground hover:border-orange-300 hover:text-foreground'"
                            @click="extras[extra] = true"
                        >
                            <Check v-if="extras[extra]" class="size-3.5" />
                            <template v-else>+</template>
                            {{ $t(`jobForm.${extra}Chip`) }}
                        </button>
                    </div>

                    <div v-if="extras.age" class="mt-5 border-t border-dashed pt-4">
                        <div class="flex items-center justify-between">
                            <Label>{{ $t('jobForm.age') }}</Label>
                            <button type="button" class="text-muted-foreground transition hover:text-rose-600" :aria-label="$t('common.remove')" @click="closeExtra('age')">
                                <X class="size-4" />
                            </button>
                        </div>
                        <div class="mt-2 grid max-w-md grid-cols-2 gap-3">
                            <div class="grid gap-1">
                                <Label for="age_min" class="text-xs text-muted-foreground">{{ $t('jobForm.ageMin') }}</Label>
                                <Input id="age_min" v-model="form.age_min" type="number" :min="detailOptions.age_min" :max="detailOptions.age_max" placeholder="18" />
                                <InputError :message="form.errors.age_min" />
                            </div>
                            <div class="grid gap-1">
                                <Label for="age_max" class="text-xs text-muted-foreground">{{ $t('jobForm.ageMax') }}</Label>
                                <Input id="age_max" v-model="form.age_max" type="number" :min="detailOptions.age_min" :max="detailOptions.age_max" placeholder="40" />
                                <InputError :message="form.errors.age_max" />
                            </div>
                        </div>
                        <p class="mt-1 text-xs text-muted-foreground">{{ $t('jobForm.ageHint', { min: detailOptions.age_min }) }}</p>
                    </div>

                    <div v-if="extras.languages" class="mt-5 border-t border-dashed pt-4">
                        <div class="mb-2 flex items-center justify-between">
                            <Label for="languages">{{ $t('jobForm.languages') }}</Label>
                            <button type="button" class="text-muted-foreground transition hover:text-rose-600" :aria-label="$t('common.remove')" @click="closeExtra('languages')">
                                <X class="size-4" />
                            </button>
                        </div>
                        <TagPicker
                            id="languages"
                            v-model="form.languages"
                            small
                            :options="detailOptions.spoken_languages"
                            :placeholder="$t('jobForm.addLanguagePlaceholder')"
                            :add-label="$t('jobForm.add')"
                            :max="detailOptions.max_languages ?? 15"
                            :max-length="30"
                        />
                        <InputError :message="form.errors.languages" />
                    </div>

                    <div v-if="extras.assets" class="mt-5 border-t border-dashed pt-4">
                        <div class="mb-2 flex items-center justify-between">
                            <Label for="assets">{{ $t('jobForm.assets') }}</Label>
                            <button type="button" class="text-muted-foreground transition hover:text-rose-600" :aria-label="$t('common.remove')" @click="closeExtra('assets')">
                                <X class="size-4" />
                            </button>
                        </div>
                        <TagPicker
                            id="assets"
                            v-model="form.assets"
                            small
                            :options="assetOptions"
                            :placeholder="$t('jobForm.addAssetPlaceholder')"
                            :add-label="$t('jobForm.add')"
                            :max="detailOptions.max_assets ?? 15"
                            :max-length="40"
                        />
                        <InputError :message="form.errors.assets" />
                    </div>
                </section>
            </template>

            <!-- ── Step 3: Shift & interview ────────────────────── -->
            <template v-else-if="step === 'details'">
                <!-- Working hours -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                        <Clock class="size-4 text-orange-500" /> {{ $t('jobForm.timingsTitle') }}
                    </h2>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="grid content-start gap-2">
                            <Label>{{ $t('jobForm.shiftsLabel') }}</Label>
                            <!-- Several may be picked; the hours follow the main one (QA 7 Dec 2026). -->
                            <div class="flex flex-wrap gap-2" role="group" :aria-label="$t('jobForm.shift')">
                                <button
                                    v-for="o in shiftOptions"
                                    :key="o.value"
                                    type="button"
                                    class="rounded-full border px-3.5 py-1.5 text-sm transition"
                                    :class="form.shifts.includes(o.value) ? 'border-primary bg-primary text-white' : 'hover:bg-muted'"
                                    :aria-pressed="form.shifts.includes(o.value)"
                                    @click="toggleShift(o.value)"
                                >
                                    {{ o.label }}
                                </button>
                            </div>
                            <InputError :message="form.errors.shift || form.errors.shifts" />

                            <!-- Rotational: one row per shift. -->
                            <template v-if="form.shift === 'rotational'">
                                <div v-for="(timing, i) in form.shift_timings" :key="i" class="grid gap-1">
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs font-semibold text-muted-foreground">{{ $t('jobForm.shiftNumber', { n: i + 1 }) }}</span>
                                        <button v-if="form.shift_timings.length > 1" type="button" class="text-xs text-muted-foreground transition hover:text-rose-600" @click="removeShiftTiming(i)">
                                            {{ $t('jobForm.removeShift') }}
                                        </button>
                                    </div>
                                    <div class="grid grid-cols-2 gap-2">
                                        <Input v-model="timing.start" type="time" :aria-label="$t('jobForm.shiftFrom')" />
                                        <Input v-model="timing.end" type="time" :aria-label="$t('jobForm.shiftTo')" />
                                    </div>
                                    <InputError :message="errorAt(`shift_timings.${i}.start`) || errorAt(`shift_timings.${i}.end`)" />
                                </div>
                                <button
                                    v-if="form.shift_timings.length < MAX_SHIFT_TIMINGS"
                                    type="button"
                                    class="justify-self-start text-xs font-semibold text-orange-600 transition hover:text-orange-700 dark:text-orange-300"
                                    @click="addShiftTiming"
                                >
                                    {{ $t('jobForm.addShiftTiming') }}
                                </button>
                                <InputError :message="errorAt('shift_timings')" />
                            </template>

                            <!-- Flexible: total hours, and an optional core window. -->
                            <template v-else-if="form.shift === 'flexible'">
                                <div class="grid gap-1">
                                    <Label for="work_hours" class="text-xs text-muted-foreground">{{ $t('jobForm.workHours') }}</Label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <Input id="work_hours" v-model="form.work_hours" type="number" min="1" :max="form.work_hours_period === 'week' ? 168 : 24" placeholder="8" />
                                        <select v-model="form.work_hours_period" :class="selectClass">
                                            <option value="day">{{ $t('jobForm.perDay') }}</option>
                                            <option value="week">{{ $t('jobForm.perWeek') }}</option>
                                        </select>
                                    </div>
                                    <InputError :message="coreHoursError('work_hours') || form.errors.work_hours || form.errors.work_hours_period" />
                                </div>
                                <label class="flex items-center gap-2 text-sm">
                                    <input v-model="showCoreHours" type="checkbox" class="accent-orange-600" />
                                    {{ $t('jobForm.addCoreHours') }}
                                </label>
                                <template v-if="showCoreHours">
                                    <p class="text-xs text-muted-foreground">{{ $t('jobForm.coreHoursHint') }}</p>
                                    <div class="grid grid-cols-2 gap-2">
                                        <div class="grid gap-1">
                                            <Label for="core_start" class="text-xs text-muted-foreground">{{ $t('jobForm.coreStart') }}</Label>
                                            <Input id="core_start" v-model="form.core_start" type="time" />
                                        </div>
                                        <div class="grid gap-1">
                                            <Label for="core_end" class="text-xs text-muted-foreground">{{ $t('jobForm.coreEnd') }}</Label>
                                            <Input id="core_end" v-model="form.core_end" type="time" />
                                        </div>
                                    </div>
                                    <InputError :message="coreHoursError('core_end') || form.errors.core_start || form.errors.core_end" />
                                </template>
                            </template>

                            <!-- Day / night: one pair of times, filled in with the usual hours. -->
                            <template v-else-if="form.shift === 'day' || form.shift === 'night'">
                                <div class="grid grid-cols-2 gap-2">
                                    <div class="grid gap-1">
                                        <Label for="shift_start" class="text-xs text-muted-foreground">{{ $t('jobForm.shiftFrom') }}</Label>
                                        <Input id="shift_start" v-model="form.shift_start" type="time" />
                                    </div>
                                    <div class="grid gap-1">
                                        <Label for="shift_end" class="text-xs text-muted-foreground">{{ $t('jobForm.shiftTo') }}</Label>
                                        <Input id="shift_end" v-model="form.shift_end" type="time" />
                                    </div>
                                </div>
                                <InputError :message="form.errors.shift_start || form.errors.shift_end" />
                            </template>
                        </div>

                        <div class="grid content-start gap-2">
                            <Label>{{ $t('jobForm.workDays') }}</Label>
                            <DayPicker v-model="form.work_days" :label="$t('jobForm.workDays')" />
                            <p class="text-xs text-muted-foreground">{{ $t('jobForm.timingsHint') }}</p>
                            <InputError :message="form.errors.work_days" />
                        </div>
                    </div>
                </section>

                <!-- Where will the karigar work? -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                        <House class="size-4 text-orange-500" /> {{ $t('jobForm.workModeQuestion') }}
                    </h2>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <label
                            v-for="m in workModes"
                            :key="m.value"
                            class="flex cursor-pointer flex-col gap-1 rounded-xl border p-4 transition"
                            :class="form.work_mode === m.value ? 'border-orange-500 bg-orange-500/5 ring-2 ring-orange-500/20' : 'hover:border-orange-300'"
                        >
                            <span class="flex items-center gap-2">
                                <input v-model="form.work_mode" type="radio" name="work_mode" :value="m.value" class="accent-orange-600" />
                                <span class="flex items-center gap-1.5 text-sm font-semibold"><component :is="m.icon" class="size-4 text-orange-500" /> {{ $t(m.label) }}</span>
                            </span>
                            <span class="text-xs text-muted-foreground">{{ $t(m.desc) }}</span>
                        </label>
                    </div>
                    <InputError class="mt-2" :message="form.errors.work_mode" />
                    <p v-if="aiOptions.call_available" class="mt-3 flex items-start gap-1.5 text-xs text-muted-foreground">
                        <Bot class="mt-0.5 size-3.5 shrink-0 text-orange-500" /> {{ $t('jobForm.workModeAiHint') }}
                    </p>
                </section>

                <!-- Interview: when, and where -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                        <CalendarClock class="size-4 text-orange-500" /> {{ $t('jobForm.interviewTitle') }}
                    </h2>
                    <div class="grid gap-4">
                        <div class="grid gap-2">
                            <Label>{{ $t('jobForm.interviewDays') }}</Label>
                            <DayPicker v-model="form.interview_days" :label="$t('jobForm.interviewDays')" />
                            <InputError :message="form.errors.interview_days" />
                        </div>
                        <div class="grid max-w-md grid-cols-2 gap-3">
                            <div class="grid gap-1">
                                <Label for="interview_start" class="text-xs text-muted-foreground">{{ $t('jobForm.interviewFrom') }}</Label>
                                <Input id="interview_start" v-model="form.interview_start" type="time" />
                            </div>
                            <div class="grid gap-1">
                                <Label for="interview_end" class="text-xs text-muted-foreground">{{ $t('jobForm.interviewTo') }}</Label>
                                <Input id="interview_end" v-model="form.interview_end" type="time" />
                            </div>
                        </div>
                        <InputError :message="form.errors.interview_start || form.errors.interview_end" />

                        <!-- No address for work from home: the interview is on a phone or video call -->
                        <template v-if="form.work_mode !== 'remote'">
                            <label class="flex items-center gap-2 text-sm">
                                <input v-model="interviewAtJobAddress" type="checkbox" class="accent-orange-600" />
                                {{ $t('jobForm.interviewAtJobAddress') }}
                            </label>
                            <div v-if="!interviewAtJobAddress" class="grid max-w-xl gap-2">
                                <Label for="interview_address">{{ $t('jobForm.interviewAddress') }}</Label>
                                <Input id="interview_address" v-model="form.interview_address" maxlength="255" :placeholder="$t('jobForm.interviewAddressPlaceholder')" />
                                <InputError :message="form.errors.interview_address" />
                            </div>
                        </template>
                    </div>
                </section>

                <!-- Perks -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                        <Gift class="size-4 text-orange-500" /> {{ $t('jobs.perks') }}
                    </h2>
                    <TagPicker v-model="otherPerks" small :options="perkChoices" :placeholder="$t('jobForm.addPerkPlaceholder')" :add-label="$t('jobForm.add')" :max="15" :max-length="40" />
                    <InputError :message="form.errors.perks" />
                </section>

                <!-- Does the karigar pay anything? -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                        <Wallet class="size-4 text-orange-500" /> {{ $t('jobForm.workerPayQuestion') }}
                    </h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label
                            class="flex cursor-pointer flex-col gap-1 rounded-xl border p-4 transition"
                            :class="!form.requires_worker_fee ? 'border-emerald-500 bg-emerald-500/5 ring-2 ring-emerald-500/20' : 'hover:border-emerald-300'"
                        >
                            <span class="flex items-center gap-2">
                                <input v-model="form.requires_worker_fee" type="radio" name="requires_worker_fee" :value="false" class="accent-emerald-600" />
                                <span class="flex items-center gap-1.5 text-sm font-semibold"><BadgeCheck class="size-4 text-emerald-600" /> {{ $t('jobForm.noFeeOption') }}</span>
                            </span>
                            <span class="text-xs text-muted-foreground">{{ $t('jobForm.noFeeHint') }}</span>
                        </label>
                        <label
                            class="flex cursor-pointer flex-col gap-1 rounded-xl border p-4 transition"
                            :class="form.requires_worker_fee ? 'border-amber-500 bg-amber-500/5 ring-2 ring-amber-500/20' : 'hover:border-amber-300'"
                        >
                            <span class="flex items-center gap-2">
                                <input v-model="form.requires_worker_fee" type="radio" name="requires_worker_fee" :value="true" class="accent-amber-600" />
                                <span class="text-sm font-semibold">{{ $t('jobForm.feeOption') }}</span>
                            </span>
                            <span class="text-xs text-muted-foreground">{{ $t('jobForm.feeHint') }}</span>
                        </label>
                    </div>
                    <InputError class="mt-2" :message="form.errors.requires_worker_fee" />

                    <div v-if="form.requires_worker_fee" class="mt-4 grid gap-4 border-t border-dashed pt-4">
                        <p class="rounded-xl bg-amber-500/10 px-4 py-3 text-sm text-amber-800 dark:text-amber-200">{{ $t('jobForm.feeReviewNote') }}</p>
                        <div class="grid max-w-xs gap-2">
                            <Label for="worker_fee_amount">{{ $t('jobForm.feeAmount') }} <span class="text-rose-600">*</span></Label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-muted-foreground">₹</span>
                                <Input id="worker_fee_amount" v-model="form.worker_fee_amount" type="number" min="1" step="1" class="pl-7" placeholder="500" />
                            </div>
                            <InputError :message="form.errors.worker_fee_amount" />
                        </div>
                        <div class="grid gap-2">
                            <Label>{{ $t('jobForm.feePurpose') }}</Label>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="p in FEE_PURPOSES"
                                    :key="p"
                                    type="button"
                                    :aria-pressed="form.worker_fee_purpose === p"
                                    class="rounded-full border px-2.5 py-1 text-xs font-medium transition"
                                    :class="form.worker_fee_purpose === p ? 'border-orange-500 bg-orange-500/10 text-orange-700 dark:text-orange-300' : 'text-muted-foreground hover:border-orange-300 hover:text-foreground'"
                                    @click="form.worker_fee_purpose = form.worker_fee_purpose === p ? '' : p"
                                >
                                    {{ $t(feePurposeKey(p)) }}
                                </button>
                            </div>
                            <InputError :message="form.errors.worker_fee_purpose" />
                        </div>
                        <div v-if="form.worker_fee_purpose === 'other'" class="grid max-w-xl gap-2">
                            <Label for="worker_fee_note">{{ $t('jobForm.feeNoteLabel') }} <span class="text-rose-600">*</span></Label>
                            <textarea
                                id="worker_fee_note"
                                v-model="form.worker_fee_note"
                                rows="3"
                                maxlength="255"
                                :class="textareaClass"
                                :placeholder="$t('jobForm.feeNotePlaceholder')"
                            />
                            <InputError :message="form.errors.worker_fee_note" />
                        </div>
                        <div class="grid gap-2">
                            <Label>{{ $t('jobForm.feeReceiverLabel') }} <span class="text-rose-600">*</span></Label>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="r in FEE_RECEIVERS"
                                    :key="r"
                                    type="button"
                                    :aria-pressed="form.worker_fee_receiver === r"
                                    class="rounded-full border px-2.5 py-1 text-xs font-medium transition"
                                    :class="form.worker_fee_receiver === r ? 'border-orange-500 bg-orange-500/10 text-orange-700 dark:text-orange-300' : 'text-muted-foreground hover:border-orange-300 hover:text-foreground'"
                                    @click="form.worker_fee_receiver = r"
                                >
                                    {{ $t(`jobForm.feeReceivers.${r}`) }}
                                </button>
                            </div>
                            <InputError :message="form.errors.worker_fee_receiver" />
                        </div>
                    </div>
                </section>
            </template>

            <!-- ── Step 4: Preview & publish ────────────────────── -->
            <template v-else>
                <div class="grid items-start gap-5 lg:grid-cols-[1fr_22rem]">
                    <div class="flex flex-col gap-5">
                        <p class="text-sm text-muted-foreground">{{ $t('jobForm.reviewHint') }}</p>

                        <!-- The job as karigars will see it: the title on top -->
                        <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                            <div class="flex items-start justify-between gap-3">
                                <h2 class="text-2xl font-bold tracking-tight">{{ form.title || $t('jobForm.titleLabel') }}</h2>
                            </div>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ [companyName, [form.city, form.state].filter(Boolean).join(', ')].filter(Boolean).join(' · ') }}
                            </p>
                            <span v-if="form.category" class="mt-3 inline-flex rounded-full bg-orange-500/10 px-3 py-1 text-xs font-semibold text-orange-700 dark:text-orange-300">
                                {{ form.category === OTHER ? $t('jobForm.categoryOther') : form.category }}
                            </span>
                            <p class="mt-3 text-xl font-bold">
                                <template v-if="payRange">{{ payRange }} <span class="text-sm font-medium text-muted-foreground">{{ $t('jobForm.perMonth') }}</span></template>
                                <span v-else class="text-sm font-medium text-muted-foreground">{{ $t('jobForm.notDisclosed') }}</span>
                            </p>
                            <p v-if="bonusText" class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-emerald-500/10 px-3 py-1 text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                                + {{ bonusText }}
                            </p>
                            <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
                                <span class="inline-flex items-center gap-1.5"><Users class="size-4" /> {{ $t('jobForm.openingsCount', { n: form.vacancies }, Number(form.vacancies)) }}</span>
                                <span v-if="shiftText" class="inline-flex items-center gap-1.5"><Clock class="size-4" /> {{ shiftText }}</span>
                                <span v-if="workDaysText" class="inline-flex items-center gap-1.5"><CalendarDays class="size-4" /> {{ workDaysText }}</span>
                            </div>
                        </section>

                        <!-- The description, after every other detail (as in the app), with bold and bullets -->
                        <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                            <div class="grid gap-2">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <Label for="description" class="flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                                        <Pencil class="size-4 text-orange-500" /> {{ $t('jobs.description') }} <span class="text-rose-600">*</span>
                                    </Label>
                                    <div class="flex items-center gap-2">
                                        <div class="inline-flex rounded-lg border p-0.5 text-xs font-semibold">
                                            <button
                                                v-for="lang in (['en', 'hi'] as const)"
                                                :key="lang"
                                                type="button"
                                                class="rounded-md px-2 py-0.5 transition"
                                                :class="aiLanguage === lang ? 'bg-orange-500/10 text-orange-600 dark:text-orange-300' : 'text-muted-foreground hover:text-foreground'"
                                                :disabled="!canSuggest || suggesting"
                                                @click="setAiLanguage(lang)"
                                            >
                                                {{ lang === 'en' ? 'English' : 'हिंदी' }}
                                            </button>
                                        </div>
                                        <button
                                            type="button"
                                            :disabled="!canSuggest || suggesting"
                                            class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-semibold text-muted-foreground transition hover:bg-muted hover:text-foreground disabled:opacity-50"
                                            @click="fetchSuggestions"
                                        >
                                            <Sparkles class="size-3.5 text-orange-500" />
                                            {{ suggesting ? $t('jobForm.aiWriting') : $t('jobForm.aiSuggest') }}
                                        </button>
                                    </div>
                                </div>
                                <RichTextarea id="description" v-model="form.description" rows="7" :placeholder="$t('jobForm.descriptionPlaceholder')" @focus="onDescriptionFocus" />

                                <!-- AI drafts: tap one to drop it in, then edit freely -->
                                <p v-if="suggesting" class="text-xs text-muted-foreground">{{ $t('jobForm.aiWritingHint') }}</p>
                                <p v-else-if="suggestError" class="text-xs text-muted-foreground">{{ $t('jobForm.aiFailed') }}</p>
                                <div v-else-if="suggestions.length" class="grid gap-2">
                                    <p class="text-xs text-muted-foreground">{{ $t('jobForm.aiPick') }}</p>
                                    <button
                                        v-for="(s, i) in suggestions"
                                        :key="i"
                                        type="button"
                                        class="rounded-xl border border-dashed bg-muted/30 p-3 text-left text-sm text-muted-foreground transition hover:border-orange-500/50 hover:bg-muted/60 hover:text-foreground"
                                        @click="useSuggestion(s)"
                                    >
                                        {{ s }}
                                    </button>
                                </div>
                                <InputError :message="form.errors.description" />
                            </div>
                        </section>

                        <section v-for="part in (['basics', 'requirements', 'details'] as const)" :key="part" class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="text-sm font-semibold">{{ $t(`jobForm.steps.${part}`) }}</h3>
                                <button type="button" class="inline-flex items-center gap-1 text-xs font-semibold text-orange-600 transition hover:text-orange-700 dark:text-orange-300" @click="goTo(part)">
                                    <Pencil class="size-3" /> {{ $t('jobForm.edit') }}
                                </button>
                            </div>
                            <dl class="mt-3 grid gap-x-6 gap-y-1.5 text-sm sm:grid-cols-[10rem_1fr]">
                                <template v-for="row in review[part]" :key="row.label">
                                    <dt class="text-muted-foreground">{{ row.label }}</dt>
                                    <dd class="font-medium break-words">{{ row.value }}</dd>
                                </template>
                            </dl>
                        </section>

                        <!-- How karigars reach you -->
                        <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                            <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                                <Phone class="size-4 text-orange-500" /> {{ $t('jobForm.contactQuestion') }}
                            </h2>
                            <div class="grid gap-3 sm:grid-cols-3">
                                <label
                                    v-for="m in contactModes"
                                    :key="m.value"
                                    class="flex cursor-pointer flex-col gap-1 rounded-xl border p-4 transition"
                                    :class="form.contact_mode === m.value ? 'border-orange-500 bg-orange-500/5 ring-2 ring-orange-500/20' : 'hover:border-orange-300'"
                                >
                                    <span class="flex items-center gap-2">
                                        <input v-model="form.contact_mode" type="radio" name="contact_mode" :value="m.value" class="accent-orange-600" />
                                        <span class="text-sm font-semibold">{{ $t(m.label) }}</span>
                                    </span>
                                    <span class="text-xs text-muted-foreground">{{ $t(m.desc) }}</span>
                                </label>
                            </div>
                            <InputError class="mt-2" :message="form.errors.contact_mode" />
                        </section>

                        <!-- The contact person and company: only on a job that takes calls; apply-only shows no contact (as in the app) -->
                        <section v-if="form.contact_mode !== 'apply'" class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                            <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                                <UserRound class="size-4 text-orange-500" /> {{ $t('jobForm.contactPersonTitle') }}
                            </h2>
                            <div class="grid items-start gap-4 sm:grid-cols-2">
                                <div class="grid content-start gap-2">
                                    <Label for="contact_name">{{ $t('jobForm.contactName') }} <span class="text-rose-600">*</span></Label>
                                    <Input id="contact_name" v-model="form.contact_name" maxlength="100" :placeholder="$t('jobForm.contactNamePlaceholder')" />
                                    <InputError :message="form.errors.contact_name" />
                                </div>
                                <div class="grid content-start gap-2">
                                    <Label for="contact_designation">{{ $t('jobForm.contactDesignation') }} <span class="text-rose-600">*</span></Label>
                                    <Input id="contact_designation" v-model="form.contact_designation" maxlength="100" :placeholder="$t('jobForm.contactDesignationPlaceholder')" />
                                    <div class="flex flex-wrap gap-1.5">
                                        <button
                                            v-for="d in DESIGNATIONS"
                                            :key="d"
                                            type="button"
                                            class="rounded-full border px-2.5 py-0.5 text-xs transition"
                                            :class="form.contact_designation === d ? 'border-orange-500 bg-orange-500/10 text-orange-700 dark:text-orange-300' : 'text-muted-foreground hover:border-orange-300'"
                                            @click="form.contact_designation = d"
                                        >
                                            {{ d }}
                                        </button>
                                    </div>
                                    <InputError :message="form.errors.contact_designation" />
                                </div>
                                <div class="grid content-start gap-2">
                                    <Label for="contact_phone">{{ $t('jobForm.phoneWorkersCall') }} <span class="text-rose-600">*</span></Label>
                                    <Input id="contact_phone" v-model="form.contact_phone" type="tel" placeholder="98765 43210" />
                                    <p class="text-xs text-muted-foreground">{{ $t('jobForm.phonePublicHint') }}</p>
                                    <InputError :message="form.errors.contact_phone" />
                                </div>
                                <div class="grid content-start gap-2">
                                    <Label for="contact_company">{{ $t('jobForm.companyName') }} <span class="text-rose-600">*</span></Label>
                                    <Input id="contact_company" v-model="form.contact_company" maxlength="150" :placeholder="$t('jobForm.companyNamePlaceholder')" />
                                    <InputError :message="form.errors.contact_company" />
                                </div>

                                <!-- The email, proved with a 6-digit code -->
                                <div class="grid content-start gap-2 sm:col-span-2">
                                    <Label for="contact_email">{{ $t('jobForm.contactEmail') }} <span class="text-rose-600">*</span></Label>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <Input id="contact_email" v-model="form.contact_email" type="email" maxlength="255" class="max-w-sm" :placeholder="$t('jobForm.contactEmailPlaceholder')" />
                                        <span v-if="emailVerified" class="inline-flex items-center gap-1 text-sm font-semibold text-emerald-700 dark:text-emerald-300">
                                            <BadgeCheck class="size-4" /> {{ $t('jobForm.emailVerified') }}
                                        </span>
                                        <button
                                            v-else-if="!emailCodeSent"
                                            type="button"
                                            :disabled="emailBusy || !form.contact_email.trim()"
                                            class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-sm font-semibold transition hover:bg-muted disabled:opacity-50"
                                            @click="sendEmailCode"
                                        >
                                            <Mail class="size-4 text-orange-500" /> {{ emailBusy ? $t('jobForm.emailSending') : $t('jobForm.emailSendCode') }}
                                        </button>
                                    </div>
                                    <div v-if="emailCodeSent && !emailVerified" class="grid max-w-sm gap-2 rounded-xl border border-dashed p-3">
                                        <p class="text-xs text-muted-foreground">{{ emailNote || $t('jobForm.emailCodeSent', { email: form.contact_email.trim() }) }}</p>
                                        <div class="flex items-center gap-2">
                                            <Input
                                                v-model="emailCode"
                                                inputmode="numeric"
                                                maxlength="6"
                                                class="w-32 tracking-[0.3em]"
                                                placeholder="······"
                                                :aria-label="$t('jobForm.emailCodeLabel')"
                                                @keydown.enter.prevent="verifyEmailCode"
                                            />
                                            <button
                                                type="button"
                                                :disabled="emailBusy"
                                                class="rounded-lg bg-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:opacity-90 disabled:opacity-50"
                                                @click="verifyEmailCode"
                                            >
                                                {{ emailBusy ? $t('jobForm.emailChecking') : $t('jobForm.emailVerify') }}
                                            </button>
                                            <button type="button" :disabled="emailBusy" class="text-xs font-semibold text-orange-600 hover:underline disabled:opacity-50 dark:text-orange-300" @click="sendEmailCode">
                                                {{ $t('jobForm.emailSendAgain') }}
                                            </button>
                                        </div>
                                    </div>
                                    <InputError :message="emailProblem || form.errors.contact_email" />
                                </div>

                                <div class="grid content-start gap-2 sm:col-span-2">
                                    <Label for="contact_address">{{ $t('jobForm.companyAddress') }} <span class="text-rose-600">*</span></Label>
                                    <textarea
                                        id="contact_address"
                                        v-model="form.contact_address"
                                        rows="3"
                                        maxlength="500"
                                        :class="textareaClass"
                                        :placeholder="$t('jobForm.companyAddressPlaceholder')"
                                    />
                                    <button
                                        v-if="savedCompany"
                                        type="button"
                                        class="inline-flex w-fit items-center gap-1.5 text-sm font-semibold text-orange-600 transition hover:text-orange-700 dark:text-orange-300"
                                        @click="fillFromBusinessProfile"
                                    >
                                        <Building2 class="size-4" /> {{ $t('jobForm.fillFromProfile') }}
                                    </button>
                                    <p class="text-xs text-muted-foreground">{{ $t('jobForm.companyAddressHint') }}</p>
                                    <InputError :message="form.errors.contact_address" />
                                </div>
                            </div>
                        </section>

                        <!-- When should they join? -->
                        <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                            <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                                <Flame class="size-4 text-orange-500" /> {{ $t('jobForm.urgencyQuestion') }} <span class="text-rose-600">*</span>
                            </h2>
                            <ChoiceChips v-model="form.hiring_urgency" cards name="hiring_urgency" :options="urgencyOptions" />
                            <InputError class="mt-2" :message="form.errors.hiring_urgency" />
                        </section>

                        <!-- How long it stays live -->
                        <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                            <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                                <Settings2 class="size-4 text-orange-500" /> {{ $t('jobForm.settings') }}
                            </h2>
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div class="grid gap-2">
                                    <Label for="expires_at">{{ $t('jobForm.expiresOn') }}</Label>
                                    <Input id="expires_at" v-model="form.expires_at" type="date" />
                                    <p class="text-xs text-muted-foreground">{{ $t('jobForm.expiresHint') }}</p>
                                    <InputError :message="form.errors.expires_at" />
                                </div>
                                <div v-if="!neverPublished" class="grid content-start gap-2">
                                    <Label for="status">{{ $t('kyc.status') }}</Label>
                                    <select id="status" v-model="form.status" :class="selectClass">
                                        <option value="active">{{ $t('status.active') }}</option>
                                        <option value="closed">{{ $t('status.closed') }}</option>
                                    </select>
                                    <InputError :message="form.errors.status" />
                                </div>
                            </div>
                        </section>

                        <!-- AI help: the employer's own switches, under the admin's -->
                        <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                            <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                                <Bot class="size-4 text-orange-500" /> {{ $t('jobForm.aiTitle') }}
                            </h2>
                            <div class="grid gap-3">
                                <label
                                    v-for="sw in aiSwitches"
                                    :key="sw.key"
                                    class="flex items-start justify-between gap-4 rounded-xl border p-4"
                                    :class="sw.available ? 'cursor-pointer' : 'opacity-60'"
                                >
                                    <span class="grid gap-1">
                                        <span class="text-sm font-semibold">{{ $t(sw.title) }}</span>
                                        <span class="text-xs text-muted-foreground">{{ $t(sw.desc) }}</span>
                                        <span v-if="sw.note" class="text-xs font-medium text-amber-600">{{ $t(sw.note) }}</span>
                                    </span>
                                    <input v-model="form[sw.key]" type="checkbox" :disabled="!sw.available" class="mt-1 size-5 shrink-0 accent-orange-600" />
                                </label>
                                <!-- AI calls are paid for with credits -->
                                <div
                                    v-if="credits?.enabled"
                                    class="flex flex-wrap items-center justify-between gap-2 rounded-xl px-4 py-3 text-xs"
                                    :class="needsRecharge ? 'bg-amber-500/10 text-amber-800 dark:text-amber-200' : 'bg-muted/60 text-muted-foreground'"
                                >
                                    <span>
                                        {{ $t('jobForm.aiCredits', { balance: credits.balance }) }}
                                        <template v-if="needsRecharge"> · {{ $t('jobForm.aiCreditsNeeded', { min: credits.min_for_job }) }}</template>
                                    </span>
                                    <a href="/employer/ai-credits" target="_blank" class="font-semibold text-orange-700 underline-offset-2 hover:underline dark:text-orange-300">
                                        {{ $t('jobForm.aiCreditsRecharge') }}
                                    </a>
                                </div>
                                <InputError :message="form.errors.ai_call_enabled" />
                                <p class="text-xs text-muted-foreground">{{ $t('jobForm.aiPrefsApplied') }}</p>
                            </div>
                        </section>
                    </div>

                    <div class="flex flex-col gap-5 lg:sticky lg:top-20">
                        <MatchingKarigarsPanel :params="matchParams" />
                        <p class="flex items-start gap-2 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-xs text-amber-800 dark:text-amber-200">
                            <TriangleAlert class="mt-0.5 size-4 shrink-0" /> {{ $t('jobForm.noPaymentWarning') }}
                        </p>
                        <p v-if="neverPublished" class="text-xs text-muted-foreground">{{ $t('jobForm.draftHint') }}</p>
                    </div>
                </div>
            </template>

            <!-- The bar that moves between steps, and saves -->
            <div class="sticky bottom-0 z-20 -mx-4 border-t bg-background/95 px-4 py-3 backdrop-blur md:-mx-6 md:px-6 lg:mx-0 lg:rounded-2xl lg:border">
                <div class="flex flex-wrap items-center gap-2">
                    <div class="mr-auto min-w-0">
                        <p class="text-sm font-semibold">{{ $t(`jobForm.steps.${step}`) }}</p>
                        <p class="text-xs text-muted-foreground">{{ $t('jobForm.stepOf', { n: stepIndex + 1, total: STEPS.length }) }}</p>
                    </div>
                    <button
                        v-if="stepIndex > 0"
                        type="button"
                        class="inline-flex items-center gap-1 rounded-xl px-3 py-2.5 text-sm font-medium text-muted-foreground transition hover:text-foreground"
                        @click="back"
                    >
                        <ArrowLeft class="size-4" /> {{ $t('jobForm.back') }}
                    </button>
                    <button
                        v-if="neverPublished"
                        type="button"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-sm font-semibold transition hover:bg-muted active:scale-95 disabled:opacity-50"
                        @click="submitAs('draft')"
                    >
                        {{ $t('jobForm.saveDraft') }}
                    </button>
                    <button
                        v-else
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-sm font-semibold transition active:scale-95 disabled:opacity-50"
                        :class="step === 'review' ? 'bg-primary text-white shadow-lg shadow-orange-600/25 hover:opacity-90' : 'border hover:bg-muted'"
                    >
                        {{ $t('jobForm.saveChanges') }}
                    </button>
                    <button
                        v-if="step !== 'review'"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white shadow-lg shadow-orange-600/25 transition hover:opacity-90 active:scale-95"
                        @click="next"
                    >
                        {{ $t('jobForm.next') }} <ArrowRight class="size-4" />
                    </button>
                    <button
                        v-else-if="neverPublished"
                        type="button"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-6 py-2.5 text-sm font-semibold text-white shadow-lg shadow-orange-600/25 transition hover:opacity-90 active:scale-95 disabled:opacity-50"
                        @click="submitAs('active')"
                    >
                        {{ $t('jobForm.postBtn') }}
                    </button>
                </div>
            </div>
        </form>
    </div>
</template>
