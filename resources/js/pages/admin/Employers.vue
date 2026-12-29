<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Building2, Check, ImagePlus, MapPin, Pencil, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminFilterBar from '@/components/AdminFilterBar.vue';
import AdminPager from '@/components/AdminPager.vue';
import AiCallBoard from '@/components/AiCallBoard.vue';
import AiCallCell from '@/components/AiCallCell.vue';
import type { AiCall } from '@/components/AiCallCell.vue';
import AiCallTabs from '@/components/AiCallTabs.vue';
import CitySelect from '@/components/CitySelect.vue';
import DateCell from '@/components/DateCell.vue';
import DateRangeFilter from '@/components/DateRangeFilter.vue';
import DocumentsCell from '@/components/DocumentsCell.vue';
import DocumentViewer from '@/components/DocumentViewer.vue';
import type { AccountDocuments } from '@/components/DocumentViewer.vue';
import FilterField from '@/components/FilterField.vue';
import FilterSearch from '@/components/FilterSearch.vue';
import PageHeader from '@/components/PageHeader.vue';
import PlaceFilter from '@/components/PlaceFilter.vue';
import SkillTagInput from '@/components/SkillTagInput.vue';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useAdminAccess } from '@/composables/useAdminAccess';
import { useListFilters } from '@/composables/useListFilters';
import { citiesFor, indianStates } from '@/data/indianLocations';
import { panelControl, rowControl } from '@/lib/filterStyles';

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
    // The sign-up step they left at; null once finished.
    stopped_at: string | null;
    documents: AccountDocuments;
    ai_call: AiCall;
    suspended: boolean;
    joined: string;
    profile: Profile;
}

interface Profile {
    name: string;
    email: string;
    hiring_as: 'business' | 'contractor' | 'individual' | null;
    company_name: string | null;
    legal_name: string | null;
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
    employers: { data: Employer[]; links: { url: string | null; label: string; active: boolean }[]; total?: number };
    filters: Record<string, string | null>;
    plans: { id: number; name: string }[];
    callRule: { on: boolean; text: string } | null;
    callCounts: Record<string, number>;
    options: { hiring_as: string[]; industries: string[]; individual_work_types: string[]; company_sizes: string[]; crafts: string[] };
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Employers', href: '/admin/employers' }] } });

const { canManage } = useAdminAccess();

// The account whose documents are open, and which one was pressed.
const viewing = ref<{ person: Employer; key: string } | null>(null);

const extra = ['plan', 'status', 'jobs', 'hiring_as', 'industry'] as const;
const all = ['q', 'state', 'city', 'kyc', 'signup', 'docs', 'call', 'from', 'to', ...extra] as const;
const { form, countOf, clear } = useListFilters('/admin/employers', all, props.filters);

// Somebody hiring for their home gives a kind of work instead of an industry; both are kept in one field.
const businesses = [...new Set([...props.options.industries, ...props.options.individual_work_types])];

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
    legal_name: '',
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
        legal_name: p.legal_name ?? '',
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
</script>

<template>
    <Head title="Employers" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader :icon="Building2" title="Employers" description="All employer accounts with location filters" :count="employers.total" />

        <AiCallBoard :rule="callRule" @changed="router.reload({ only: ['employers', 'callCounts'] })" />

        <AdminFilterBar :active="countOf(all)" :more="countOf(extra)" @clear="clear">
            <FilterSearch v-model="form.q" placeholder="Name, company, phone, email…" />
            <PlaceFilter v-model:state="form.state" v-model:city="form.city" />
            <select v-model="form.kyc" aria-label="KYC" :class="rowControl">
                <option value="">Any KYC</option>
                <option value="verified">KYC verified</option>
                <option value="pending">KYC pending</option>
                <option value="rejected">KYC rejected</option>
                <option value="none">KYC not submitted</option>
            </select>
            <select v-model="form.signup" aria-label="Sign-up" :class="rowControl">
                <option value="">Any sign-up</option>
                <option value="unfinished">Sign-up not finished</option>
                <option value="finished">Sign-up finished</option>
            </select>
            <select v-model="form.docs" aria-label="Documents" :class="rowControl">
                <option value="">Any documents</option>
                <option value="sent">Documents sent</option>
                <option value="none">No document photo</option>
                <option value="problem">Photo looks wrong</option>
            </select>
            <DateRangeFilter v-model:from="form.from" v-model:to="form.to" label="Joined" />
            <template #more>
                <FilterField label="Plan running now">
                    <select v-model="form.plan" :class="panelControl">
                        <option value="">Any</option>
                        <option value="any">Has a plan</option>
                        <option value="none">No plan</option>
                        <option v-for="p in plans" :key="p.id" :value="String(p.id)">{{ p.name }}</option>
                    </select>
                </FilterField>
                <FilterField label="Account">
                    <select v-model="form.status" :class="panelControl">
                        <option value="">Any</option>
                        <option value="active">Active</option>
                        <option value="suspended">Suspended</option>
                    </select>
                </FilterField>
                <FilterField label="Jobs">
                    <select v-model="form.jobs" :class="panelControl">
                        <option value="">Any</option>
                        <option value="posted">Has posted a job</option>
                        <option value="none">Never posted a job</option>
                    </select>
                </FilterField>
                <FilterField label="Hiring as">
                    <select v-model="form.hiring_as" :class="panelControl">
                        <option value="">Any</option>
                        <option v-for="h in options.hiring_as" :key="h" :value="h">{{ hiringAsLabel[h] ?? h }}</option>
                    </select>
                </FilterField>
                <FilterField label="Industry or kind of work">
                    <select v-model="form.industry" :class="panelControl">
                        <option value="">Any</option>
                        <option v-for="b in businesses" :key="b" :value="b">{{ b }}</option>
                    </select>
                </FilterField>
            </template>
        </AdminFilterBar>

        <AiCallTabs v-if="callRule" v-model="form.call" :counts="callCounts" />

        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-muted/40 text-left text-xs uppercase tracking-wide text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">Employer</th>
                            <th class="px-4 py-3 font-medium">Location</th>
                            <th class="px-4 py-3 font-medium">Jobs</th>
                            <th class="px-4 py-3 font-medium">Plan</th>
                            <th class="px-4 py-3 font-medium">KYC</th>
                            <th class="px-4 py-3 font-medium">Documents</th>
                            <th class="px-4 py-3 font-medium">AI call</th>
                            <th class="px-4 py-3 font-medium">Joined</th>
                            <th class="px-4 py-3"><span class="sr-only">Edit</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="e in employers.data" :key="e.id" class="border-t transition hover:bg-muted/30">
                            <td class="px-4 py-3.5">
                                <div class="flex items-center gap-2 font-medium">
                                    <Link :href="`/admin/employers/${e.id}`" class="text-primary hover:underline">{{ e.company || e.name }}</Link>
                                    <span v-if="e.suspended" class="rounded-full bg-rose-500/10 px-2 py-0.5 text-[10px] font-semibold text-rose-600 dark:text-rose-300">Suspended</span>
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    <template v-if="e.company">{{ e.name }} · </template>{{ e.phone ? `+91 ${e.phone}` : e.email }}
                                </div>
                                <div v-if="e.stopped_at" class="my-1 text-xs">
                                    <span class="rounded-full bg-amber-500/10 px-2 py-0.5 font-semibold whitespace-nowrap text-amber-700 dark:text-amber-300">Sign-up not finished</span>
                                    <span class="mt-0.5 block text-amber-700 dark:text-amber-300">Stopped at: {{ e.stopped_at }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3.5 text-muted-foreground">
                                <span class="inline-flex items-center gap-1"><MapPin class="size-3.5" /> {{ [e.city, e.state].filter(Boolean).join(', ') || '—' }}</span>
                            </td>
                            <td class="px-4 py-3.5 font-medium tabular-nums">{{ e.jobs }}</td>
                            <td class="px-4 py-3.5">
                                <span v-if="e.plan" class="rounded-full bg-orange-500/10 px-2.5 py-0.5 text-xs font-semibold text-orange-600 dark:text-orange-300">{{ e.plan }}</span>
                                <span v-else class="text-xs text-muted-foreground">—</span>
                            </td>
                            <td class="px-4 py-3.5">
                                <span v-if="e.kyc" class="rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize" :class="kycPill[e.kyc] ?? 'bg-muted text-muted-foreground'">{{ e.kyc }}</span>
                                <span v-else class="text-xs text-muted-foreground">Not submitted</span>
                            </td>
                            <td class="px-4 py-3.5"><DocumentsCell :documents="e.documents" @open="(key) => (viewing = { person: e, key })" /></td>
                            <td class="px-4 py-3.5"><AiCallCell :call="e.ai_call" :person="e" /></td>
                            <td class="px-4 py-3.5 text-muted-foreground"><DateCell :value="e.joined" /></td>
                            <td class="px-4 py-3.5 text-right">
                                <button
                                    v-if="canManage"
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition hover:bg-muted"
                                    @click="openEdit(e)"
                                >
                                    <Pencil class="size-3.5" /> Edit
                                </button>
                            </td>
                        </tr>
                        <tr v-if="employers.data.length === 0">
                            <td colspan="9" class="px-5 py-16 text-center text-muted-foreground">No employers match these filters.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <DocumentViewer :person="viewing?.person ?? null" :start="viewing?.key ?? null" @close="viewing = null" />

        <AdminPager :paginator="employers" noun="employers" />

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
                        <div v-if="edit.hiring_as !== 'individual'" class="grid gap-1.5">
                            <label for="e-legal" class="text-sm font-medium">Legal name <span class="text-rose-600">*</span></label>
                            <input id="e-legal" v-model="edit.legal_name" :class="inputClass" maxlength="150" placeholder="As on the GST certificate or PAN" />
                            <p v-if="edit.errors.legal_name" class="text-xs text-rose-500">{{ edit.errors.legal_name }}</p>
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
