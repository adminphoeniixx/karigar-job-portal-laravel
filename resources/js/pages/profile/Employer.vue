<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Building2, ImagePlus, MapPin } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CitySelect from '@/components/CitySelect.vue';
import InputError from '@/components/InputError.vue';
import JobMap from '@/components/JobMap.vue';
import PageHeader from '@/components/PageHeader.vue';
import SkillTagInput from '@/components/SkillTagInput.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAreas } from '@/composables/useAreas';
import { useMapPin } from '@/composables/useMapPin';
import { citiesFor, indianStates } from '@/data/indianLocations';
import { showFormErrors } from '@/lib/formErrors';

interface EmployerProfile {
    company_name: string | null;
    legal_name?: string | null;
    hiring_as?: string | null;
    industry?: string | null;
    industry_other?: string | null;
    company_size?: string | null;
    hiring_categories?: string[] | null;
    gstin: string | null;
    phone: string | null;
    address: string | null;
    area?: string | null;
    city: string | null;
    state: string | null;
    latitude: string | null;
    longitude: string | null;
    about: string | null;
    logo_url: string | null;
}

const props = defineProps<{
    profile: EmployerProfile;
    email: string | null;
    contactName: string;
    legalNameLocked: boolean;
    options: {
        industries: string[];
        individual_work_types: { name: string; skills: string[] }[];
        company_sizes: string[];
        hiring_skills: Record<string, string[]>;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Company Profile', href: '/employer/profile' }],
    },
});

const preview = ref<string | null>(props.profile.logo_url);

const form = useForm<{
    name: string;
    industry: string;
    industry_other: string;
    company_size: string;
    hiring_categories: string[];
    email: string;
    company_name: string;
    legal_name?: string;
    gstin: string;
    phone: string;
    address: string;
    area: string;
    city: string;
    state: string;
    latitude: number | string;
    longitude: number | string;
    about: string;
    logo: File | null;
}>({
    name: props.contactName,
    industry: props.profile.industry ?? '',
    industry_other: props.profile.industry_other ?? '',
    company_size: props.profile.company_size ?? '',
    hiring_categories: [...(props.profile.hiring_categories ?? [])],
    email: props.email ?? '',
    company_name: props.profile.company_name ?? '',
    // Someone hiring for their own home has no business to name.
    ...(props.profile.hiring_as === 'individual' ? {} : { legal_name: props.profile.legal_name ?? '' }),
    gstin: props.profile.gstin ?? '',
    phone: props.profile.phone ?? '',
    address: props.profile.address ?? '',
    area: props.profile.area ?? '',
    city: props.profile.city ?? '',
    state: props.profile.state ?? '',
    latitude: props.profile.latitude ?? '',
    longitude: props.profile.longitude ?? '',
    about: props.profile.about ?? '',
    logo: null,
});

const textareaClass =
    'flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-500/20';

const initial = computed(() => (props.profile.company_name ?? 'C').charAt(0).toUpperCase());

const onLogo = (e: Event) => {
    const file = (e.target as HTMLInputElement).files?.[0] ?? null;
    form.logo = file;
    if (file) preview.value = URL.createObjectURL(file);
};

const isIndividual = computed(() => props.profile.hiring_as === 'individual');
const industryChoices = computed(() => (isIndividual.value ? props.options.individual_work_types.map((w) => w.name) : props.options.industries));
// Karigars usually hired in that industry, offered as quick picks.
const skillSuggestions = computed(() => props.options.hiring_skills[form.industry] ?? props.options.hiring_skills.Other ?? []);

const cities = computed(() => citiesFor(form.state));
watch(() => form.state, () => {
    if (form.city && !cities.value.includes(form.city)) form.city = '';
});

// ── Map (replaces manual lat/long inputs) ───────────────────────────
// The pin follows the city, then the address once it is found; the
// employer can always drag it to the exact spot.
const {
    lat: mapLat,
    lng: mapLng,
    locating,
    moveByHand,
    placeAtNamedArea,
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

// The area under the city: it goes into the company address on jobs, so a
// changed address needs it too.
const {
    loading: areasLoading,
    names: areaChoices,
    find: findArea,
} = useAreas({
    place: () => ({ state: form.state, city: form.city }),
    chosen: () => form.area,
    near: () => null,
});
watch(
    () => form.city,
    () => (form.area = ''),
);
watch(
    () => form.area,
    (name) => {
        const area = findArea(name);
        if (name) placeAtNamedArea(name, area?.latitude != null && area?.longitude != null ? { latitude: Number(area.latitude), longitude: Number(area.longitude) } : null);
    },
);

// File uploads don't survive a real PATCH, so spoof it over POST.
const submit = () =>
    form.transform((data) => ({ ...data, _method: 'patch' })).post('/employer/profile', {
        preserveScroll: true,
        onError: showFormErrors,
    });
</script>

<template>
    <Head title="Company Profile" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader :icon="Building2" :title="$t('profile.companyTitle')" :description="$t('profile.companySubtitle')" />

        <form class="grid items-start gap-5 lg:grid-cols-2" @submit.prevent="submit">
            <div class="flex flex-col gap-5">
                <!-- Logo + name -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <div class="flex flex-col items-center gap-4 sm:flex-row sm:items-start">
                        <div class="relative">
                            <div class="flex size-24 items-center justify-center overflow-hidden rounded-2xl bg-primary text-3xl font-bold text-white shadow-lg shadow-rose-500/25">
                                <img v-if="preview" :src="preview" alt="Logo" class="size-full object-cover" @error="preview = null" />
                                <span v-else>{{ initial }}</span>
                            </div>
                            <label class="absolute -bottom-2 -right-2 flex size-9 cursor-pointer items-center justify-center rounded-full border-2 border-background bg-rose-500 text-white shadow-md transition hover:bg-rose-600">
                                <ImagePlus class="size-4" />
                                <input type="file" accept="image/*" class="hidden" @change="onLogo" />
                            </label>
                        </div>
                        <div class="flex-1 space-y-4">
                            <div class="grid gap-2">
                                <Label for="company_name">{{ $t('profile.companyName') }} <span v-if="profile.hiring_as !== 'individual'" class="text-rose-600">*</span></Label>
                                <Input id="company_name" v-model="form.company_name" />
                                <InputError :message="form.errors.company_name" />
                            </div>
                            <div v-if="!isIndividual" class="grid gap-2">
                                <Label for="legal_name">{{ $t('profile.legalName') }} <span class="text-rose-600">*</span></Label>
                                <Input id="legal_name" v-model="form.legal_name" maxlength="150" :disabled="legalNameLocked" />
                                <p class="text-xs text-muted-foreground">{{ $t(legalNameLocked ? 'profile.legalNameLocked' : 'profile.legalNameHint') }}</p>
                                <InputError :message="form.errors.legal_name" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="email">{{ $t('profile.email') }}</Label>
                                <Input id="email" type="email" v-model="form.email" placeholder="you@example.com" />
                                <p class="text-xs text-muted-foreground">{{ $t('profile.emailHint') }}</p>
                                <InputError :message="form.errors.email" />
                            </div>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div class="grid gap-2">
                                    <Label for="phone">{{ $t('common.phone') }}</Label>
                                    <Input id="phone" v-model="form.phone" placeholder="+91…" />
                                    <InputError :message="form.errors.phone" />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="gstin">{{ $t('profile.gstin') }} <span class="font-normal text-muted-foreground">({{ $t('profile.gstinHint') }})</span></Label>
                                    <Input id="gstin" v-model="form.gstin" maxlength="15" placeholder="22ABCDE1234F1ZA" class="uppercase" />
                                    <InputError :message="form.errors.gstin" />
                                </div>
                            </div>
                            <InputError :message="form.errors.logo" />
                        </div>
                    </div>
                </section>

                <!-- Business details, as in the app's profile edit -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="contact_name">{{ $t('profile.contactPerson') }} <span class="text-rose-600">*</span></Label>
                            <Input id="contact_name" v-model="form.name" maxlength="255" />
                            <InputError :message="form.errors.name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="industry">{{ isIndividual ? $t('profile.typeOfWork') : $t('profile.industry') }}</Label>
                            <select id="industry" v-model="form.industry" :class="textareaClass">
                                <option value="">—</option>
                                <option v-if="form.industry && !industryChoices.includes(form.industry)" :value="form.industry">{{ form.industry }}</option>
                                <option v-for="i in industryChoices" :key="i" :value="i">{{ i }}</option>
                            </select>
                            <InputError :message="form.errors.industry" />
                        </div>
                        <div v-if="form.industry === 'Other'" class="grid gap-2">
                            <Label for="industry_other">{{ $t('profile.industryOther') }}</Label>
                            <Input id="industry_other" v-model="form.industry_other" maxlength="100" />
                            <InputError :message="form.errors.industry_other" />
                        </div>
                        <div v-if="!isIndividual" class="grid gap-2">
                            <Label for="company_size">{{ $t('profile.companySize') }}</Label>
                            <select id="company_size" v-model="form.company_size" :class="textareaClass">
                                <option value="">—</option>
                                <option v-for="sz in options.company_sizes" :key="sz" :value="sz">{{ sz }}</option>
                            </select>
                            <InputError :message="form.errors.company_size" />
                        </div>
                    </div>
                    <div class="mt-4 grid gap-2">
                        <Label>{{ $t('profile.usuallyHiring') }}</Label>
                        <SkillTagInput v-model="form.hiring_categories" :suggestions="skillSuggestions" :placeholder="$t('profile.usuallyHiringPlaceholder')" />
                        <InputError :message="form.errors.hiring_categories" />
                    </div>
                </section>

                <!-- About + address -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <div class="grid gap-2">
                        <Label for="about">{{ $t('profile.about') }}</Label>
                        <textarea id="about" v-model="form.about" rows="4" :class="textareaClass" :placeholder="$t('profile.aboutPlaceholder')" />
                        <InputError :message="form.errors.about" />
                    </div>
                    <div class="mt-4 grid gap-2">
                        <Label for="address">{{ $t('profile.address') }}</Label>
                        <textarea id="address" v-model="form.address" rows="2" :class="textareaClass" />
                        <InputError :message="form.errors.address" />
                    </div>
                </section>
            </div>

            <div class="flex flex-col gap-5">
                <!-- Location -->
                <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                        <MapPin class="size-4 text-orange-500" /> {{ $t('common.location') }}
                    </h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="state">{{ $t('jobs.filters.state') }}</Label>
                            <CitySelect id="state" v-model="form.state" :cities="indianStates" :placeholder="$t('jobForm.selectState')" :search-placeholder="$t('jobForm.stateSearch')" no-match-key="jobForm.stateNoMatch" />
                            <InputError :message="form.errors.state" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="city">{{ $t('jobs.filters.city') }}</Label>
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
                        <Label for="area">{{ $t('setup.area') }}</Label>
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
                        <Label>{{ $t('profile.locationOnMap') }}</Label>
                        <p class="text-xs text-muted-foreground">
                            {{ locating ? $t('jobForm.locating') : $t('profile.addressMapHint') }}
                        </p>
                        <JobMap :lat="mapLat" :lng="mapLng" editable height="280px" @move="moveByHand" />
                        <InputError :message="form.errors.latitude || form.errors.longitude" />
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
    </div>
</template>
