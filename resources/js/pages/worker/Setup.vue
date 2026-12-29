<script setup lang="ts">
/**
 * "Set up your profile": the karigar app's registration steps on the website
 * (QA 17 Dec 2026). Shown right after the OTP and before any karigar page
 * (EnsureWorkerSetup), so nobody is left as "Worker 0042" with no craft.
 *
 * 1 Name, email, gender
 * 2 Where: state, city, area, map pin, how far they travel
 * 3 Languages spoken
 * 4 Education
 * 5 Main work (craft), skills, experience, expected salary
 * 6 Verify ID (DigiLocker, or the Aadhaar number and its photo) — hidden while
 *   karigar verification is switched off, as in the app.
 *
 * Nothing is saved until the end, like the app.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, BadgeCheck, Check, LocateFixed, LogOut, Plus, ShieldCheck } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BrandWordmark from '@/components/BrandWordmark.vue';
import CitySelect from '@/components/CitySelect.vue';
import InputError from '@/components/InputError.vue';
import JobMap from '@/components/JobMap.vue';
import NearbyAreas from '@/components/NearbyAreas.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { findPlaceAt, useAreas } from '@/composables/useAreas';
import { useMapPin } from '@/composables/useMapPin';
import { citiesFor, indianStates } from '@/data/indianLocations';

const props = defineProps<{
    phone: string | null;
    saved: {
        name: string;
        email: string;
        gender: string | null;
        state: string | null;
        city: string | null;
        area: string | null;
        latitude: string | number | null;
        longitude: string | number | null;
        travel_radius_km: number;
        spoken_languages: string[];
        education: string | null;
        category: string | null;
        skills: string[];
        experience_years: number | null;
        expected_wage: string | number | null;
    };
    options: {
        genders: string[];
        spoken_languages: string[];
        education_levels: string[];
        categories: string[];
        category_skills: Record<string, string[]>;
        travel_radii: number[];
        verification: boolean;
    };
}>();

const { t } = useI18n();

const step = ref(0);
const totalSteps = computed(() => (props.options.verification ? 6 : 5));
const stepError = ref('');

const form = useForm({
    name: props.saved.name ?? '',
    email: props.saved.email ?? '',
    gender: props.saved.gender ?? '',
    state: props.saved.state ?? '',
    city: props.saved.city ?? '',
    area: props.saved.area ?? '',
    latitude: props.saved.latitude ?? ('' as string | number),
    longitude: props.saved.longitude ?? ('' as string | number),
    location_source: '' as '' | 'gps' | 'area' | 'city',
    travel_radius_km: props.saved.travel_radius_km ?? 15,
    spoken_languages: [...(props.saved.spoken_languages ?? [])] as string[],
    education: props.saved.education ?? '',
    category: props.saved.category ?? '',
    skills: [...(props.saved.skills ?? [])] as string[],
    experience_years: props.saved.experience_years ?? ('' as string | number),
    expected_wage: props.saved.expected_wage ?? ('' as string | number),
    verify: false,
});

// "ITI / Diploma" → "itidiploma": a safe translation key.
const eduKey = (e: string) => e.replace(/[^a-z0-9]/gi, '').toLowerCase();

const toggle = (list: string[], value: string) => {
    const i = list.indexOf(value);
    if (i === -1) list.push(value);
    else list.splice(i, 1);
};

// ── Step 2: where ──────────────────────────────────────────────────
const cities = computed(() => citiesFor(form.state));
// Filled in from the phone's position: the watcher below must not empty it.
let filling = false;
watch(
    () => [form.state, form.city],
    (now, before) => {
        if (filling) return;
        if (before?.[0] && now[0] !== before[0]) form.city = '';
        if (before?.[1] && (now[0] !== before[0] || now[1] !== before[1])) form.area = '';
    },
);

const { lat: mapLat, lng: mapLng, source: pinSource, locating, moveByHand, placeAtArea, reset: holdPin } = useMapPin({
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
    // Only the karigar's own spot: "near" a city's centre means nothing.
    near: () => (pinSource.value === 'manual' && mapLat.value !== null && mapLng.value !== null ? { lat: mapLat.value, lng: mapLng.value } : null),
});
watch(
    () => form.area,
    (name) => {
        const area = findArea(name);
        if (area?.latitude != null && area?.longitude != null) {
            placeAtArea(Number(area.latitude), Number(area.longitude));
            form.location_source = 'area';
        }
    },
);
const findingMe = ref(false);
const useMyLocation = () => {
    if (!navigator.geolocation) return;
    findingMe.value = true;
    navigator.geolocation.getCurrentPosition(
        async (pos) => {
            const lat = +pos.coords.latitude.toFixed(7);
            const lng = +pos.coords.longitude.toFixed(7);
            const place = await findPlaceAt(lat, lng);
            holdPin(lat, lng);
            moveByHand(lat, lng);
            filling = true;
            if (place?.state) {
                form.state = place.state;
                form.city = place.city ?? '';
            } else {
                // The map gave no name: the pin is right, the rest is picked by hand.
                stepError.value = t('jobForm.placeNotNamed');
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

// ── Step 5: work ───────────────────────────────────────────────────
// Skills of the picked craft, plus any the karigar typed.
const typedSkills = ref<string[]>([]);
const skillChoices = computed(() => [...new Set([...(props.options.category_skills[form.category] ?? []), ...typedSkills.value, ...form.skills])]);
watch(
    () => form.category,
    (now, before) => {
        if (before && now !== before) form.skills = form.skills.filter((s) => typedSkills.value.includes(s));
    },
);
const newSkill = ref('');
const addingSkill = ref(false);
const addSkill = () => {
    const skill = newSkill.value.trim();
    if (skill && !form.skills.some((s) => s.toLowerCase() === skill.toLowerCase())) {
        typedSkills.value.push(skill);
        form.skills.push(skill);
    }
    newSkill.value = '';
    addingSkill.value = false;
};

// ── Moving between steps ───────────────────────────────────────────
const problemOn = (n: number): string => {
    if (n === 0) {
        if (form.name.trim().length < 2) return t('workerSetup.errName');
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.trim())) return t('workerSetup.errEmail');
        if (!form.gender) return t('workerSetup.errGender');
    }
    if (n === 1 && (!form.state || !form.city)) return t('workerSetup.errPlace');
    if (n === 1 && !form.area.trim()) return t('workerSetup.errArea');
    if (n === 2 && !form.spoken_languages.length) return t('workerSetup.errLanguages');
    if (n === 3 && !form.education) return t('workerSetup.errEducation');
    if (n === 4 && !form.category) return t('workerSetup.errCategory');
    if (n === 4 && !form.skills.some((s) => s.toLowerCase() !== form.category.toLowerCase())) return t('workerSetup.errSkills');
    // 0 is an answer (new to the work), an empty box is not.
    if (n === 4 && String(form.experience_years).trim() === '') return t('workerSetup.errExperience');
    if (n === 4 && !(Number(form.expected_wage) > 0)) return t('workerSetup.errSalary');
    return '';
};

const lastWorkStep = 4;

const next = () => {
    stepError.value = problemOn(step.value);
    if (stepError.value) return;
    if (step.value < totalSteps.value - 1) {
        step.value++;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    } else {
        submit(false);
    }
};
const back = () => {
    stepError.value = '';
    if (step.value > 0) step.value--;
};

// Which step each server error belongs to, to open it there.
const fieldStep: Record<string, number> = {
    name: 0, email: 0, gender: 0, state: 1, city: 1, area: 1, latitude: 1, longitude: 1, travel_radius_km: 1,
    spoken_languages: 2, education: 3, category: 4, skills: 4, experience_years: 4, expected_wage: 4,
};

/** verify: "Verify now" on the last step; false: "Finish", while verification is off. */
const submit = (verify: boolean) => {
    for (let n = 0; n <= lastWorkStep; n++) {
        const problem = problemOn(n);
        if (problem) {
            step.value = n;
            stepError.value = problem;
            return;
        }
    }
    stepError.value = '';
    form.verify = verify && props.options.verification;
    form.transform((data) => ({
        ...data,
        name: data.name.trim(),
        email: data.email.trim(),
        latitude: data.latitude === '' ? null : data.latitude,
        longitude: data.longitude === '' ? null : data.longitude,
        location_source: data.location_source || null,
        experience_years: data.experience_years === '' ? null : Number(data.experience_years),
        expected_wage: data.expected_wage === '' ? null : Number(data.expected_wage),
    })).post('/worker/setup', {
        preserveScroll: true,
        onError: (errors) => {
            const first = Object.keys(errors).map((k) => fieldStep[k.split('.')[0]] ?? 0).sort()[0];
            if (first !== undefined) step.value = Math.min(first, totalSteps.value - 1);
            stepError.value = Object.values(errors)[0] ?? '';
        },
    });
};

const useAnotherNumber = () => router.post('/logout');

const chip = (selected: boolean) =>
    [
        'inline-flex items-center gap-1.5 rounded-full border px-4 py-2 text-sm font-medium transition',
        selected ? 'border-orange-500 bg-orange-500/10 text-orange-700 dark:text-orange-300' : 'border-border hover:border-orange-300',
    ].join(' ');
const selectClass =
    'flex h-10 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-500/20';
</script>

<template>
    <Head :title="t('workerSetup.title')" />

    <div class="min-h-screen bg-muted/40 text-foreground">
        <header class="border-b bg-background">
            <div class="mx-auto flex max-w-3xl items-center justify-between px-5 py-4">
                <div class="text-[18px]"><BrandWordmark /></div>
                <button type="button" class="inline-flex items-center gap-1.5 text-sm text-muted-foreground transition hover:text-foreground" @click="useAnotherNumber">
                    <LogOut class="size-4" /> {{ t('setup.logout') }}
                </button>
            </div>
        </header>

        <main class="mx-auto max-w-3xl px-5 py-8">
            <h1 class="text-2xl font-bold tracking-tight">{{ t('workerSetup.title') }}</h1>
            <p class="mt-1 text-sm text-muted-foreground">{{ t('workerSetup.intro') }}</p>

            <!-- Progress -->
            <div class="mt-6 flex items-center gap-2">
                <div v-for="n in totalSteps" :key="n" class="h-1.5 flex-1 rounded-full transition" :class="n - 1 <= step ? 'bg-orange-500' : 'bg-border'"></div>
            </div>
            <p class="mt-2 text-xs font-medium text-muted-foreground">{{ t('setup.stepOf', { n: step + 1, total: totalSteps }) }}</p>

            <section class="mt-5 rounded-2xl border bg-card p-6 shadow-sm md:p-8">
                <!-- 1. Name and gender -->
                <template v-if="step === 0">
                    <h2 class="text-lg font-bold">{{ t('workerSetup.s1Title') }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">{{ t('workerSetup.s1Sub') }}</p>

                    <div class="mt-6 grid gap-2">
                        <Label for="name">{{ t('workerSetup.name') }} <span class="text-rose-600">*</span></Label>
                        <Input id="name" v-model="form.name" autocomplete="name" :placeholder="t('workerSetup.namePlaceholder')" autofocus />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="mt-4 grid gap-2">
                        <Label for="email">{{ t('workerSetup.email') }} <span class="text-rose-600">*</span></Label>
                        <Input id="email" v-model="form.email" type="email" autocomplete="email" placeholder="you@example.com" />
                        <p class="text-xs text-muted-foreground">{{ t('workerSetup.emailHint') }}</p>
                        <InputError :message="form.errors.email" />
                    </div>
                    <div class="mt-5 grid gap-2">
                        <Label>{{ t('workerSetup.gender') }} <span class="text-rose-600">*</span></Label>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="g in options.genders" :key="g" type="button" :class="chip(form.gender === g)" @click="form.gender = g">
                                <Check v-if="form.gender === g" class="size-4" /> {{ t(`workerSetup.genders.${g}`) }}
                            </button>
                        </div>
                        <InputError :message="form.errors.gender" />
                    </div>
                </template>

                <!-- 2. Where -->
                <template v-else-if="step === 1">
                    <h2 class="text-lg font-bold">{{ t('workerSetup.s2Title') }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">{{ t('workerSetup.s2Sub') }}</p>

                    <button
                        type="button"
                        class="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-orange-500/10 px-4 py-3 text-sm font-semibold text-orange-700 transition hover:bg-orange-500/15 dark:text-orange-300"
                        :disabled="findingMe"
                        @click="useMyLocation"
                    >
                        <LocateFixed class="size-4" /> {{ findingMe ? t('setup.detecting') : t('setup.useLocation') }}
                    </button>

                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="state">{{ t('setup.state') }} <span class="text-rose-600">*</span></Label>
                            <CitySelect id="state" v-model="form.state" :cities="indianStates" :placeholder="t('jobForm.selectState')" :search-placeholder="t('jobForm.stateSearch')" no-match-key="jobForm.stateNoMatch" />
                            <InputError :message="form.errors.state" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="city">{{ t('setup.city') }} <span class="text-rose-600">*</span></Label>
                            <CitySelect id="city" v-model="form.city" :cities="cities" :disabled="!form.state" :placeholder="form.state ? t('jobForm.selectCity') : t('jobForm.selectStateFirst')" />
                            <InputError :message="form.errors.city" />
                        </div>
                    </div>

                    <div class="mt-4 grid gap-2">
                        <Label for="area">{{ t('workerSetup.area') }} <span class="text-rose-600">*</span></Label>
                        <CitySelect
                            id="area"
                            v-model="form.area"
                            :cities="areaChoices"
                            :disabled="!form.city || areasLoading"
                            :placeholder="!form.city ? t('jobForm.areaPickCity') : areasLoading ? t('jobForm.areaLoading') : t('jobForm.areaSelect')"
                            :search-placeholder="t('jobForm.areaSearch')"
                            no-match-key="jobForm.areaNoMatch"
                            :notes="areaNotes"
                            allow-custom
                        />
                        <NearbyAreas v-model="form.area" :names="closestAreas" :notes="areaNotes" />
                        <InputError :message="form.errors.area" />
                    </div>

                    <div class="mt-4 grid gap-2">
                        <Label>{{ t('workerSetup.pin') }}</Label>
                        <JobMap :lat="mapLat" :lng="mapLng" editable height="240px" @move="moveByHand" />
                        <p class="text-xs text-muted-foreground" aria-live="polite">{{ locating ? t('jobForm.locating') : t('jobForm.mapHint') }}</p>
                    </div>

                    <div class="mt-5 grid gap-2">
                        <Label>{{ t('workerSetup.travel') }}</Label>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="r in options.travel_radii" :key="r" type="button" :class="chip(form.travel_radius_km === r)" @click="form.travel_radius_km = r">
                                {{ t(`workerSetup.radius.${r}`) }}
                            </button>
                        </div>
                    </div>
                </template>

                <!-- 3. Languages -->
                <template v-else-if="step === 2">
                    <h2 class="text-lg font-bold">{{ t('workerSetup.s3Title') }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">{{ t('workerSetup.s3Sub') }}</p>
                    <div class="mt-6 flex flex-wrap gap-2">
                        <button v-for="l in options.spoken_languages" :key="l" type="button" :class="chip(form.spoken_languages.includes(l))" @click="toggle(form.spoken_languages, l)">
                            <Check v-if="form.spoken_languages.includes(l)" class="size-4" /> {{ l }}
                        </button>
                    </div>
                    <InputError class="mt-2" :message="form.errors.spoken_languages" />
                </template>

                <!-- 4. Education -->
                <template v-else-if="step === 3">
                    <h2 class="text-lg font-bold">{{ t('workerSetup.s4Title') }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">{{ t('workerSetup.s4Sub') }}</p>
                    <div class="mt-6 grid gap-2.5">
                        <button
                            v-for="e in options.education_levels"
                            :key="e"
                            type="button"
                            class="flex items-center gap-3 rounded-xl border px-4 py-3 text-left text-sm font-semibold transition"
                            :class="form.education === e ? 'border-orange-500 bg-orange-500/10 text-orange-700 dark:text-orange-300' : 'hover:border-orange-300'"
                            @click="form.education = e"
                        >
                            <span class="flex size-5 items-center justify-center rounded-full border-2" :class="form.education === e ? 'border-orange-500' : 'border-border'">
                                <span v-if="form.education === e" class="size-2.5 rounded-full bg-orange-500"></span>
                            </span>
                            {{ t(`workerSetup.educationLevels.${eduKey(e)}`) }}
                        </button>
                    </div>
                    <InputError class="mt-2" :message="form.errors.education" />
                </template>

                <!-- 5. Work -->
                <template v-else-if="step === 4">
                    <h2 class="text-lg font-bold">{{ t('workerSetup.s5Title') }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">{{ t('workerSetup.s5Sub') }}</p>

                    <div class="mt-6 grid gap-2">
                        <Label for="category">{{ t('workerSetup.category') }} <span class="text-rose-600">*</span></Label>
                        <select id="category" v-model="form.category" :class="selectClass">
                            <option value="">{{ t('workerSetup.categoryPick') }}</option>
                            <option v-for="c in options.categories" :key="c" :value="c">{{ c }}</option>
                        </select>
                        <InputError :message="form.errors.category" />
                    </div>

                    <div class="mt-5 grid gap-2">
                        <Label>{{ t('workerSetup.skills') }} <span class="text-rose-600">*</span></Label>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="s in skillChoices" :key="s" type="button" :class="chip(form.skills.includes(s))" @click="toggle(form.skills, s)">
                                <Check v-if="form.skills.includes(s)" class="size-4" /> {{ s }}
                            </button>
                            <form v-if="addingSkill" class="flex items-center gap-2" @submit.prevent="addSkill">
                                <Input v-model="newSkill" maxlength="50" class="h-9 w-48" :placeholder="t('setup.addSkillHint')" autofocus />
                                <button type="submit" class="rounded-full bg-primary px-3 py-2 text-xs font-semibold text-white">{{ t('setup.add') }}</button>
                            </form>
                            <button v-else type="button" :class="chip(false)" @click="addingSkill = true"><Plus class="size-4" /> {{ t('setup.addOther') }}</button>
                        </div>
                        <p class="text-xs text-muted-foreground">{{ t('workerSetup.skillsHint') }}</p>
                        <InputError :message="form.errors.skills" />
                    </div>

                    <div class="mt-5 grid items-start gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="experience">{{ t('workerSetup.experience') }} <span class="text-rose-600">*</span></Label>
                            <Input id="experience" v-model="form.experience_years" type="number" min="0" max="70" />
                            <p class="text-xs text-muted-foreground">{{ t('workerSetup.experienceHint') }}</p>
                            <InputError :message="form.errors.experience_years" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="wage">{{ t('workerSetup.salary') }} <span class="text-rose-600">*</span></Label>
                            <Input id="wage" v-model="form.expected_wage" type="number" min="1" placeholder="18000" />
                            <InputError :message="form.errors.expected_wage" />
                        </div>
                    </div>
                </template>

                <!-- 6. Verify ID: done on the next page, and nothing opens before it -->
                <template v-else>
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="text-lg font-bold">{{ t('workerSetup.s6Title') }}</h2>
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground"><BadgeCheck class="mr-1 inline size-4 text-emerald-600" />{{ t('workerSetup.s6Sub') }}</p>
                    <div class="mt-6 flex items-start gap-3 rounded-xl border p-4">
                        <ShieldCheck class="mt-0.5 size-5 shrink-0 text-emerald-600" />
                        <p class="text-sm text-muted-foreground">{{ t('workerSetup.s6How') }}</p>
                    </div>
                </template>

                <p v-if="stepError" class="mt-5 rounded-xl bg-rose-500/10 px-4 py-2.5 text-sm font-medium text-rose-700 dark:text-rose-300" role="alert">{{ stepError }}</p>

                <!-- Buttons -->
                <div class="mt-8 flex flex-wrap items-center gap-3 border-t pt-6">
                    <button v-if="step > 0" type="button" class="inline-flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-sm font-semibold transition hover:bg-muted" :disabled="form.processing" @click="back">
                        <ArrowLeft class="size-4" /> {{ t('setup.back') }}
                    </button>
                    <div class="flex-1" :class="step === 5 ? 'max-sm:hidden' : ''"></div>
                    <template v-if="step === 5">
                        <button type="button" class="inline-flex items-center justify-center max-sm:order-first max-sm:w-full gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white shadow-lg shadow-orange-600/25 transition hover:opacity-90 disabled:opacity-60" :disabled="form.processing" @click="submit(true)">
                            <ShieldCheck class="size-4" /> {{ form.processing ? t('setup.saving') : t('workerSetup.verifyNow') }}
                        </button>
                    </template>
                    <button v-else type="button" class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white shadow-lg shadow-orange-600/25 transition hover:opacity-90 disabled:opacity-60" :disabled="form.processing" @click="next">
                        {{ step === totalSteps - 1 ? (form.processing ? t('setup.saving') : t('setup.finish')) : t('setup.continue') }} <ArrowRight class="size-4" />
                    </button>
                </div>
            </section>
        </main>
    </div>
</template>
