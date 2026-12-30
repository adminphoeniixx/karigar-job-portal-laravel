<script setup lang="ts">
/**
 * "Set up your profile": the employer app's sign-up steps on the website
 * (QA 17 Dec 2026). Shown right after the OTP and before any employer page
 * (EnsureEmployerSetup), so the business name is never left as "Employer 1720".
 *
 * 1 About you: full name, hiring as
 * 2 Business (name, industry, size) — or, for a household, type of work + how often
 * 3 Where: state, city, area, address, map pin
 * 4 Which karigars they hire
 * 5 GST / business PAN or proofs for a household; the documents are sent on the next page.
 *    Hidden from who owes no KYC.
 *
 * Nothing is saved until the end, like the app.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, BadgeCheck, Check, House, IdCard, LocateFixed, LogOut, Plus, ShieldCheck, Upload } from '@lucide/vue';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BrandWordmark from '@/components/BrandWordmark.vue';
import CitySelect from '@/components/CitySelect.vue';
import InputError from '@/components/InputError.vue';
import JobMap from '@/components/JobMap.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { findPlaceAt } from '@/composables/useAreas';
import { useMapPin } from '@/composables/useMapPin';
import { citiesFor, indianStates } from '@/data/indianLocations';

type HiringAs = 'business' | 'contractor' | 'individual';

const props = defineProps<{
    phone: string | null;
    saved: {
        name: string;
        hiring_as: HiringAs | null;
        company_name: string;
        legal_name: string;
        industry: string | null;
        industry_other: string;
        company_size: string | null;
        hiring_frequency: string | null;
        hiring_categories: string[];
        state: string;
        city: string;
        area: string;
        address: string;
        latitude: string | number | null;
        longitude: string | number | null;
        gstin: string;
        pan_number: string;
    };
    options: {
        hiring_as: HiringAs[];
        industries: string[];
        individual_work_types: { name: string; skills: string[] }[];
        company_sizes: string[];
        hiring_frequencies: { value: string; label: string }[];
        hiring_skills: Record<string, string[]>;
        verification: boolean;
    };
}>();

const { t } = useI18n();

const form = useForm({
    name: props.saved.name,
    hiring_as: (props.saved.hiring_as ?? 'business') as HiringAs,
    company_name: props.saved.company_name,
    legal_name: props.saved.legal_name,
    industry: props.saved.industry ?? '',
    industry_other: props.saved.industry_other,
    company_size: props.saved.company_size ?? '11–50',
    hiring_frequency: props.saved.hiring_frequency ?? '',
    hiring_categories: [...props.saved.hiring_categories] as string[],
    state: props.saved.state,
    city: props.saved.city,
    area: props.saved.area,
    address: props.saved.address,
    latitude: props.saved.latitude != null ? String(props.saved.latitude) : '',
    longitude: props.saved.longitude != null ? String(props.saved.longitude) : '',
    gstin: props.saved.gstin,
    pan_number: props.saved.pan_number,
    finish: false,
});

// "I don't have a GST": the box closes and only the PAN is asked.
const noGst = ref(false);
watch(noGst, (none) => {
    if (none) {
        form.gstin = '';
        form.clearErrors('gstin');
    }
});

const isIndividual = computed(() => form.hiring_as === 'individual');
const totalSteps = computed(() => (props.options.verification ? 5 : 4));
const step = ref(0);
const stepError = ref('');

const hiringAsLabel: Record<HiringAs, string> = { business: 'setup.business', contractor: 'setup.contractor', individual: 'setup.individual' };
const hiringAsDesc: Record<HiringAs, string> = { business: 'setup.descBusiness', contractor: 'setup.descContractor', individual: 'setup.descIndividual' };

// A business industry and a household's type of work are different lists.
watch(
    () => form.hiring_as,
    (now, before) => {
        if ((now === 'individual') !== (before === 'individual')) {
            form.industry = '';
            form.hiring_categories = [];
        }
    },
);
// A new industry offers its own crafts; the picks for the old one go, as in the app.
watch(
    () => form.industry,
    (now, before) => {
        if (before && now !== before) {
            form.hiring_categories = [];
            typedSkills.value = [];
        }
    },
);

// ── Step 4: the karigars for the industry or type of work ──────────
const typedSkills = ref<string[]>([]);
const skillChoices = computed(() => {
    const own = props.options.hiring_skills[form.industry] ?? props.options.hiring_skills.Other ?? [];
    return [...new Set([...own, ...typedSkills.value, ...form.hiring_categories])];
});
const toggleSkill = (skill: string) => {
    const i = form.hiring_categories.indexOf(skill);
    if (i === -1) form.hiring_categories.push(skill);
    else form.hiring_categories.splice(i, 1);
};
const addingSkill = ref(false);
const newSkill = ref('');
const addSkill = () => {
    const skill = newSkill.value.trim().replace(/\s+/g, ' ');
    if (skill && !form.hiring_categories.some((s) => s.toLowerCase() === skill.toLowerCase())) {
        typedSkills.value.push(skill);
        form.hiring_categories.push(skill);
    }
    newSkill.value = '';
    addingSkill.value = false;
};

// ── Step 3: where ──────────────────────────────────────────────────
const cities = computed(() => citiesFor(form.state));
interface Area {
    name: string;
    latitude?: number | string | null;
    longitude?: number | string | null;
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
// Filled in from the phone's position: the watcher must not empty it again.
let filling = false;
watch(
    () => [form.state, form.city],
    (now, before) => {
        if (filling) {
            loadAreas();
            return;
        }
        if (before?.[0] && now[0] !== before[0]) form.city = '';
        if (before?.[1] && (now[0] !== before[0] || now[1] !== before[1])) form.area = '';
        loadAreas();
    },
);
onMounted(loadAreas);
const areaChoices = computed(() => {
    const names = areas.value.map((a) => a.name);
    return form.area && !names.includes(form.area) ? [form.area, ...names] : names;
});

const { lat: mapLat, lng: mapLng, locating, moveByHand, placeAtNamedArea, reset: holdPin } = useMapPin({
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
                form.area = place.area ?? '';
            } else {
                // The map gave no name: the pin is right, the rest is picked by hand.
                stepError.value = t('jobForm.placeNotNamed');
            }
            findingMe.value = false;
            await nextTick();
            filling = false;
        },
        () => (findingMe.value = false),
        { enableHighAccuracy: true, timeout: 10000 },
    );
};

// ── Moving between steps ───────────────────────────────────────────
const problemOn = (n: number): string => {
    if (n === 0) {
        if (form.name.trim().length < 2) return t('setup.errName');
    }
    if (n === 1) {
        if (!isIndividual.value && form.company_name.trim().length < 2) return t('setup.errCompany');
        if (!isIndividual.value && form.legal_name.trim().length < 2) return t('setup.errLegalName');
        if (!form.industry) return t(isIndividual.value ? 'setup.errWorkType' : 'setup.errIndustry');
        if (isIndividual.value && !form.hiring_frequency) return t('setup.errFrequency');
    }
    if (n === 2) {
        if (!form.state || !form.city) return t('setup.errState');
        if (!form.area.trim()) return t('setup.errArea');
    }
    if (n === 3) {
        if (!form.hiring_categories.length) return t('setup.errSkills');
    }
    return '';
};

const next = () => {
    stepError.value = problemOn(step.value);
    if (stepError.value) return;
    if (step.value < totalSteps.value - 1) {
        step.value++;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    } else {
        submit(props.options.verification);
    }
};
const back = () => {
    stepError.value = '';
    if (step.value > 0) step.value--;
};

const taxId = (value: string) => value.toUpperCase().replace(/[\s.\-]/g, '');
const gstPanProblem = (): string => {
    if (isIndividual.value) return '';
    const gst = taxId(form.gstin);
    const pan = taxId(form.pan_number);
    if (!gst && !pan) return t(noGst.value ? 'setup.errPan' : 'setup.errGstPan');
    if (pan && !/^[A-Z]{5}[0-9]{4}[A-Z]$/.test(pan)) return t('setup.errPan');
    return '';
};

// Which step each server error belongs to, to open it there.
const fieldStep: Record<string, number> = {
    name: 0, hiring_as: 0, company_name: 1, legal_name: 1, industry: 1, industry_other: 1, company_size: 1, hiring_frequency: 1,
    state: 2, city: 2, area: 2, address: 2, latitude: 2, longitude: 2, hiring_categories: 3, gstin: 4, pan_number: 4,
};

/** verify: "Verify & Finish" / "Add proofs now"; false: "Finish", when no KYC is owed. */
const submit = (verify: boolean) => {
    for (let n = 0; n < 4; n++) {
        const problem = problemOn(n);
        if (problem) {
            step.value = n;
            stepError.value = problem;
            return;
        }
    }
    if (verify && props.options.verification) {
        const problem = gstPanProblem();
        if (problem) {
            stepError.value = problem;
            return;
        }
    }
    stepError.value = '';
    form.finish = verify && props.options.verification;
    form.transform((data) => ({
        ...data,
        gstin: taxId(data.gstin),
        pan_number: taxId(data.pan_number),
        company_name: isIndividual.value ? '' : data.company_name.trim(),
        legal_name: isIndividual.value ? '' : data.legal_name.trim(),
        industry_other: data.industry === 'Other' ? data.industry_other : '',
        company_size: isIndividual.value ? '' : data.company_size,
        hiring_frequency: isIndividual.value ? data.hiring_frequency : '',
    })).post('/employer/setup', {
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
    <Head :title="t('setup.title')" />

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
            <h1 class="text-2xl font-bold tracking-tight">{{ t('setup.title') }}</h1>
            <p class="mt-1 text-sm text-muted-foreground">{{ t('setup.intro') }}</p>

            <!-- Progress -->
            <div class="mt-6 flex items-center gap-2">
                <div v-for="n in totalSteps" :key="n" class="h-1.5 flex-1 rounded-full transition" :class="n - 1 <= step ? 'bg-orange-500' : 'bg-border'"></div>
            </div>
            <p class="mt-2 text-xs font-medium text-muted-foreground">{{ t('setup.stepOf', { n: step + 1, total: totalSteps }) }}</p>

            <section class="mt-5 rounded-2xl border bg-card p-6 shadow-sm md:p-8">
                <!-- 1. About you -->
                <template v-if="step === 0">
                    <h2 class="text-lg font-bold">{{ t('setup.s1Title') }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">{{ t('setup.s1Sub') }}</p>

                    <div class="mt-6 grid gap-2">
                        <Label for="name">{{ t('setup.fullName') }} <span class="text-rose-600">*</span></Label>
                        <Input id="name" v-model="form.name" autocomplete="name" :placeholder="t('setup.fullNameHint')" autofocus />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="mt-6 grid gap-2">
                        <Label>{{ t('setup.hiringAs') }} <span class="text-rose-600">*</span></Label>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="h in options.hiring_as" :key="h" type="button" :class="chip(form.hiring_as === h)" @click="form.hiring_as = h">
                                <Check v-if="form.hiring_as === h" class="size-4" /> {{ t(hiringAsLabel[h]) }}
                            </button>
                        </div>
                        <p class="text-xs leading-relaxed text-muted-foreground">{{ t(hiringAsDesc[form.hiring_as]) }}</p>
                    </div>

                    <p v-if="phone" class="mt-8 text-center text-sm">
                        <button type="button" class="inline-flex items-center gap-1.5 text-muted-foreground transition hover:text-foreground" @click="useAnotherNumber">
                            <LogOut class="size-4" /> {{ t('setup.otherNumber', { phone }) }}
                        </button>
                    </p>
                </template>

                <!-- 2a. Household: type of work -->
                <template v-else-if="step === 1 && isIndividual">
                    <h2 class="text-lg font-bold">{{ t('setup.s2IndTitle') }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">{{ t('setup.s2IndSub') }}</p>

                    <div class="mt-6 grid gap-2">
                        <Label>{{ t('setup.workType') }} <span class="text-rose-600">*</span></Label>
                        <div class="grid gap-2">
                            <button
                                v-for="w in options.individual_work_types"
                                :key="w.name"
                                type="button"
                                class="rounded-xl border px-4 py-3 text-left text-sm transition"
                                :class="form.industry === w.name ? 'border-orange-500 bg-orange-500/10' : 'hover:border-orange-300'"
                                @click="form.industry = w.name"
                            >
                                <span class="font-semibold">{{ w.name }}</span>
                                <span v-if="w.skills.length" class="block text-xs text-muted-foreground">{{ w.skills.join(', ') }}</span>
                            </button>
                        </div>
                        <InputError :message="form.errors.industry" />
                    </div>
                    <div v-if="form.industry === 'Other'" class="mt-4 grid gap-2">
                        <Label for="industry_other">{{ t('setup.workTypeOther') }}</Label>
                        <Input id="industry_other" v-model="form.industry_other" maxlength="100" :placeholder="t('setup.workTypeOtherHint')" />
                    </div>

                    <div class="mt-6 grid gap-2">
                        <Label>{{ t('setup.frequency') }} <span class="text-rose-600">*</span></Label>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="f in options.hiring_frequencies" :key="f.value" type="button" :class="chip(form.hiring_frequency === f.value)" @click="form.hiring_frequency = f.value">
                                {{ f.label }}
                            </button>
                        </div>
                        <InputError :message="form.errors.hiring_frequency" />
                    </div>
                </template>

                <!-- 2b. Business -->
                <template v-else-if="step === 1">
                    <h2 class="text-lg font-bold">{{ t('setup.s2BizTitle') }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">{{ t('setup.s2BizSub') }}</p>

                    <div class="mt-6 grid gap-2">
                        <Label for="company_name">{{ t('setup.companyName') }} <span class="text-rose-600">*</span></Label>
                        <Input id="company_name" v-model="form.company_name" autocomplete="organization" :placeholder="t('setup.companyHint')" autofocus />
                        <InputError :message="form.errors.company_name" />
                    </div>

                    <div class="mt-5 grid gap-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <Label for="legal_name">{{ t('setup.legalName') }} <span class="text-rose-600">*</span></Label>
                            <button
                                v-if="form.company_name.trim() && form.legal_name.trim() !== form.company_name.trim()"
                                type="button"
                                class="text-xs font-semibold text-orange-700 underline-offset-2 hover:underline dark:text-orange-300"
                                @click="form.legal_name = form.company_name.trim()"
                            >
                                {{ t('setup.sameAsCompany') }}
                            </button>
                        </div>
                        <Input id="legal_name" v-model="form.legal_name" maxlength="150" />
                        <p class="text-xs text-muted-foreground">{{ t('setup.legalNameHint') }}</p>
                        <InputError :message="form.errors.legal_name" />
                    </div>

                    <div class="mt-5 grid gap-2">
                        <Label for="industry">{{ t('setup.industry') }} <span class="text-rose-600">*</span></Label>
                        <select id="industry" v-model="form.industry" :class="selectClass">
                            <option value="">{{ t('setup.selectIndustry') }}</option>
                            <option v-for="i in options.industries" :key="i" :value="i">{{ i }}</option>
                        </select>
                        <InputError :message="form.errors.industry" />
                    </div>

                    <div class="mt-5 grid gap-2">
                        <Label>{{ t('setup.companySize') }}</Label>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="s in options.company_sizes" :key="s" type="button" :class="chip(form.company_size === s)" @click="form.company_size = s">{{ s }}</button>
                        </div>
                    </div>
                </template>

                <!-- 3. Where -->
                <template v-else-if="step === 2">
                    <h2 class="text-lg font-bold">{{ t('setup.s3Title') }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">{{ t('setup.s3Sub') }}</p>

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
                        <Label for="area">{{ t('setup.area') }} <span class="text-rose-600">*</span></Label>
                        <CitySelect
                            id="area"
                            v-model="form.area"
                            :cities="areaChoices"
                            :disabled="!form.city || areasLoading"
                            :placeholder="!form.city ? t('jobForm.areaPickCity') : areasLoading ? t('jobForm.areaLoading') : t('jobForm.areaSelect')"
                            :search-placeholder="t('jobForm.areaSearch')"
                            no-match-key="jobForm.areaNoMatch"
                            allow-custom
                        />
                        <InputError :message="form.errors.area" />
                    </div>

                    <div class="mt-4 grid gap-2">
                        <Label for="address">{{ t('setup.address') }}</Label>
                        <Input id="address" v-model="form.address" :placeholder="t('setup.addressHint')" />
                    </div>

                    <div class="mt-4 grid gap-2">
                        <Label>{{ t('setup.pin') }}</Label>
                        <JobMap :lat="mapLat" :lng="mapLng" editable height="240px" @move="moveByHand" />
                        <p class="text-xs text-muted-foreground" aria-live="polite">{{ locating ? t('jobForm.locating') : t('jobForm.mapHint') }}</p>
                    </div>
                </template>

                <!-- 4. Which karigars -->
                <template v-else-if="step === 3">
                    <h2 class="text-lg font-bold">{{ t('setup.s4Title') }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">{{ t('setup.s4Sub') }}</p>

                    <div class="mt-6 flex flex-wrap gap-2">
                        <button v-for="s in skillChoices" :key="s" type="button" :class="chip(form.hiring_categories.includes(s))" @click="toggleSkill(s)">
                            <Check v-if="form.hiring_categories.includes(s)" class="size-4" /> {{ s }}
                        </button>
                        <button v-if="!addingSkill" type="button" class="inline-flex items-center gap-1.5 rounded-full border border-dashed px-4 py-2 text-sm font-medium text-muted-foreground transition hover:border-orange-300" @click="addingSkill = true">
                            <Plus class="size-4" /> {{ t('setup.addOther') }}
                        </button>
                    </div>
                    <form v-if="addingSkill" class="mt-3 flex max-w-md gap-2" @submit.prevent="addSkill">
                        <Input v-model="newSkill" maxlength="100" :placeholder="t('setup.addSkillHint')" autofocus />
                        <button type="submit" class="rounded-md bg-foreground px-4 text-sm font-semibold text-background">{{ t('setup.add') }}</button>
                    </form>
                    <InputError class="mt-2" :message="form.errors.hiring_categories" />
                </template>

                <!-- 5a. Household: proofs -->
                <template v-else-if="isIndividual">
                    <div class="flex items-center gap-2">
                        <h2 class="text-lg font-bold">{{ t('setup.s5IndTitle') }}</h2>
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground">{{ t('setup.s5IndSub') }}</p>
                    <div class="mt-6 grid gap-3">
                        <div class="flex items-center gap-3 rounded-xl border p-4">
                            <IdCard class="size-5 text-orange-600" />
                            <div><div class="text-sm font-semibold">{{ t('setup.personalProof') }}</div><div class="text-xs text-muted-foreground">{{ t('setup.personalProofSub') }}</div></div>
                        </div>
                        <div class="flex items-center gap-3 rounded-xl border p-4">
                            <House class="size-5 text-orange-600" />
                            <div><div class="text-sm font-semibold">{{ t('setup.residenceProof') }}</div><div class="text-xs text-muted-foreground">{{ t('setup.residenceProofSub') }}</div></div>
                        </div>
                    </div>
                    <p class="mt-3 text-xs text-muted-foreground">{{ t('setup.proofsNote') }}</p>
                </template>

                <!-- 5b. Business: GST / PAN -->
                <template v-else>
                    <h2 class="text-lg font-bold">{{ t('setup.s5BizTitle') }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground"><BadgeCheck class="mr-1 inline size-4 text-emerald-600" />{{ t('setup.s5BizSub') }}</p>
                    <div class="mt-6 grid items-start gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="gstin">{{ t('setup.gst') }}</Label>
                            <Input id="gstin" v-model="form.gstin" maxlength="15" :disabled="noGst" class="uppercase" placeholder="22ABCDE1234F1ZA" />
                            <label class="flex w-fit cursor-pointer items-center gap-2 text-sm">
                                <input v-model="noGst" type="checkbox" class="size-4 accent-orange-600" /> {{ t('setup.noGst') }}
                            </label>
                            <InputError :message="form.errors.gstin" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="pan_number">{{ t('setup.pan') }}</Label>
                            <Input id="pan_number" v-model="form.pan_number" maxlength="10" class="uppercase" placeholder="ABCDE1234F" />
                            <InputError :message="form.errors.pan_number" />
                        </div>
                    </div>
                    <p class="mt-2 text-xs text-muted-foreground">{{ t(noGst ? 'setup.noGstHint' : 'setup.gstOrPan') }}</p>
                    <div class="mt-4 flex items-start gap-3 rounded-xl border border-dashed p-4">
                        <Upload class="mt-0.5 size-5 shrink-0 text-orange-600" />
                        <div>
                            <div class="text-sm font-semibold">{{ t('setup.docPhotoTitle') }}</div>
                            <div class="text-xs text-muted-foreground">{{ t('setup.docPhotoSub') }}</div>
                        </div>
                    </div>
                    <p class="mt-3 flex items-center gap-1.5 text-xs text-muted-foreground"><ShieldCheck class="size-4 shrink-0 text-emerald-600" /> {{ t('setup.docsEncrypted') }}</p>
                </template>

                <p v-if="stepError" class="mt-5 rounded-xl bg-rose-500/10 px-4 py-2.5 text-sm font-medium text-rose-700 dark:text-rose-300" role="alert">{{ stepError }}</p>

                <!-- Buttons -->
                <div class="mt-8 flex flex-wrap items-center gap-3 border-t pt-6">
                    <button v-if="step > 0" type="button" class="inline-flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-sm font-semibold transition hover:bg-muted" :disabled="form.processing" @click="back">
                        <ArrowLeft class="size-4" /> {{ t('setup.back') }}
                    </button>
                    <div class="flex-1" :class="step === totalSteps - 1 && options.verification ? 'max-sm:hidden' : ''"></div>
                    <template v-if="step === totalSteps - 1 && options.verification">
                        <button type="button" class="inline-flex items-center justify-center max-sm:order-first max-sm:w-full gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white shadow-lg shadow-orange-600/25 transition hover:opacity-90 disabled:opacity-60" :disabled="form.processing" @click="submit(true)">
                            <Upload v-if="isIndividual" class="size-4" /> {{ form.processing ? t('setup.saving') : isIndividual ? t('setup.addProofs') : t('setup.verifyFinish') }}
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
