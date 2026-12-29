<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { HardHat, MapPin } from '@lucide/vue';
import { ref } from 'vue';
import AdminFilterBar from '@/components/AdminFilterBar.vue';
import AdminPager from '@/components/AdminPager.vue';
import AiCallBoard from '@/components/AiCallBoard.vue';
import AiCallCell from '@/components/AiCallCell.vue';
import type { AiCall } from '@/components/AiCallCell.vue';
import AiCallTabs from '@/components/AiCallTabs.vue';
import DateCell from '@/components/DateCell.vue';
import DateRangeFilter from '@/components/DateRangeFilter.vue';
import DocumentsCell from '@/components/DocumentsCell.vue';
import DocumentViewer from '@/components/DocumentViewer.vue';
import type { AccountDocuments } from '@/components/DocumentViewer.vue';
import FilterField from '@/components/FilterField.vue';
import FilterSearch from '@/components/FilterSearch.vue';
import PageHeader from '@/components/PageHeader.vue';
import PlaceFilter from '@/components/PlaceFilter.vue';
import { useListFilters } from '@/composables/useListFilters';
import { commonSkills } from '@/data/skills';
import { panelControl, rowControl } from '@/lib/filterStyles';

interface Worker {
    id: number;
    name: string;
    // The sign-up step they left at; null once finished.
    stopped_at: string | null;
    phone: string | null;
    email: string;
    skills: string[];
    city: string | null;
    state: string | null;
    experience: number | null;
    available: boolean;
    kyc: string | null;
    documents: AccountDocuments;
    suspended: boolean;
    joined: string;
    ai_call: AiCall;
}

const props = defineProps<{
    workers: { data: Worker[]; links: { url: string | null; label: string; active: boolean }[]; total?: number };
    filters: Record<string, string | number | boolean | null>;
    options: { education: string[]; languages: string[] };
    callRule: { on: boolean; text: string } | null;
    callCounts: Record<string, number>;
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Karigars', href: '/admin/karigars' }] } });

// The account whose documents are open, and which one was pressed.
const viewing = ref<{ person: Worker; key: string } | null>(null);

const extra = ['available', 'status', 'exp_min', 'exp_max', 'gender', 'education', 'language'] as const;
const all = ['q', 'skill', 'state', 'city', 'kyc', 'signup', 'docs', 'call', 'from', 'to', ...extra] as const;
const { form, countOf, clear } = useListFilters('/admin/karigars', all, props.filters);

const kycPill: Record<string, string> = {
    verified: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-300',
    pending: 'bg-amber-500/10 text-amber-600 dark:text-amber-300',
    rejected: 'bg-rose-500/10 text-rose-600 dark:text-rose-300',
};
</script>

<template>
    <Head title="Karigars" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader :icon="HardHat" title="Karigars" description="All karigar accounts with skill & location filters" :count="workers.total" />

        <AiCallBoard :rule="callRule" @changed="router.reload({ only: ['workers', 'callCounts'] })" />

        <AdminFilterBar :active="countOf(all)" :more="countOf(extra)" @clear="clear">
            <FilterSearch v-model="form.q" placeholder="Name, phone, email…" />
            <input v-model="form.skill" list="admin-skills" placeholder="Skill" aria-label="Skill" :class="rowControl" class="w-32" />
            <datalist id="admin-skills">
                <option v-for="s in commonSkills" :key="s" :value="s" />
            </datalist>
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
                <FilterField label="Available for work">
                    <select v-model="form.available" :class="panelControl">
                        <option value="">Any</option>
                        <option value="1">Yes</option>
                        <option value="0">No</option>
                    </select>
                </FilterField>
                <FilterField label="Account">
                    <select v-model="form.status" :class="panelControl">
                        <option value="">Any</option>
                        <option value="active">Active</option>
                        <option value="suspended">Suspended</option>
                    </select>
                </FilterField>
                <FilterField label="Gender">
                    <select v-model="form.gender" :class="panelControl">
                        <option value="">Any</option>
                        <option value="male">Male</option>
                        <option value="female">Female</option>
                        <option value="other">Other</option>
                    </select>
                </FilterField>
                <FilterField label="Experience, at least (years)">
                    <input v-model="form.exp_min" type="number" min="0" max="80" placeholder="0" :class="panelControl" />
                </FilterField>
                <FilterField label="Experience, at most (years)">
                    <input v-model="form.exp_max" type="number" min="0" max="80" placeholder="Any" :class="panelControl" />
                </FilterField>
                <FilterField label="Education">
                    <select v-model="form.education" :class="panelControl">
                        <option value="">Any</option>
                        <option v-for="e in options.education" :key="e" :value="e">{{ e }}</option>
                    </select>
                </FilterField>
                <FilterField label="Speaks">
                    <select v-model="form.language" :class="panelControl">
                        <option value="">Any language</option>
                        <option v-for="l in options.languages" :key="l" :value="l">{{ l }}</option>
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
                            <th class="px-4 py-3 font-medium">Karigar</th>
                            <th class="px-4 py-3 font-medium">Skills</th>
                            <th class="px-4 py-3 font-medium">Location</th>
                            <th class="px-4 py-3 font-medium">Exp</th>
                            <th class="px-4 py-3 font-medium">KYC</th>
                            <th class="px-4 py-3 font-medium">Documents</th>
                            <th class="px-4 py-3 font-medium">Available</th>
                            <th class="px-4 py-3 font-medium">AI call</th>
                            <th class="px-4 py-3 font-medium">Joined</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="w in workers.data" :key="w.id" class="border-t transition hover:bg-muted/30">
                            <td class="px-4 py-3.5">
                                <div class="flex items-center gap-2 font-medium">
                                    <Link :href="`/admin/karigars/${w.id}`" class="text-primary hover:underline">{{ w.name }}</Link>
                                    <span v-if="w.suspended" class="rounded-full bg-rose-500/10 px-2 py-0.5 text-[10px] font-semibold text-rose-600 dark:text-rose-300">Suspended</span>
                                </div>
                                <div v-if="w.stopped_at" class="my-1 text-xs">
                                    <span class="rounded-full bg-amber-500/10 px-2 py-0.5 font-semibold whitespace-nowrap text-amber-700 dark:text-amber-300">Sign-up not finished</span>
                                    <span class="mt-0.5 block text-amber-700 dark:text-amber-300">Stopped at: {{ w.stopped_at }}</span>
                                </div>
                                <div class="text-xs text-muted-foreground">{{ w.phone ? `+91 ${w.phone}` : w.email }}</div>
                            </td>
                            <td class="max-w-56 px-4 py-3.5">
                                <div class="flex flex-wrap gap-1">
                                    <span v-for="s in w.skills.slice(0, 3)" :key="s" class="rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground">{{ s }}</span>
                                    <span v-if="w.skills.length > 3" class="text-[11px] text-muted-foreground">+{{ w.skills.length - 3 }}</span>
                                    <span v-if="!w.skills.length" class="text-xs text-muted-foreground">—</span>
                                </div>
                            </td>
                            <td class="px-4 py-3.5 text-muted-foreground">
                                <span v-if="w.city || w.state" class="inline-flex items-center gap-1"><MapPin class="size-3.5" /> {{ [w.city, w.state].filter(Boolean).join(', ') }}</span>
                                <span v-else class="text-xs font-medium text-amber-700 dark:text-amber-300">Not filled yet</span>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap tabular-nums text-muted-foreground">{{ w.experience != null ? `${w.experience} yrs` : '—' }}</td>
                            <td class="px-4 py-3.5">
                                <span v-if="w.kyc" class="rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize" :class="kycPill[w.kyc] ?? 'bg-muted text-muted-foreground'">{{ w.kyc }}</span>
                                <span v-else class="text-xs text-muted-foreground">Not submitted</span>
                            </td>
                            <td class="px-4 py-3.5"><DocumentsCell :documents="w.documents" @open="(key) => (viewing = { person: w, key })" /></td>
                            <td class="px-4 py-3.5">
                                <span class="size-2.5 rounded-full" :class="w.available ? 'inline-block bg-emerald-500' : 'inline-block bg-muted-foreground/30'"></span>
                            </td>
                            <td class="px-4 py-3.5"><AiCallCell :call="w.ai_call" :person="w" /></td>
                            <td class="px-4 py-3.5 text-muted-foreground"><DateCell :value="w.joined" /></td>
                        </tr>
                        <tr v-if="workers.data.length === 0">
                            <td colspan="9" class="px-5 py-16 text-center text-muted-foreground">No karigars match these filters.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <DocumentViewer :person="viewing?.person ?? null" :start="viewing?.key ?? null" @close="viewing = null" />

        <AdminPager :paginator="workers" noun="karigars" />
    </div>
</template>
