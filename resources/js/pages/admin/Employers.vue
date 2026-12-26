<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Building2, Check, ImagePlus, MapPin, Pencil, Search, Trash2, X } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import CitySelect from '@/components/CitySelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import SkillTagInput from '@/components/SkillTagInput.vue';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { citiesFor, indianStates } from '@/data/indianLocations';

interface Employer {
    id: number;
    name: string;
    company: string | null;
    phone: string | null;
    email: string;
    city: string | null;
    state: string | null;
    jobs: number;
    plan: string | null;
    kyc: string | null;
    suspended: boolean;
    joined: string;
    profile: Profile;
}

interface Profile {
    name: string;
    email: string;
    hiring_as: 'business' | 'contractor' | 'individual' | null;
    company_name: string | null;
    industry: string | null;
    industry_other: string | null;
    company_size: string | null;
    hiring_categories: string[];
    phone: string | null;
    gstin: string | null;
    address: string | null;
    area: string | null;
    city: string | null;
    state: string | null;
    about: string | null;
    logo_url: string | null;
}

const props = defineProps<{
    employers: { data: Employer[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { q?: string; state?: string; city?: string; status?: string };
    options: { hiring_as: string[]; industries: string[]; individual_work_types: string[]; company_sizes: string[]; crafts: string[] };
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Employers', href: '/admin/employers' }] } });

const form = reactive({
    q: props.filters.q ?? '',
    state: props.filters.state ?? '',
    city: props.filters.city ?? '',
    status: props.filters.status ?? '',
});

const cities = computed(() => citiesFor(form.state));

let timer: ReturnType<typeof setTimeout> | undefined;
const run = () => {
    const params = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== ''));
    router.get('/admin/employers', params, { preserveState: true, preserveScroll: true, replace: true });
};
watch(
    () => ({ ...form }),
    (val, old) => {
        if (val.state !== old.state && form.city && !cities.value.includes(form.city)) form.city = '';
        clearTimeout(timer);
        timer = setTimeout(run, 350);
    },
);

const clearAll = () => {
    form.q = form.state = form.city = form.status = '';
};

const kycPill: Record<string, string> = {
    verified: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-300',
    pending: 'bg-amber-500/10 text-amber-600 dark:text-amber-300',
    rejected: 'bg-rose-500/10 text-rose-600 dark:text-rose-300',
};

// ── Edit popup (QA 17 Dec 2026) ─────────────────────────────────────
const editing = ref<Employer | null>(null);
const editOpen = ref(false);
const logoPreview = ref<string | null>(null);
const edit = useForm({
    name: '',
    email: '',
    hiring_as: '' as string,
    company_name: '',
    industry: '',
    industry_other: '',
    company_size: '',
    hiring_categories: [] as string[],
    phone: '',
    gstin: '',
    address: '',
    area: '',
    city: '',
    state: '',
    about: '',
    logo: null as File | null,
    remove_logo: false,
});
const editCities = computed(() => citiesFor(edit.state));
const industryChoices = computed(() => (edit.hiring_as === 'individual' ? props.options.individual_work_types : props.options.industries));
const hiringAsLabel: Record<string, string> = { business: 'Business / Company', contractor: 'Contractor', individual: 'Individual / Household' };

const openEdit = (e: Employer) => {
    editing.value = e;
    const p = e.profile;
    edit.clearErrors();
    Object.assign(edit, {
        name: p.name ?? '',
        email: p.email ?? '',
        hiring_as: p.hiring_as ?? '',
        company_name: p.company_name ?? '',
        industry: p.industry ?? '',
        industry_other: p.industry_other ?? '',
        company_size: p.company_size ?? '',
        hiring_categories: [...(p.hiring_categories ?? [])],
        phone: p.phone ?? '',
        gstin: p.gstin ?? '',
        address: p.address ?? '',
        area: p.area ?? '',
        city: p.city ?? '',
        state: p.state ?? '',
        about: p.about ?? '',
        logo: null,
        remove_logo: false,
    });
    logoPreview.value = p.logo_url;
    editOpen.value = true;
};

const onLogo = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    edit.logo = file;
    edit.remove_logo = false;
    logoPreview.value = file ? URL.createObjectURL(file) : editing.value?.profile.logo_url ?? null;
};
const removeLogo = () => {
    edit.logo = null;
    edit.remove_logo = true;
    logoPreview.value = null;
};

const saveEdit = () => {
    if (!editing.value) return;
    edit.transform((data) => ({ ...data, hiring_as: data.hiring_as || null })).post(`/admin/employers/${editing.value.id}/profile`, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => (editOpen.value = false),
    });
};

const inputClass = 'w-full rounded-xl border bg-background px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40';

const go = (url: string | null) => url && router.get(url, {}, { preserveState: true, preserveScroll: true });
</script>

<template>
    <Head title="Employers" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader :icon="Building2" title="Employers" description="All employer accounts with location filters" />

        <!-- Filters -->
        <div class="flex flex-wrap items-center gap-2 rounded-2xl border bg-card p-3 shadow-sm">
            <div class="flex min-w-52 flex-1 items-center gap-2 rounded-xl bg-accent px-3">
                <Search class="size-4 text-accent-foreground/70" />
                <input v-model="form.q" placeholder="Name, company, phone, email…" class="flex-1 bg-transparent py-2 text-sm outline-none placeholder:text-muted-foreground" />
            </div>
            <select v-model="form.state" class="h-9 rounded-xl border bg-background px-3 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/30">
                <option value="">All states</option>
                <option v-for="st in indianStates" :key="st" :value="st">{{ st }}</option>
            </select>
            <select v-model="form.city" :disabled="!form.state" class="h-9 rounded-xl border bg-background px-3 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/30 disabled:opacity-50">
                <option value="">All cities</option>
                <option v-for="c in cities" :key="c" :value="c">{{ c }}</option>
            </select>
            <select v-model="form.status" class="h-9 rounded-xl border bg-background px-3 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/30">
                <option value="">Any status</option>
                <option value="active">Active</option>
                <option value="suspended">Suspended</option>
            </select>
            <button v-if="form.q || form.state || form.city || form.status" class="inline-flex h-9 items-center gap-1 rounded-xl border px-3 text-sm text-muted-foreground hover:bg-muted" @click="clearAll">
                <X class="size-4" /> Clear
            </button>
        </div>

        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-muted/40 text-left text-xs uppercase tracking-wide text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 font-medium">Employer</th>
                            <th class="px-5 py-3 font-medium">Location</th>
                            <th class="px-5 py-3 font-medium">Jobs</th>
                            <th class="px-5 py-3 font-medium">Plan</th>
                            <th class="px-5 py-3 font-medium">KYC</th>
                            <th class="px-5 py-3 font-medium">Joined</th>
                            <th class="px-5 py-3"><span class="sr-only">Edit</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="e in employers.data" :key="e.id" class="border-t transition hover:bg-muted/30">
                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-2 font-medium">
                                    <Link :href="`/admin/employers/${e.id}`" class="text-primary hover:underline">{{ e.company || e.name }}</Link>
                                    <span v-if="e.suspended" class="rounded-full bg-rose-500/10 px-2 py-0.5 text-[10px] font-semibold text-rose-600 dark:text-rose-300">Suspended</span>
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    <template v-if="e.company">{{ e.name }} · </template>{{ e.phone ? `+91 ${e.phone}` : e.email }}
                                </div>
                                <div v-if="!e.company && !e.profile.hiring_as" class="mt-0.5 text-[11px] font-medium text-amber-700 dark:text-amber-300">Profile not set up</div>
                            </td>
                            <td class="px-5 py-3.5 text-muted-foreground">
                                <span class="inline-flex items-center gap-1"><MapPin class="size-3.5" /> {{ [e.city, e.state].filter(Boolean).join(', ') || '—' }}</span>
                            </td>
                            <td class="px-5 py-3.5 font-medium tabular-nums">{{ e.jobs }}</td>
                            <td class="px-5 py-3.5">
                                <span v-if="e.plan" class="rounded-full bg-orange-500/10 px-2.5 py-0.5 text-xs font-semibold text-orange-600 dark:text-orange-300">{{ e.plan }}</span>
                                <span v-else class="text-xs text-muted-foreground">—</span>
                            </td>
                            <td class="px-5 py-3.5">
                                <span v-if="e.kyc" class="rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize" :class="kycPill[e.kyc] ?? 'bg-muted text-muted-foreground'">{{ e.kyc }}</span>
                                <span v-else class="text-xs text-muted-foreground">Not submitted</span>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-muted-foreground">{{ e.joined }}</td>
                            <td class="px-5 py-3.5 text-right">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition hover:bg-muted"
                                    @click="openEdit(e)"
                                >
                                    <Pencil class="size-3.5" /> Edit
                                </button>
                            </td>
                        </tr>
                        <tr v-if="employers.data.length === 0">
                            <td colspan="7" class="px-5 py-16 text-center text-muted-foreground">No employers match these filters.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-if="employers.links.length > 3" class="flex flex-wrap justify-center gap-1">
            <button
                v-for="(link, i) in employers.links"
                :key="i"
                :disabled="!link.url"
                class="min-w-9 rounded-lg border px-3 py-1.5 text-sm transition disabled:opacity-40"
                :class="link.active ? 'border-orange-500 bg-orange-500/10 font-semibold text-orange-600 dark:text-orange-300' : 'hover:bg-muted'"
                @click="go(link.url)"
                v-html="link.label"
            />
        </div>

        <!-- Edit employer profile -->
        <Dialog v-model:open="editOpen">
            <DialogContent class="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>Edit employer profile</DialogTitle>
                    <DialogDescription>
                        {{ editing?.phone ? `+91 ${editing.phone}` : '' }} · Changes show on their jobs, company page and invoices from now on.
                    </DialogDescription>
                </DialogHeader>

                <form id="employer-form" class="grid gap-5" @submit.prevent="saveEdit">
                    <!-- Logo -->
                    <div class="flex items-center gap-4">
                        <img v-if="logoPreview" :src="logoPreview" alt="" class="size-16 rounded-xl border bg-white object-contain" />
                        <div v-else class="flex size-16 items-center justify-center rounded-xl bg-muted text-xl font-bold text-muted-foreground">
                            {{ (edit.company_name || edit.name || '?').charAt(0).toUpperCase() }}
                        </div>
                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition hover:bg-muted">
                            <ImagePlus class="size-3.5" /> {{ logoPreview ? 'Change logo' : 'Upload logo' }}
                            <input type="file" accept="image/*" class="hidden" @change="onLogo" />
                        </label>
                        <button v-if="logoPreview" type="button" class="inline-flex items-center gap-1 text-xs font-medium text-rose-600" @click="removeLogo">
                            <Trash2 class="size-3.5" /> Remove
                        </button>
                        <p v-if="edit.errors.logo" class="text-xs text-rose-500">{{ edit.errors.logo }}</p>
                    </div>

                    <div class="grid gap-1.5">
                        <span class="text-sm font-medium">Hiring as</span>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="h in options.hiring_as"
                                :key="h"
                                type="button"
                                class="rounded-full border px-3.5 py-1.5 text-xs font-semibold transition"
                                :class="edit.hiring_as === h ? 'border-orange-500 bg-orange-500/10 text-orange-700 dark:text-orange-300' : 'hover:border-orange-300'"
                                @click="edit.hiring_as = h"
                            >
                                {{ hiringAsLabel[h] ?? h }}
                            </button>
                        </div>
                        <p v-if="!edit.hiring_as" class="text-xs text-amber-700 dark:text-amber-300">Not chosen: the employer is asked to finish "Set up your profile" at their next login.</p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div v-if="edit.hiring_as !== 'individual'" class="grid gap-1.5">
                            <label for="e-company" class="text-sm font-medium">Company name <span class="text-rose-600">*</span></label>
                            <input id="e-company" v-model="edit.company_name" :class="inputClass" maxlength="255" />
                            <p v-if="edit.errors.company_name" class="text-xs text-rose-500">{{ edit.errors.company_name }}</p>
                        </div>
                        <div class="grid gap-1.5">
                            <label for="e-name" class="text-sm font-medium">Contact person <span class="text-rose-600">*</span></label>
                            <input id="e-name" v-model="edit.name" :class="inputClass" maxlength="255" />
                            <p v-if="edit.errors.name" class="text-xs text-rose-500">{{ edit.errors.name }}</p>
                        </div>
                        <div class="grid gap-1.5">
                            <label for="e-email" class="text-sm font-medium">Email (for invoices)</label>
                            <input id="e-email" v-model="edit.email" type="email" :class="inputClass" />
                            <p v-if="edit.errors.email" class="text-xs text-rose-500">{{ edit.errors.email }}</p>
                        </div>
                        <div class="grid gap-1.5">
                            <label for="e-phone" class="text-sm font-medium">Business phone</label>
                            <input id="e-phone" v-model="edit.phone" :class="inputClass" maxlength="20" />
                            <p v-if="edit.errors.phone" class="text-xs text-rose-500">{{ edit.errors.phone }}</p>
                        </div>
                        <div class="grid gap-1.5">
                            <label for="e-industry" class="text-sm font-medium">{{ edit.hiring_as === 'individual' ? 'Type of work' : 'Industry' }}</label>
                            <select id="e-industry" v-model="edit.industry" :class="inputClass">
                                <option value="">—</option>
                                <option v-if="edit.industry && !industryChoices.includes(edit.industry)" :value="edit.industry">{{ edit.industry }}</option>
                                <option v-for="i in industryChoices" :key="i" :value="i">{{ i }}</option>
                            </select>
                        </div>
                        <div v-if="edit.industry === 'Other'" class="grid gap-1.5">
                            <label for="e-industry-other" class="text-sm font-medium">Other (their words)</label>
                            <input id="e-industry-other" v-model="edit.industry_other" :class="inputClass" maxlength="100" />
                        </div>
                        <div v-if="edit.hiring_as !== 'individual'" class="grid gap-1.5">
                            <label for="e-size" class="text-sm font-medium">Company size</label>
                            <select id="e-size" v-model="edit.company_size" :class="inputClass">
                                <option value="">—</option>
                                <option v-for="sz in options.company_sizes" :key="sz" :value="sz">{{ sz }}</option>
                            </select>
                        </div>
                        <div v-if="edit.hiring_as !== 'individual'" class="grid gap-1.5">
                            <label for="e-gstin" class="text-sm font-medium">GSTIN</label>
                            <input id="e-gstin" v-model="edit.gstin" :class="inputClass" class="uppercase" maxlength="15" />
                            <p v-if="edit.errors.gstin" class="text-xs text-rose-500">{{ edit.errors.gstin }}</p>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-1.5">
                            <label for="e-state" class="text-sm font-medium">State</label>
                            <select id="e-state" v-model="edit.state" :class="inputClass" @change="edit.city = ''; edit.area = ''">
                                <option value="">—</option>
                                <option v-for="st in indianStates" :key="st" :value="st">{{ st }}</option>
                            </select>
                        </div>
                        <div class="grid gap-1.5">
                            <label for="e-city" class="text-sm font-medium">City</label>
                            <CitySelect id="e-city" v-model="edit.city" :cities="editCities" :disabled="!edit.state" placeholder="Select city" />
                        </div>
                        <div class="grid gap-1.5">
                            <label for="e-area" class="text-sm font-medium">Area / locality</label>
                            <input id="e-area" v-model="edit.area" :class="inputClass" maxlength="120" />
                        </div>
                        <div class="grid gap-1.5">
                            <label for="e-address" class="text-sm font-medium">Address</label>
                            <input id="e-address" v-model="edit.address" :class="inputClass" maxlength="500" />
                        </div>
                    </div>

                    <div class="grid gap-1.5">
                        <span class="text-sm font-medium">Karigars they hire</span>
                        <SkillTagInput v-model="edit.hiring_categories" :suggestions="options.crafts" placeholder="Add a craft and press Enter…" />
                        <p v-if="edit.errors.hiring_categories" class="text-xs text-rose-500">{{ edit.errors.hiring_categories }}</p>
                    </div>

                    <div class="grid gap-1.5">
                        <label for="e-about" class="text-sm font-medium">About the company</label>
                        <textarea id="e-about" v-model="edit.about" rows="3" maxlength="2000" :class="inputClass"></textarea>
                    </div>
                </form>

                <DialogFooter class="gap-2">
                    <button type="button" class="rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted" @click="editOpen = false">Cancel</button>
                    <button
                        type="submit"
                        form="employer-form"
                        :disabled="edit.processing"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2 text-sm font-semibold text-white transition hover:opacity-90 disabled:opacity-60"
                    >
                        <Check class="size-4" /> Save profile
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
