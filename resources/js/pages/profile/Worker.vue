<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Camera, FileText, IndianRupee, LocateFixed, MapPin, Sparkles, UserRound } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import CitySelect from '@/components/CitySelect.vue';
import InputError from '@/components/InputError.vue';
import JobMap from '@/components/JobMap.vue';
import NearbyAreas from '@/components/NearbyAreas.vue';
import PageHeader from '@/components/PageHeader.vue';
import ResumeUpload, { type Resume } from '@/components/ResumeUpload.vue';
import SkillTagInput from '@/components/SkillTagInput.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { findPlaceAt, useAreas } from '@/composables/useAreas';
import { useMapPin } from '@/composables/useMapPin';
import { citiesFor, indianStates } from '@/data/indianLocations';
import { showFormErrors } from '@/lib/formErrors';
import { plainNumber } from '@/lib/utils';

interface WorkerProfile {
    phone: string | null;
    gender: string | null;
    education: string | null;
    spoken_languages: string[] | null;
    travel_radius_km: number | null;
    skills: string[] | null;
    experience_years: number | null;
    bio: string | null;
    expected_wage: string | null;
    wage_type: string | null;
    city: string | null;
    area: string | null;
    state: string | null;
    latitude: string | null;
    longitude: string | null;
    location_source: 'gps' | 'area' | 'city' | null;
    available: boolean;
    screening_calls_opted_out: boolean;
    payout_upi: string | null;
    avatar_url: string | null;
    birth_date: string | null;
    english_level: string | null;
    skill_certificate: string | null;
    resources: string[] | null;
    shift_preferences: string[] | null;
}

type Option = { key: string; label: string };

const props = defineProps<{
    profile: WorkerProfile;
    email: string | null;
    name: string;
    resume: Resume | null;
    options: { category_skills: Record<string, string[]>; spoken_languages: string[]; education_levels: string[]; wage_types: Option[]; english_levels: Option[]; resources: Option[]; shifts: Option[] };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'My Profile', href: '/worker/profile' }],
    },
});

const { t } = useI18n();

const preview = ref<string | null>(props.profile.avatar_url);

const form = useForm<{
    name: string;
    gender: string;
    education: string;
    spoken_languages: string[];
    travel_radius_km: number;
    email: string;
    phone: string;
    skills: string[];
    experience_years: number | string;
    bio: string;
    expected_wage: number | string;
    wage_type: string;
    city: string;
    area: string;
    state: string;
    latitude: number | string;
    longitude: number | string;
    // Where a moved pin came from: 'city' (centred on the city) or 'gps'
    // (placed by hand / the browser's position) or 'area' (the area picked). Empty when it didn't move.
    location_source: '' | 'gps' | 'area' | 'city';
    available: boolean;
    screening_calls_opted_out: boolean;
    payout_upi: string;
    avatar: File | null;
    birth_date: string;
    english_level: string;
    skill_certificate: string;
    resources: string[];
    shift_preferences: string[];
}>({
    name: props.name,
    gender: props.profile.gender ?? '',
    education: props.profile.education ?? '',
    spoken_languages: [...(props.profile.spoken_languages ?? [])],
    travel_radius_km: props.profile.travel_radius_km ?? 15,
    email: props.email ?? '',
    phone: props.profile.phone ?? '',
    skills: props.profile.skills ?? [],
    experience_years: props.profile.experience_years ?? '',
    bio: props.profile.bio ?? '',
    expected_wage: plainNumber(props.profile.expected_wage),
    // A month's salary, a day's wage (dihadi) or a per-piece rate (QA 7 Dec 2026).
    wage_type: ['monthly', 'daily', 'piece'].includes(props.profile.wage_type ?? '') ? (props.profile.wage_type as string) : 'monthly',
    city: props.profile.city ?? '',
    area: props.profile.area ?? '',
    state: props.profile.state ?? '',
    latitude: props.profile.latitude ?? '',
    longitude: props.profile.longitude ?? '',
    location_source: '',
    available: props.profile.available ?? true,
    screening_calls_opted_out: props.profile.screening_calls_opted_out ?? false,
    payout_upi: props.profile.payout_upi ?? '',
    avatar: null,
    birth_date: props.profile.birth_date?.slice(0, 10) ?? '',
    english_level: props.profile.english_level ?? '',
    skill_certificate: props.profile.skill_certificate ?? '',
    resources: props.profile.resources ?? [],
    shift_preferences: props.profile.shift_preferences ?? [],
});

// "ITI / Diploma" → "itidiploma": a safe translation key.
const eduKey = (e: string) => e.replace(/[^a-z0-9]/gi, '').toLowerCase();

const toggle = (arr: string[], value: string) => {
    const i = arr.indexOf(value);
    if (i === -1) arr.push(value);
    else arr.splice(i, 1);
};

// The oldest and youngest birth dates the server takes (14 to 80 years).
const today = new Date();
const isoDate = (d: Date) => d.toISOString().slice(0, 10);
const birthMax = isoDate(new Date(today.getFullYear() - 14, today.getMonth(), today.getDate()));
const birthMin = isoDate(new Date(today.getFullYear() - 81, today.getMonth(), today.getDate() + 1));

const selectClass =
    'flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-500/20';
const textareaClass =
    'flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-500/20';

const initial = computed(() => (form.name || props.name || 'K').trim().charAt(0).toUpperCase());

const onAvatar = (e: Event) => {
    const file = (e.target as HTMLInputElement).files?.[0] ?? null;
    form.avatar = file;
    if (file) preview.value = URL.createObjectURL(file);
};

const cities = computed(() => citiesFor(form.state));
// Filled in from the phone's position: the watcher below must not empty it.
let filling = false;
watch(() => [form.state, form.city], (now, before) => {
    if (filling) return;
    if (before[1] && (now[0] !== before[0] || now[1] !== before[1])) form.area = '';
    if (form.city && !cities.value.includes(form.city)) form.city = '';
});

// ── Map (replaces manual lat/long inputs) ───────────────────────────
// A new city puts the pin on its centre (employers see an approximate
// distance); a dragged pin or the karigar's own position is exact.
const {
    lat: mapLat,
    lng: mapLng,
    source: pinSource,
    locating,
    moveByHand,
    placeAtArea,
    reset: holdPin,
} = useMapPin({
    lat: form.latitude ? Number(form.latitude) : null,
    lng: form.longitude ? Number(form.longitude) : null,
    place: () => ({ city: form.city, state: form.state }),
    onChange: (lat, lng, source) => {
        form.latitude = String(lat);
        form.longitude = String(lng);
        form.location_source = source === 'manual' ? 'gps' : 'city';
    },
});

const {
    loading: areasLoading,
    names: areaChoices,
    notes: areaNotes,
    closest: closestAreas,
    find: findArea,
} = useAreas({
    place: () => ({ state: form.state, city: form.city }),
    chosen: () => form.area,
    near: () => (pinSource.value === 'manual' && mapLat.value !== null && mapLng.value !== null ? { lat: mapLat.value, lng: mapLng.value } : null),
});
watch(() => form.area, (name) => {
    const area = findArea(name);
    if (area?.latitude != null && area?.longitude != null) {
        placeAtArea(Number(area.latitude), Number(area.longitude));
        form.location_source = 'area';
    }
});

// ── Skills that belong to the karigar's own work ────────────────────
const categorySkills = computed(() => props.options.category_skills);
const workSkills = computed(() => {
    const own = form.skills.flatMap((skill) => categorySkills.value[skill] ?? []);
    return [...new Set(own)].filter((skill) => !form.skills.includes(skill));
});
const skillSuggestions = computed(() => [...new Set([...workSkills.value, ...Object.keys(categorySkills.value)])]);

// The browser's own position: the karigar's real pin, with the state, city and area at it.
const findingMe = ref(false);
const useMyLocation = () => {
    if (!navigator.geolocation) return;
    findingMe.value = true;
    navigator.geolocation.getCurrentPosition(
        async (pos) => {
            const { latitude, longitude } = pos.coords;
            const place = await findPlaceAt(latitude, longitude);
            holdPin(latitude, longitude);
            moveByHand(latitude, longitude);
            filling = true;
            if (place?.state) {
                form.state = place.state;
                form.city = place.city ?? '';
            } else {
                form.setError('state', t('jobForm.placeNotNamed'));
            }
            form.area = place?.area ?? '';
            findingMe.value = false;
            await nextTick();
            filling = false;
        },
        () => (findingMe.value = false),
        { enableHighAccuracy: true, timeout: 10000 },
    );
};

// File uploads don't survive a real PATCH, so spoof it over POST.
const submit = () => {
    // An empty list can't travel in a multipart form: send '' so the server
    // clears it (it arrives as null).
    form.transform((data) => ({
        ...data,
        skills: data.skills.length ? data.skills : '',
        resources: data.resources.length ? data.resources : '',
        spoken_languages: data.spoken_languages.length ? data.spoken_languages : '',
        shift_preferences: data.shift_preferences.length ? data.shift_preferences : '',
        _method: 'patch',
    })).post('/worker/profile', { preserveScroll: true, onError: showFormErrors });
};

</script>

<template>
    <Head title="My Profile" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader :icon="UserRound" :title="$t('profile.workerTitle')" :description="$t('profile.workerSubtitle')" />

        <form class="grid items-start gap-5 lg:grid-cols-2" @submit.prevent="submit">
            <div class="flex flex-col gap-5">
                <!-- Avatar + basics -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <div class="flex flex-col items-center gap-4 sm:flex-row sm:items-start">
                        <div class="relative">
                            <div class="flex size-24 items-center justify-center overflow-hidden rounded-2xl bg-primary text-3xl font-bold text-white shadow-lg shadow-orange-500/25">
                                <img v-if="preview" :src="preview" alt="Avatar" class="size-full object-cover" @error="preview = null" />
                                <span v-else>{{ initial }}</span>
                            </div>
                            <label class="absolute -bottom-2 -right-2 flex size-9 cursor-pointer items-center justify-center rounded-full border-2 border-background bg-orange-500 text-white shadow-md transition hover:bg-orange-600">
                                <Camera class="size-4" />
                                <input type="file" accept="image/*" class="hidden" @change="onAvatar" />
                            </label>
                        </div>
                        <div class="flex-1 space-y-4">
                            <!-- Name and gender, as in the app's Edit Profile (QA 17 Dec 2026) -->
                            <div class="grid gap-2">
                                <Label for="worker_name">{{ $t('workerSetup.name') }} <span class="text-rose-600">*</span></Label>
                                <Input id="worker_name" v-model="form.name" maxlength="100" :placeholder="$t('workerSetup.namePlaceholder')" />
                                <InputError :message="form.errors.name" />
                            </div>
                            <div class="grid gap-2">
                                <Label>{{ $t('workerSetup.gender') }} <span class="text-rose-600">*</span></Label>
                                <div class="flex flex-wrap gap-1.5">
                                    <button
                                        v-for="g in ['male', 'female', 'other']"
                                        :key="g"
                                        type="button"
                                        class="rounded-full border px-3 py-1 text-xs font-medium transition"
                                        :class="form.gender === g ? 'border-orange-500 bg-orange-500/10 text-orange-700 dark:text-orange-300' : 'hover:bg-muted'"
                                        @click="form.gender = g"
                                    >
                                        {{ $t(`workerSetup.genders.${g}`) }}
                                    </button>
                                </div>
                                <InputError :message="form.errors.gender" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="email">{{ $t('profile.email') }} <span class="text-rose-600">*</span></Label>
                                <Input id="email" type="email" v-model="form.email" placeholder="you@example.com" />
                                <p class="text-xs text-muted-foreground">{{ $t('profile.emailHint') }}</p>
                                <InputError :message="form.errors.email" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="phone">{{ $t('common.phone') }}</Label>
                                <Input id="phone" v-model="form.phone" placeholder="+91…" />
                                <InputError :message="form.errors.phone" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="skills">{{ $t('profile.skills') }} <span class="text-rose-600">*</span></Label>
                                <SkillTagInput id="skills" v-model="form.skills" :suggestions="skillSuggestions" placeholder="e.g. Weaving — type or pick, it becomes a tag" />
                                <template v-if="workSkills.length">
                                    <p class="text-xs text-muted-foreground">{{ $t('profile.skillsForWork') }}</p>
                                    <div class="flex flex-wrap gap-1.5">
                                        <button
                                            v-for="skill in workSkills"
                                            :key="skill"
                                            type="button"
                                            class="rounded-full border px-3 py-1 text-xs font-medium transition hover:bg-muted"
                                            @click="form.skills = [...form.skills, skill]"
                                        >
                                            + {{ skill }}
                                        </button>
                                    </div>
                                </template>
                                <InputError :message="form.errors.skills" />
                            </div>
                            <InputError :message="form.errors.avatar" />
                        </div>
                    </div>
                </section>

                <!-- Location -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                        <MapPin class="size-4 text-orange-500" /> {{ $t('common.location') }}
                    </h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="state">{{ $t('jobs.filters.state') }} <span class="text-destructive">*</span></Label>
                            <CitySelect id="state" v-model="form.state" :cities="indianStates" :placeholder="$t('jobForm.selectState')" :search-placeholder="$t('jobForm.stateSearch')" no-match-key="jobForm.stateNoMatch" />
                            <InputError :message="form.errors.state" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="city">{{ $t('jobs.filters.city') }} <span class="text-destructive">*</span></Label>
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

                    <div class="mt-4 grid gap-2">
                        <Label for="area">{{ $t('profile.area') }} <span class="text-rose-600">*</span></Label>
                        <div class="flex gap-2">
                            <div class="min-w-0 flex-1">
                                <CitySelect
                                    id="area"
                                    v-model="form.area"
                                    :cities="areaChoices"
                                    :disabled="!form.city || areasLoading"
                                    :placeholder="!form.city ? $t('jobForm.areaPickCity') : areasLoading ? $t('jobForm.areaLoading') : $t('jobForm.areaSelect')"
                                    :search-placeholder="$t('jobForm.areaSearch')"
                                    no-match-key="jobForm.areaNoMatch"
                                    :notes="areaNotes"
                                    allow-custom
                                />
                            </div>
                            <button
                                type="button"
                                :disabled="findingMe"
                                class="inline-flex shrink-0 items-center gap-1.5 rounded-md border px-3 text-xs font-medium transition hover:bg-muted disabled:opacity-60"
                                @click="useMyLocation"
                            >
                                <LocateFixed class="size-3.5" /> {{ $t('profile.useMyLocation') }}
                            </button>
                        </div>
                        <NearbyAreas v-model="form.area" :names="closestAreas" :notes="areaNotes" />
                        <p class="text-xs text-muted-foreground">{{ $t('profile.areaHint') }}</p>
                        <InputError :message="form.errors.area" />
                    </div>

                    <div class="mt-4 grid gap-2">
                        <Label>{{ $t('profile.locationOnMap') }}</Label>
                        <p class="text-xs text-muted-foreground">
                            {{ locating ? $t('jobForm.locating') : $t('profile.mapHint') }}
                        </p>
                        <JobMap :lat="mapLat" :lng="mapLng" editable height="280px" @move="moveByHand" />
                        <InputError :message="form.errors.latitude || form.errors.longitude" />
                    </div>

                    <div class="mt-4 grid gap-2">
                        <Label>{{ $t('workerSetup.travel') }}</Label>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="r in [5, 15, 100]"
                                :key="r"
                                type="button"
                                class="rounded-full border px-3 py-1 text-xs font-medium transition"
                                :class="form.travel_radius_km === r ? 'border-orange-500 bg-orange-500/10 text-orange-700 dark:text-orange-300' : 'hover:bg-muted'"
                                @click="form.travel_radius_km = r"
                            >
                                {{ $t(`workerSetup.radius.${r}`) }}
                            </button>
                        </div>
                    </div>
                </section>
            </div>

            <div class="flex flex-col gap-5">
                <!-- Work details -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                        <IndianRupee class="size-4 text-orange-500" /> Work & rate
                    </h2>
                    <div class="grid items-start gap-4 sm:grid-cols-3">
                        <div class="grid gap-2">
                            <Label for="experience_years">{{ $t('profile.experienceYears') }} <span class="text-rose-600">*</span></Label>
                            <Input id="experience_years" type="number" min="0" max="70" v-model="form.experience_years" />
                            <p class="text-xs text-muted-foreground">{{ $t('workerSetup.experienceHint') }}</p>
                            <InputError :message="form.errors.experience_years" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="expected_wage">{{ $t('profile.expectedWageLabel') }} <span class="text-rose-600">*</span></Label>
                            <Input id="expected_wage" type="number" min="1" step="0.01" v-model="form.expected_wage" />
                            <InputError :message="form.errors.expected_wage" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="wage_type">{{ $t('profile.more.payMode') }}</Label>
                            <select id="wage_type" v-model="form.wage_type" :class="selectClass">
                                <option v-for="o in options.wage_types" :key="o.key" :value="o.key">{{ $t(`profile.more.wageTypes.${o.key}`) }}</option>
                            </select>
                            <InputError :message="form.errors.wage_type" />
                        </div>
                    </div>

                    <div class="mt-4 grid gap-4 sm:grid-cols-3">
                        <div class="grid gap-2">
                            <Label for="education">{{ $t('workerSetup.education') }} <span class="text-rose-600">*</span></Label>
                            <select id="education" v-model="form.education" :class="selectClass">
                                <option value="">—</option>
                                <option v-for="e in options.education_levels" :key="e" :value="e">{{ $t(`workerSetup.educationLevels.${eduKey(e)}`) }}</option>
                            </select>
                            <InputError :message="form.errors.education" />
                        </div>
                        <div class="grid gap-2 sm:col-span-2">
                            <Label>{{ $t('workerSetup.languages') }} <span class="text-rose-600">*</span></Label>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="l in options.spoken_languages"
                                    :key="l"
                                    type="button"
                                    class="rounded-full border px-3 py-1 text-xs transition"
                                    :class="form.spoken_languages.includes(l) ? 'border-orange-500 bg-orange-500/10 text-orange-700 dark:text-orange-300' : 'hover:bg-muted'"
                                    @click="toggle(form.spoken_languages, l)"
                                >
                                    {{ l }}
                                </button>
                            </div>
                            <InputError :message="form.errors.spoken_languages" />
                        </div>
                    </div>

                    <!-- What employers filter the Karigar Database by (QA 7 Dec 2026). All optional. -->
                    <div class="mt-5 rounded-xl border bg-muted/20 p-4">
                        <div class="text-sm font-semibold">{{ $t('profile.more.moreTitle') }}</div>
                        <p class="text-xs text-muted-foreground">{{ $t('profile.more.moreHint') }}</p>
                        <div class="mt-3 grid gap-4 sm:grid-cols-3">
                            <div class="grid gap-2">
                                <Label for="birth_date">{{ $t('profile.more.birthDate') }}</Label>
                                <Input id="birth_date" type="date" :min="birthMin" :max="birthMax" v-model="form.birth_date" />
                                <InputError :message="form.errors.birth_date" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="english_level">{{ $t('profile.more.english') }}</Label>
                                <select id="english_level" v-model="form.english_level" :class="selectClass">
                                    <option value="">{{ $t('profile.more.notSaying') }}</option>
                                    <option v-for="o in options.english_levels" :key="o.key" :value="o.key">{{ $t(`profile.more.englishLevels.${o.key}`) }}</option>
                                </select>
                                <InputError :message="form.errors.english_level" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="skill_certificate">{{ $t('profile.more.certificate') }}</Label>
                                <Input id="skill_certificate" v-model="form.skill_certificate" maxlength="150" :placeholder="$t('profile.more.certificateHint')" />
                                <InputError :message="form.errors.skill_certificate" />
                            </div>
                        </div>
                        <div class="mt-4">
                            <Label>{{ $t('profile.more.resources') }}</Label>
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                <button
                                    v-for="o in options.resources"
                                    :key="o.key"
                                    type="button"
                                    class="rounded-full border px-3 py-1 text-xs transition"
                                    :class="form.resources.includes(o.key) ? 'border-primary bg-primary text-white' : 'hover:bg-muted'"
                                    @click="toggle(form.resources, o.key)"
                                >
                                    {{ $t(`profile.more.resourceNames.${o.key}`) }}
                                </button>
                            </div>
                            <InputError :message="form.errors.resources" />
                        </div>
                        <div class="mt-4">
                            <Label>{{ $t('profile.more.shifts') }}</Label>
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                <button
                                    v-for="o in options.shifts"
                                    :key="o.key"
                                    type="button"
                                    class="rounded-full border px-3 py-1 text-xs transition"
                                    :class="form.shift_preferences.includes(o.key) ? 'border-primary bg-primary text-white' : 'hover:bg-muted'"
                                    @click="toggle(form.shift_preferences, o.key)"
                                >
                                    {{ $t(`profile.more.shiftNames.${o.key}`) }}
                                </button>
                            </div>
                            <InputError :message="form.errors.shift_preferences" />
                        </div>
                    </div>

                    <div class="mt-4 grid gap-2">
                        <Label for="bio">{{ $t('profile.bio') }}</Label>
                        <textarea id="bio" v-model="form.bio" rows="4" :class="textareaClass" :placeholder="$t('profile.bioPlaceholder')" />
                        <InputError :message="form.errors.bio" />
                    </div>

                    <label class="mt-4 flex items-center gap-3 rounded-xl border bg-muted/30 px-4 py-3">
                        <Checkbox id="available" v-model="form.available" />
                        <span>
                            <span class="text-sm font-medium">{{ $t('profile.availableForWork') }}</span>
                            <span class="block text-xs text-muted-foreground">{{ $t('profile.availableHint') }}</span>
                        </span>
                    </label>

                    <!-- Phrased as consent, not as a refusal: the checkbox reads
                         "allow", so leaving it ticked is the worker agreeing. -->
                    <label class="mt-3 flex items-center gap-3 rounded-xl border bg-muted/30 px-4 py-3">
                        <Checkbox
                            id="screening_calls"
                            :model-value="!form.screening_calls_opted_out"
                            @update:model-value="(value: boolean | 'indeterminate') => { form.screening_calls_opted_out = value !== true; }"
                        />
                        <span>
                            <span class="text-sm font-medium">{{ $t('profile.screeningCalls') }}</span>
                            <span class="block text-xs text-muted-foreground">{{ $t('profile.screeningCallsHint') }}</span>
                        </span>
                    </label>

                    <div class="mt-4">
                        <Label for="payout_upi">{{ $t('profile.payoutUpi') }}</Label>
                        <Input id="payout_upi" v-model="form.payout_upi" placeholder="name@bank" />
                        <p class="mt-1 text-xs text-muted-foreground">{{ $t('profile.payoutHint') }}</p>
                        <InputError :message="form.errors.payout_upi" />
                    </div>
                </section>
            </div>

            <div class="flex justify-end lg:col-span-2">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-6 py-2.5 text-sm font-semibold text-white shadow-lg shadow-orange-600/25 transition hover:opacity-90 active:scale-95 disabled:opacity-50"
                >
                    {{ $t('common.saveChanges') }}
                </button>
            </div>
        </form>

        <!-- Resume — saves on its own, independent of the form above -->
        <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
            <h2 class="flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                <FileText class="size-4 text-orange-500" /> {{ $t('resume.title') }}
            </h2>
            <p class="mt-1 text-xs text-muted-foreground">{{ $t('resume.subtitle') }}</p>

            <ResumeUpload :resume="resume" class="mt-4" />

            <!-- Or have the AI write one from a short form -->
            <Link
                href="/worker/resume/builder"
                class="mt-4 flex items-center gap-3 rounded-xl border border-primary/30 bg-primary/5 p-4 transition hover:border-primary/60"
            >
                <Sparkles class="size-5 shrink-0 text-orange-600" />
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold">
                        {{ resume?.source === 'ai' ? $t('resume.editWithAi') : $t('resume.buildWithAi') }}
                    </span>
                    <span class="block text-xs text-muted-foreground">{{ $t('resume.buildWithAiHint') }}</span>
                </span>
                <span v-if="resume?.source === 'ai'" class="rounded-full bg-orange-500/15 px-2 py-0.5 text-[11px] font-semibold text-orange-700 dark:text-orange-300">
                    {{ $t('resume.builtWithAi') }}
                </span>
            </Link>
        </section>
    </div>
</template>
