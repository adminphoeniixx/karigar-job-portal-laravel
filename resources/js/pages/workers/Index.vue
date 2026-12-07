<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowUpDown, KeyRound, Lock, Mail, MapPin, Phone, RotateCcw, Search, SlidersHorizontal, Star, ThumbsDown, UserRound, Users } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import WorkerDatabaseTabs from '@/components/WorkerDatabaseTabs.vue';
import { citiesFor, indianStates } from '@/data/indianLocations';
import { commonSkills } from '@/data/skills';
import { wageText } from '@/lib/utils';

interface Worker {
    id: number;
    user_id: number;
    name: string | null;
    avatar_url: string | null;
    bio: string | null;
    skills: string[];
    city: string | null;
    state: string | null;
    experience_years: number | null;
    expected_wage: string | null;
    wage_type: string | null;
    rating: number;
    // "Sanganer, Jaipur", and "1.5 km" (exact) or "~4 km" (only the city known).
    location_label: string | null;
    distance_label: string | null;
    distance_approx: boolean;
    // Other employers who unlocked this karigar's number.
    unlocked_by_count: number;
    rejected: boolean;
    phone: string | null;
    email: string | null;
    locked: boolean;
    can_unlock: boolean;
}

type Option = { key: string; label: string };
type Filters = {
    q?: string;
    state?: string;
    city?: string;
    skill?: string;
    match_job?: string;
    rejected?: string | boolean;
    sort?: string;
    skills?: string[];
    radius_km?: string | number;
    experience_min?: string | number;
    experience_max?: string | number;
    wage_type?: string;
    wage_min?: string | number;
    wage_max?: string | number;
    languages?: string[];
    english_level?: string;
    gender?: string;
    age_min?: string | number;
    age_max?: string | number;
    education?: string;
    certificate?: string | boolean;
    resources?: string[];
    shifts?: string[];
    verified?: string | boolean;
    available?: string | boolean;
};

const props = defineProps<{
    workers: { data: Worker[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: Filters;
    access: { quota: number; accessible: number; total: number; has_plan: boolean };
    unlocks: { used: number; limit: number; remaining: number | null };
    contactCounts: { database_total: number; applicants_total: number };
    rejectedCount: number;
    // "Matching skills" choices: the employer's live jobs with a craft.
    matchJobs: { id: number; title: string; category: string }[];
    // The filter panel's choices (QA 7 Dec 2026).
    options: {
        wage_types: Option[];
        english_levels: Option[];
        resources: Option[];
        shifts: Option[];
        sorts: Option[];
        education_levels: string[];
        languages: string[];
        states: string[];
    };
    originLabel: string | null;
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Karigar Database', href: '/employer/workers' }] } });

const str = (v: unknown) => (v === undefined || v === null ? '' : String(v));
const yes = (v: unknown) => v === true || v === '1' || v === 1 || v === 'true';
const list = (v: unknown) => (Array.isArray(v) ? v.map(String) : []);

// Ranges the panel offers, as min-max ("10-" = 10 and up).
const experienceRanges: Record<string, string> = { '0-1': 'Fresher – 1 year', '1-3': '1 – 3 years', '3-5': '3 – 5 years', '5-10': '5 – 10 years', '10-': '10+ years' };
const ageRanges: Record<string, string> = { '18-25': '18 – 25 years', '25-35': '25 – 35 years', '35-45': '35 – 45 years', '45-': '45+ years' };
const rangeOf = (min: unknown, max: unknown) => (str(min) === '' && str(max) === '' ? '' : `${str(min)}-${str(max)}`);

const form = reactive({
    q: str(props.filters.q),
    city: str(props.filters.city),
    state: str(props.filters.state),
    skill: str(props.filters.skill),
    // "Matching skills": '' (any), 'all' (every live job) or a job id.
    match_job: str(props.filters.match_job),
    // The "Rejected" tab.
    rejected: yes(props.filters.rejected) ? '1' : '',
    sort: str(props.filters.sort) || 'best_match',
    skills: list(props.filters.skills),
    radius_km: str(props.filters.radius_km),
    experience: rangeOf(props.filters.experience_min, props.filters.experience_max),
    wage_type: str(props.filters.wage_type),
    wage_min: str(props.filters.wage_min),
    wage_max: str(props.filters.wage_max),
    languages: list(props.filters.languages),
    english_level: str(props.filters.english_level),
    gender: str(props.filters.gender),
    age: rangeOf(props.filters.age_min, props.filters.age_max),
    education: str(props.filters.education),
    certificate: yes(props.filters.certificate),
    resources: list(props.filters.resources),
    shifts: list(props.filters.shifts),
    verified: yes(props.filters.verified),
    available: yes(props.filters.available),
});

const cities = computed(() => citiesFor(form.state));

// How many panel filters are on, for the "Filters (3)" button.
const panelCount = computed(
    () =>
        [form.radius_km, form.experience, form.wage_min || form.wage_max, form.english_level, form.gender, form.age, form.education].filter(Boolean).length +
        [form.certificate, form.verified, form.available].filter(Boolean).length +
        form.skills.length +
        form.languages.length +
        form.resources.length +
        form.shifts.length,
);
const panelOpen = ref(panelCount.value > 0);

const params = () => {
    const [expMin, expMax] = form.experience ? form.experience.split('-') : ['', ''];
    const [ageMin, ageMax] = form.age ? form.age.split('-') : ['', ''];
    const out: Record<string, unknown> = {
        q: form.q,
        state: form.state,
        city: form.city,
        skill: form.skill,
        match_job: form.match_job,
        rejected: form.rejected,
        sort: form.sort === 'best_match' ? '' : form.sort,
        skills: form.skills,
        radius_km: form.radius_km,
        experience_min: expMin,
        experience_max: expMax,
        wage_type: form.wage_min || form.wage_max ? form.wage_type : '',
        wage_min: form.wage_min,
        wage_max: form.wage_max,
        languages: form.languages,
        english_level: form.english_level,
        gender: form.gender,
        age_min: ageMin,
        age_max: ageMax,
        education: form.education,
        certificate: form.certificate ? '1' : '',
        resources: form.resources,
        shifts: form.shifts,
        verified: form.verified ? '1' : '',
        available: form.available ? '1' : '',
    };

    return Object.fromEntries(Object.entries(out).filter(([, v]) => (Array.isArray(v) ? v.length > 0 : v !== '' && v !== undefined)));
};

const submit = () => {
    router.get('/employer/workers', params() as Record<string, string>, { preserveState: true, preserveScroll: true, replace: true });
};

const resetPanel = () => {
    Object.assign(form, {
        skills: [],
        radius_km: '',
        experience: '',
        wage_type: '',
        wage_min: '',
        wage_max: '',
        languages: [],
        english_level: '',
        gender: '',
        age: '',
        education: '',
        certificate: false,
        resources: [],
        shifts: [],
        verified: false,
        available: false,
    });
    submit();
};

const toggle = (arr: string[], value: string) => {
    const i = arr.indexOf(value);
    if (i === -1) arr.push(value);
    else arr.splice(i, 1);
};

// Reset city when the state changes to something that doesn't contain it,
// and refresh results as soon as a dropdown changes.
watch(() => form.state, () => {
    if (form.city && !cities.value.includes(form.city)) form.city = '';
    submit();
});
watch(() => form.city, submit);
watch(() => form.match_job, submit);
watch(() => form.sort, submit);

const go = (url: string | null) => {
    if (url) router.get(url, {}, { preserveState: true, preserveScroll: true });
};

const num = (n: number) => n.toLocaleString('en-IN');

// Unlocks left on the plans; null = the plan does not meter them.
const unlocksLeft = computed(() => props.unlocks.remaining);

const unlocking = ref<number | null>(null);
const unlock = (w: Worker) => {
    unlocking.value = w.id;
    router.post(`/employer/workers/${w.id}/unlock`, {}, { preserveScroll: true, onFinish: () => (unlocking.value = null) });
};

// Not interested: free, no unlock spent; the karigar leaves the list.
const rejecting = ref<number | null>(null);
const reject = (w: Worker) => {
    rejecting.value = w.id;
    router.post(`/employer/workers/${w.id}/reject`, {}, { preserveScroll: true, onFinish: () => (rejecting.value = null) });
};
const restore = (w: Worker) => {
    rejecting.value = w.id;
    router.delete(`/employer/workers/${w.id}/reject`, { preserveScroll: true, onFinish: () => (rejecting.value = null) });
};

const showTab = (rejected: boolean) => {
    form.rejected = rejected ? '1' : '';
    submit();
};

const unlockedByText = (n: number) => `${n} HR${n === 1 ? '' : 's'} unlocked this karigar`;
</script>

<template>
    <Head title="Karigar Database" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader :icon="UserRound" title="Karigar Database" description="Browse karigar contacts and call them directly to hire" />

        <WorkerDatabaseTabs active="find" :counts="contactCounts" />

        <!-- Access banner -->
        <div v-if="!access.has_plan" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-400/40 bg-amber-500/10 p-4 text-sm text-amber-700 dark:text-amber-300">
            <span class="inline-flex items-center gap-2"><Lock class="size-4 shrink-0" /> Buy a database plan to unlock karigar contact numbers.</span>
            <Link href="/subscription#database" class="shrink-0 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white">Buy Database</Link>
        </div>
        <div v-else class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-orange-500/5 px-5 py-4 text-sm">
            <span>
                Your plan gives access to <strong>{{ num(access.quota) }}</strong> karigar contacts.
                <span v-if="unlocksLeft !== null"><strong>{{ num(unlocksLeft) }}</strong> contact unlocks left.</span>
                <span v-else>Unlimited contact unlocks.</span>{{ ' ' }}<span class="text-muted-foreground">Unlocking a karigar shows their number and uses one unlock. Applicants’ numbers are always free.</span>
            </span>
            <Link href="/subscription#database" class="shrink-0 text-xs font-semibold text-orange-600 hover:underline dark:text-orange-400">Need more? Upgrade →</Link>
        </div>

        <form class="grid gap-3 rounded-2xl border bg-card p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-6" @submit.prevent="submit">
            <div class="relative lg:col-span-2">
                <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                <input v-model="form.q" placeholder="Skill, name…" class="w-full rounded-xl border bg-background py-2.5 pl-9 pr-3 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40" />
            </div>
            <input v-model="form.skill" list="worker-skill-options" placeholder="Skill" class="rounded-xl border bg-background px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40" />
            <datalist id="worker-skill-options">
                <option v-for="sk in commonSkills" :key="sk" :value="sk" />
            </datalist>
            <select
                v-model="form.match_job"
                :title="matchJobs.length ? 'Karigars with this craft, or who applied to a similar job.' : 'Post a job to see karigars matching its skills.'"
                class="rounded-xl border bg-background px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"
            >
                <option value="">Matching skills: Any</option>
                <option v-if="matchJobs.length" value="all">Skills of all my live jobs</option>
                <option v-for="j in matchJobs" :key="j.id" :value="String(j.id)">{{ j.title }} · {{ j.category }}</option>
            </select>
            <select v-model="form.state" class="rounded-xl border bg-background px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40">
                <option value="">All states</option>
                <option v-for="st in indianStates" :key="st" :value="st">{{ st }}</option>
            </select>
            <div class="flex gap-2">
                <select v-model="form.city" :disabled="!form.state" class="w-full rounded-xl border bg-background px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40 disabled:opacity-50">
                    <option value="">{{ form.state ? 'All cities' : 'Select state first' }}</option>
                    <option v-for="c in cities" :key="c" :value="c">{{ c }}</option>
                </select>
                <button type="submit" class="shrink-0 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white">Go</button>
            </div>
        </form>

        <!-- Sort + more filters (QA 7 Dec 2026) -->
        <div class="flex flex-wrap items-center gap-2">
            <label class="inline-flex items-center gap-2 rounded-xl border bg-card px-3 py-2 text-sm shadow-sm">
                <ArrowUpDown class="size-4 text-muted-foreground" />
                <span class="sr-only">Sort by</span>
                <select v-model="form.sort" class="bg-transparent text-sm focus:outline-none" aria-label="Sort by">
                    <option v-for="o in options.sorts" :key="o.key" :value="o.key">{{ o.label }}</option>
                </select>
            </label>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-xl border px-3 py-2 text-sm font-medium shadow-sm transition"
                :class="panelOpen || panelCount ? 'border-primary text-primary' : 'bg-card hover:bg-muted'"
                @click="panelOpen = !panelOpen"
            >
                <SlidersHorizontal class="size-4" /> Filters<span v-if="panelCount"> ({{ panelCount }})</span>
            </button>
            <span v-if="originLabel" class="text-xs text-muted-foreground">Distances from your job: {{ originLabel }}</span>
        </div>

        <form v-if="panelOpen" class="grid gap-4 rounded-2xl border bg-card p-4 text-sm shadow-sm md:grid-cols-2 lg:grid-cols-3" @submit.prevent="submit">
            <div class="md:col-span-2 lg:col-span-3">
                <div class="mb-1.5 font-medium">Skills</div>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="sk in commonSkills"
                        :key="sk"
                        type="button"
                        class="rounded-full border px-3 py-1 text-xs transition"
                        :class="form.skills.includes(sk) ? 'border-primary bg-primary text-white' : 'hover:bg-muted'"
                        @click="toggle(form.skills, sk)"
                    >
                        {{ sk }}
                    </button>
                </div>
            </div>
            <label class="flex flex-col gap-1.5">
                <span class="font-medium">Distance from site</span>
                <select v-model="form.radius_km" class="rounded-xl border bg-background px-3 py-2">
                    <option value="">Any distance</option>
                    <option v-for="km in [3, 5, 10, 25, 50]" :key="km" :value="String(km)">Within {{ km }} km</option>
                </select>
            </label>
            <label class="flex flex-col gap-1.5">
                <span class="font-medium">Experience</span>
                <select v-model="form.experience" class="rounded-xl border bg-background px-3 py-2">
                    <option value="">Any</option>
                    <option v-for="(label, key) in experienceRanges" :key="key" :value="key">{{ label }}</option>
                </select>
            </label>
            <div class="flex flex-col gap-1.5">
                <span class="font-medium">Salary</span>
                <select v-model="form.wage_type" class="rounded-xl border bg-background px-3 py-2">
                    <option value="">Any pay mode (range per month)</option>
                    <option v-for="o in options.wage_types" :key="o.key" :value="o.key">{{ o.label }}</option>
                </select>
                <div class="flex gap-2">
                    <input v-model="form.wage_min" type="number" min="0" placeholder="Min ₹" class="w-full rounded-xl border bg-background px-3 py-2" />
                    <input v-model="form.wage_max" type="number" min="0" placeholder="Max ₹" class="w-full rounded-xl border bg-background px-3 py-2" />
                </div>
            </div>
            <label class="flex flex-col gap-1.5">
                <span class="font-medium">English comfort</span>
                <select v-model="form.english_level" class="rounded-xl border bg-background px-3 py-2">
                    <option value="">Any</option>
                    <option v-for="o in options.english_levels" :key="o.key" :value="o.key">{{ o.label }} or better</option>
                </select>
            </label>
            <label class="flex flex-col gap-1.5">
                <span class="font-medium">Gender</span>
                <select v-model="form.gender" class="rounded-xl border bg-background px-3 py-2">
                    <option value="">Any</option>
                    <option value="male">Male</option>
                    <option value="female">Female</option>
                </select>
            </label>
            <label class="flex flex-col gap-1.5">
                <span class="font-medium">Age</span>
                <select v-model="form.age" class="rounded-xl border bg-background px-3 py-2">
                    <option value="">Any</option>
                    <option v-for="(label, key) in ageRanges" :key="key" :value="key">{{ label }}</option>
                </select>
            </label>
            <label class="flex flex-col gap-1.5">
                <span class="font-medium">Education</span>
                <select v-model="form.education" class="rounded-xl border bg-background px-3 py-2">
                    <option value="">Any</option>
                    <option v-for="e in options.education_levels" :key="e" :value="e">{{ e }} or above</option>
                </select>
            </label>
            <div class="flex flex-col justify-end gap-2">
                <label class="inline-flex items-center gap-2"><input v-model="form.certificate" type="checkbox" class="rounded" /> Has a skill certificate</label>
                <label class="inline-flex items-center gap-2"><input v-model="form.verified" type="checkbox" class="rounded" /> Only KYC-verified</label>
                <label class="inline-flex items-center gap-2"><input v-model="form.available" type="checkbox" class="rounded" /> Available now</label>
            </div>
            <div class="md:col-span-2 lg:col-span-3">
                <div class="mb-1.5 font-medium">Known languages</div>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="l in options.languages"
                        :key="l"
                        type="button"
                        class="rounded-full border px-3 py-1 text-xs transition"
                        :class="form.languages.includes(l) ? 'border-primary bg-primary text-white' : 'hover:bg-muted'"
                        @click="toggle(form.languages, l)"
                    >
                        {{ l }}
                    </button>
                </div>
            </div>
            <div class="md:col-span-2 lg:col-span-3">
                <div class="mb-1.5 font-medium">Documents &amp; resources <span class="font-normal text-muted-foreground">(has every one picked)</span></div>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="o in options.resources"
                        :key="o.key"
                        type="button"
                        class="rounded-full border px-3 py-1 text-xs transition"
                        :class="form.resources.includes(o.key) ? 'border-primary bg-primary text-white' : 'hover:bg-muted'"
                        @click="toggle(form.resources, o.key)"
                    >
                        {{ o.label }}
                    </button>
                </div>
            </div>
            <div class="md:col-span-2 lg:col-span-3">
                <div class="mb-1.5 font-medium">Shift preference</div>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="o in options.shifts"
                        :key="o.key"
                        type="button"
                        class="rounded-full border px-3 py-1 text-xs transition"
                        :class="form.shifts.includes(o.key) ? 'border-primary bg-primary text-white' : 'hover:bg-muted'"
                        @click="toggle(form.shifts, o.key)"
                    >
                        {{ o.label }}
                    </button>
                </div>
            </div>
            <div class="flex gap-2 md:col-span-2 lg:col-span-3">
                <button type="submit" class="rounded-xl bg-primary px-5 py-2 text-sm font-semibold text-white">Apply filters</button>
                <button type="button" class="rounded-xl border px-5 py-2 text-sm font-medium hover:bg-muted" @click="resetPanel">Reset</button>
            </div>
        </form>

        <!-- All / Rejected -->
        <div class="flex items-center gap-2 text-sm">
            <button
                type="button"
                class="rounded-full border px-4 py-1.5 font-medium transition"
                :class="!form.rejected ? 'border-primary bg-primary text-white' : 'hover:bg-muted'"
                @click="showTab(false)"
            >
                All karigars
            </button>
            <button
                type="button"
                class="rounded-full border px-4 py-1.5 font-medium transition"
                :class="form.rejected ? 'border-primary bg-primary text-white' : 'hover:bg-muted'"
                @click="showTab(true)"
            >
                Rejected ({{ rejectedCount }})
            </button>
            <span v-if="!form.rejected" class="text-xs text-muted-foreground">Rejecting is free and doesn't use an unlock.</span>
        </div>

        <div v-if="workers.data.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div
                v-for="w in workers.data"
                :key="w.id"
                class="relative flex flex-col rounded-2xl border bg-card p-5 shadow-sm transition hover:shadow-md"
            >
                <div class="flex items-center gap-3">
                    <img v-if="w.avatar_url" :src="w.avatar_url" alt="" class="size-12 rounded-full object-cover" />
                    <div v-else class="flex size-12 items-center justify-center rounded-full bg-primary text-white"><UserRound class="size-6" /></div>
                    <div class="min-w-0">
                        <div class="font-semibold">{{ w.name }}</div>
                        <div class="inline-flex items-center gap-1 text-xs text-muted-foreground">
                            <MapPin class="size-3 shrink-0" />
                            <span
                                v-if="w.distance_label"
                                class="font-semibold text-foreground"
                                :title="w.distance_approx ? 'Approximate: the karigar has not set their area yet' : undefined"
                            >{{ w.distance_label }} ·</span>
                            {{ w.location_label || [w.city, w.state].filter(Boolean).join(', ') || '—' }}
                        </div>
                    </div>
                    <span v-if="w.rating > 0" class="ml-auto inline-flex items-center gap-0.5 text-sm text-amber-500"><Star class="size-3.5" fill="currentColor" /> {{ w.rating }}</span>
                </div>
                <p v-if="w.bio" class="mt-3 line-clamp-2 text-sm text-muted-foreground">{{ w.bio }}</p>
                <div v-if="w.skills.length" class="mt-3 flex flex-wrap gap-1.5">
                    <span v-for="s in w.skills.slice(0, 4)" :key="s" class="rounded-md bg-muted px-1.5 py-0.5 text-xs font-medium text-muted-foreground">{{ s }}</span>
                </div>
                <div class="mt-3 flex items-center justify-between text-xs text-muted-foreground">
                    <span v-if="w.experience_years != null">{{ w.experience_years }} yrs exp</span>
                    <span v-if="w.expected_wage" class="font-medium text-foreground">{{ wageText(w.expected_wage, null, w.wage_type) }}</span>
                </div>
                <div v-if="w.unlocked_by_count > 0" class="mt-2 inline-flex items-center gap-1 text-xs text-muted-foreground">
                    <Users class="size-3.5" /> {{ unlockedByText(w.unlocked_by_count) }}
                </div>

                <!-- Contact / actions -->
                <div class="mt-4 flex items-center gap-2 border-t pt-4">
                    <template v-if="!w.locked && w.phone">
                        <a
                            :href="`tel:${w.phone}`"
                            class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-primary px-3 py-2 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95"
                        >
                            <Phone class="size-4" /> {{ w.phone }}
                        </a>
                        <a v-if="w.email" :href="`mailto:${w.email}`" class="inline-flex items-center justify-center rounded-xl border px-3 py-2 text-muted-foreground transition hover:bg-muted" title="Email">
                            <Mail class="size-4" />
                        </a>
                    </template>
                    <template v-else-if="!w.locked">
                        <span class="flex-1 text-center text-xs text-muted-foreground">No phone on file</span>
                    </template>
                    <template v-else-if="w.can_unlock">
                        <button
                            type="button"
                            :disabled="unlocking === w.id"
                            class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-primary px-3 py-2 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95 disabled:opacity-60"
                            @click="unlock(w)"
                        >
                            <KeyRound class="size-4" /> Unlock contact
                        </button>
                    </template>
                    <template v-else>
                        <span class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-muted px-3 py-2 text-xs font-medium text-muted-foreground">
                            <Lock class="size-3.5" /> {{ access.has_plan ? 'Beyond your quota' : 'Locked' }}
                        </span>
                    </template>
                    <Link :href="`/employer/workers/${w.id}`" class="inline-flex items-center justify-center rounded-xl border px-3 py-2 text-xs font-medium text-muted-foreground transition hover:bg-muted">View</Link>
                    <button
                        v-if="w.rejected"
                        type="button"
                        :disabled="rejecting === w.id"
                        class="inline-flex items-center justify-center gap-1 rounded-xl border px-3 py-2 text-xs font-medium text-muted-foreground transition hover:bg-muted disabled:opacity-60"
                        title="Bring back into your search"
                        @click="restore(w)"
                    >
                        <RotateCcw class="size-3.5" /> Undo
                    </button>
                    <button
                        v-else
                        type="button"
                        :disabled="rejecting === w.id"
                        class="inline-flex items-center justify-center rounded-xl border px-3 py-2 text-muted-foreground transition hover:border-rose-500/40 hover:bg-rose-500/10 hover:text-rose-600 disabled:opacity-60"
                        title="Not interested: hide this karigar (free, no unlock used)"
                        aria-label="Reject"
                        @click="reject(w)"
                    >
                        <ThumbsDown class="size-4" />
                    </button>
                </div>
            </div>
        </div>

        <div v-else class="rounded-2xl border bg-card px-5 py-16 text-center shadow-sm">
            <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-muted text-muted-foreground"><UserRound class="size-7" /></div>
            <p class="mt-4 font-medium">{{ form.rejected ? 'No rejected karigars' : 'No karigars found' }}</p>
            <p class="mt-1 text-sm text-muted-foreground">
                {{ form.rejected ? 'Karigars you reject from the list show up here, and you can bring them back.' : 'Try a different skill or location.' }}
            </p>
        </div>

        <!-- Pagination -->
        <div v-if="workers.data.length && workers.links.length > 3" class="flex flex-wrap items-center justify-center gap-1">
            <button
                v-for="link in workers.links"
                :key="link.label"
                :disabled="!link.url"
                class="min-w-9 rounded-lg border px-3 py-1.5 text-sm transition disabled:opacity-40"
                :class="link.active ? 'border-orange-500 bg-orange-500/10 font-semibold text-orange-600 dark:text-orange-300' : 'hover:bg-muted'"
                @click="go(link.url)"
                v-html="link.label"
            />
        </div>
    </div>
</template>
