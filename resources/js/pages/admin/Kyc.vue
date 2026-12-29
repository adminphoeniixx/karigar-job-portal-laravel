<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { AlertTriangle, Building2, Check, CircleCheck, FileQuestion, FileText, ShieldCheck, Sparkles, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminFilterBar from '@/components/AdminFilterBar.vue';
import AdminPager from '@/components/AdminPager.vue';
import DateCell from '@/components/DateCell.vue';
import DateRangeFilter from '@/components/DateRangeFilter.vue';
import FilterSearch from '@/components/FilterSearch.vue';
import KycCallNote from '@/components/KycCallNote.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useAdminAccess } from '@/composables/useAdminAccess';
import { useListFilters } from '@/composables/useListFilters';
import { adminDateTime } from '@/lib/adminDate';
import { photoText, photoTone, photoWrong, verdictText, verdictTone } from '@/lib/kycPhoto';
import type { PhotoCheck, PhotoVerdict } from '@/lib/kycPhoto';

interface DocSummary {
    type: 'aadhaar' | 'pan' | 'gst' | 'address_proof';
    label: string;
    // A residence proof: which kind was sent (it has no number).
    proof_type_label?: string | null;
    missing: boolean;
    // An optional document (GST) that was left out.
    not_given?: boolean;
    number: string | null;
    has_file: boolean;
    // What our own server read off the photo; null when it was not checked.
    photo_check: PhotoCheck | null;
    // Why the photo alone did not approve it, or that it did (Aadhaar of a karigar only).
    photo_verdict?: PhotoVerdict | null;
    alternate: { type: string; label: string; number: string | null; has_file: boolean; reason: string | null } | null;
    // What Decentro found; null when the number was not checked automatically.
    check: {
        status: 'initiated' | 'passed' | 'invalid' | 'error';
        via: 'registry' | 'digilocker';
        verified: boolean;
        name_matches: boolean | null;
        message: string | null;
        name: string | null;
        alt_name: string | null;
        detail: string | null;
    } | null;
}

interface KycRow {
    id: number;
    status: 'pending' | 'verified' | 'rejected';
    remarks: string | null;
    submitted_at: string | null;
    has_missing_documents: boolean;
    auto_verified: boolean;
    // A rejected account is rung about its KYC again: when, or why not.
    next_call: string | null;
    user: { id: number; name: string; email: string | null; phone: string | null; role: string };
    business: {
        type: string | null;
        type_label: string | null;
        company_name: string | null;
        legal_name: string | null;
        registered_address: string | null;
    } | null;
    documents: DocSummary[];
    digilocker: { state: 'verified' | 'opened' | 'failed' | 'not_used'; text: string } | null;
}

const props = defineProps<{
    documents: { data: KycRow[]; links: { url: string | null; label: string; active: boolean }[]; total?: number };
    filterStatus: string;
    filterRole: 'all' | 'worker' | 'employer';
    filterMissing: boolean;
    filterSearch: string;
    filterDates: { from: string | null; to: string | null };
    missingPending: number;
    callRule: { on: boolean; text: string } | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'KYC Review', href: '/admin/kyc' }] },
});

const { canManage } = useAdminAccess();

const statuses = ['pending', 'verified', 'rejected', 'all'];
const roles = ['all', 'worker', 'employer'] as const;
const roleTab = { all: 'Everyone', worker: 'Karigars', employer: 'Employers' } as const;

const statusPill: Record<string, string> = {
    verified: 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-300',
    rejected: 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300',
    pending: 'bg-amber-500/10 text-amber-600 ring-amber-500/20 dark:text-amber-300',
};

// The tabs and the box below them are one set of filters.
const { form, countOf, clear } = useListFilters('/admin/kyc', ['status', 'role', 'missing', 'q', 'from', 'to'] as const, {
    status: statuses.includes(props.filterStatus) ? props.filterStatus : 'all',
    role: props.filterRole === 'all' ? '' : props.filterRole,
    missing: props.filterMissing ? '1' : '',
    q: props.filterSearch,
    ...props.filterDates,
});

// "Clear" empties the box and leaves the tab the admin is on.
const clearBox = () => {
    const tab = { status: form.status, role: form.role, missing: form.missing };
    clear();
    Object.assign(form, tab);
};

const approve = (id: number) => router.post(`/admin/kyc/${id}/approve`, {}, { preserveScroll: true });

const reject = (id: number) => {
    const remarks = window.prompt('Reason for rejection? (the user sees this)');
    if (remarks) router.post(`/admin/kyc/${id}/reject`, { remarks }, { preserveScroll: true });
};

const roleLabel = (role: string) => (role === 'worker' ? 'karigar' : role);

// The review dialog shows one submission at a time: the open row is the only one in this list.
const selectedId = ref<number | null>(null);
const selectedRows = computed<KycRow[]>(() => props.documents.data.filter((row) => row.id === selectedId.value));

// Short names, so a row stays on one line; the full name shows on hover and in the review.
const docShort: Record<DocSummary['type'], string> = { aadhaar: 'Aadhaar', pan: 'PAN', gst: 'GST', address_proof: 'Address' };

// A document chip in the table: green when checked, amber when an alternate is sent,
// red when no file came in, and blue when a file is there but not checked yet.
const docTone = (d: DocSummary) => {
    if (photoWrong(d.photo_check)) {
        return 'bg-rose-500/10 text-rose-600 dark:text-rose-300';
    }
    if (d.not_given) {
        return 'bg-muted text-muted-foreground';
    }
    if (d.missing) {
        return 'bg-amber-500/10 text-amber-700 dark:text-amber-300';
    }
    if (d.check?.verified) {
        return 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300';
    }
    if (d.has_file) {
        return 'bg-sky-500/10 text-sky-700 dark:text-sky-300';
    }

    return 'bg-rose-500/10 text-rose-600 dark:text-rose-300';
};
</script>

<template>
    <Head title="KYC Review" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader :icon="ShieldCheck" title="KYC Review" description="What the automatic checks could not settle: compare, then approve or reject" :count="documents.total" />

        <KycCallNote :rule="callRule" />

        <div class="flex flex-wrap items-center gap-2">
            <button
                v-for="s in statuses"
                :key="s"
                class="rounded-full px-4 py-1.5 text-sm font-medium capitalize transition"
                :class="form.status === s ? 'bg-primary text-white shadow-md shadow-orange-600/25' : 'border bg-card text-muted-foreground hover:bg-muted'"
                @click="form.status = s"
            >
                {{ s }}
            </button>
            <span class="mx-1 h-6 w-px bg-border" />
            <button
                v-for="r in roles"
                :key="r"
                class="rounded-full px-4 py-1.5 text-sm font-medium capitalize transition"
                :class="(form.role || 'all') === r ? 'bg-foreground text-background' : 'border bg-card text-muted-foreground hover:bg-muted'"
                @click="form.role = r === 'all' ? '' : r"
            >
                {{ roleTab[r] }}
            </button>
            <span class="mx-1 h-6 w-px bg-border" />
            <button
                class="inline-flex items-center gap-1.5 rounded-full px-4 py-1.5 text-sm font-medium transition"
                :class="form.missing ? 'bg-amber-600 text-white' : 'border bg-card text-muted-foreground hover:bg-muted'"
                @click="form.missing = form.missing ? '' : '1'"
            >
                <FileQuestion class="size-4" /> Document not available
                <span v-if="missingPending" class="rounded-full bg-amber-500/20 px-1.5 text-xs">{{ missingPending }} pending</span>
            </button>
        </div>

        <AdminFilterBar :active="countOf(['q', 'from', 'to'])" @clear="clearBox">
            <FilterSearch v-model="form.q" placeholder="Name, company, phone or email…" />
            <DateRangeFilter v-model:from="form.from" v-model:to="form.to" label="Submitted" />
        </AdminFilterBar>

        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/40 text-xs tracking-wide text-muted-foreground uppercase">
                        <tr>
                            <th class="px-4 py-3 font-medium">Person</th>
                            <th class="px-4 py-3 font-medium">Submitted</th>
                            <th class="px-4 py-3 font-medium">Business</th>
                            <th class="px-4 py-3 font-medium">Documents</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 text-right font-medium">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="row in documents.data" :key="row.id" class="align-middle transition hover:bg-muted/30">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-white">
                                        {{ row.user.name?.charAt(0).toUpperCase() }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="truncate font-medium">{{ row.user.name }}</div>
                                        <div class="truncate text-xs text-muted-foreground">
                                            <span class="capitalize">{{ roleLabel(row.user.role) }}</span> · {{ row.user.phone ?? row.user.email }}
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-muted-foreground"><DateCell :value="adminDateTime(row.submitted_at, '')" /></td>
                            <td class="px-4 py-3">
                                <div v-if="row.business" class="text-sm">{{ row.business.type_label ?? 'Not given (older submission)' }}</div>
                                <div v-if="row.business?.legal_name" class="max-w-[220px] truncate text-xs text-muted-foreground">{{ row.business.legal_name }}</div>
                                <span v-if="!row.business" class="text-xs text-muted-foreground">Individual</span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                    <span v-for="d in row.documents" :key="d.type" class="rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap" :class="docTone(d)" :title="d.photo_check ? `${d.label}. ${photoText[d.photo_check]}` : d.not_given ? `${d.label}: not given` : d.label">
                                        {{ docShort[d.type] ?? d.label }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1">
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold capitalize ring-1 ring-inset" :class="statusPill[row.status]">
                                        {{ row.status }}
                                    </span>
                                    <span v-if="row.auto_verified" class="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2 py-0.5 text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                                        <Sparkles class="size-3" /> Auto
                                    </span>
                                    <span v-if="row.has_missing_documents" class="inline-flex items-center gap-1 rounded-full bg-amber-500/10 px-2 py-0.5 text-xs font-semibold text-amber-700 dark:text-amber-300">
                                        <FileQuestion class="size-3" /> Alternate
                                    </span>
                                </div>
                                <div v-if="row.next_call" class="mt-1 max-w-48 text-xs text-muted-foreground">{{ row.next_call }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-1.5 whitespace-nowrap">
                                    <button
                                        class="inline-flex items-center gap-1 rounded-lg border px-3 py-1.5 text-xs font-medium transition hover:bg-muted"
                                        @click="selectedId = row.id"
                                    >
                                        <FileText class="size-3.5" /> Review
                                    </button>
                                    <!-- Icons only below a wide screen, so the row fits a laptop. -->
                                    <button
                                        v-if="canManage"
                                        :disabled="row.status === 'verified'"
                                        class="inline-flex items-center gap-1 rounded-lg bg-emerald-500/10 px-2.5 py-1.5 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-500/20 disabled:opacity-40 dark:text-emerald-300"
                                        title="Approve"
                                        aria-label="Approve"
                                        @click="approve(row.id)"
                                    >
                                        <Check class="size-3.5" /> <span class="hidden 2xl:inline">Approve</span>
                                    </button>
                                    <button
                                        v-if="canManage"
                                        :disabled="row.status === 'rejected'"
                                        class="inline-flex items-center gap-1 rounded-lg bg-rose-500/10 px-2.5 py-1.5 text-xs font-semibold text-rose-600 transition hover:bg-rose-500/20 disabled:opacity-40 dark:text-rose-400"
                                        title="Reject"
                                        aria-label="Reject"
                                        @click="reject(row.id)"
                                    >
                                        <X class="size-3.5" /> <span class="hidden 2xl:inline">Reject</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="documents.data.length === 0">
                            <td colspan="6" class="px-5 py-16 text-center">
                                <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-muted text-muted-foreground">
                                    <ShieldCheck class="size-7" />
                                </div>
                                <p class="mt-4 font-medium">No submissions</p>
                                <p class="mt-1 text-sm text-muted-foreground">Nothing to review in this filter.</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <AdminPager :paginator="documents" noun="submissions" />

        <!-- The full review: every document, its number, its check and the alternate, for one submission. -->
        <Dialog :open="selectedRows.length > 0" @update:open="(open: boolean) => { if (!open) selectedId = null; }">
            <template v-for="row in selectedRows" :key="row.id">
                <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{{ row.user.name }}</DialogTitle>
                        <DialogDescription>
                            <span class="capitalize">{{ roleLabel(row.user.role) }}</span> · {{ row.user.phone ?? row.user.email }} · submitted {{ adminDateTime(row.submitted_at) }}
                        </DialogDescription>
                    </DialogHeader>

                    <div v-if="row.business" class="rounded-xl bg-muted/40 p-3 text-sm">
                        <div class="mb-1 flex items-center gap-1.5 text-xs font-semibold text-muted-foreground uppercase">
                            <Building2 class="size-3.5" /> {{ row.business.type_label ?? 'Business type not given (older submission)' }}
                        </div>
                        <div v-if="row.business.legal_name" class="font-medium">{{ row.business.legal_name }}</div>
                        <div v-if="row.business.company_name && row.business.company_name !== row.business.legal_name" class="text-xs text-muted-foreground">
                            Shown as: {{ row.business.company_name }}
                        </div>
                        <div v-if="row.business.registered_address" class="text-xs text-muted-foreground">{{ row.business.registered_address }}</div>
                    </div>

                    <ul class="grid gap-2 sm:grid-cols-2">
                        <li
                            v-for="d in row.documents"
                            :key="d.type"
                            class="rounded-xl border p-3 text-sm"
                            :class="d.missing ? 'border-amber-500/40 bg-amber-500/5' : ''"
                        >
                            <div class="text-xs font-semibold text-muted-foreground uppercase">{{ d.label }}</div>
                            <div v-if="d.photo_check" class="mt-1.5 flex items-center gap-1 rounded-lg px-2 py-1.5 text-xs font-medium" :class="photoTone(d.photo_check)">
                                <AlertTriangle v-if="photoWrong(d.photo_check)" class="size-3.5 shrink-0" />
                                <CircleCheck v-else-if="d.photo_check === 'ok'" class="size-3.5 shrink-0" />
                                {{ photoText[d.photo_check] }}
                            </div>
                            <div v-if="d.photo_verdict" class="mt-1.5 rounded-lg px-2 py-1.5 text-xs font-medium" :class="verdictTone(d.photo_verdict)">{{ verdictText[d.photo_verdict] }}</div>
                            <template v-if="d.missing && d.alternate">
                                <div class="mt-1 font-medium">Not available → {{ d.alternate.label }}</div>
                                <div v-if="d.alternate.number" class="font-mono text-xs">{{ d.alternate.number }}</div>
                                <p v-if="d.alternate.reason" class="mt-1 text-xs text-muted-foreground italic">“{{ d.alternate.reason }}”</p>
                                <a
                                    v-if="d.alternate.has_file"
                                    :href="`/admin/kyc/${row.id}/document/alt-${d.type}`"
                                    target="_blank"
                                    class="mt-2 inline-flex items-center gap-1 rounded-lg border bg-card px-2 py-1 text-xs text-muted-foreground transition hover:bg-muted"
                                >
                                    <FileText class="size-3" /> View {{ d.alternate.label }}
                                </a>
                            </template>
                            <div v-else-if="d.not_given" class="mt-1 text-muted-foreground">Not given (optional)</div>
                            <template v-else>
                                <div v-if="d.type === 'address_proof'" class="mt-1 font-medium">{{ d.proof_type_label ?? '—' }}</div>
                                <div v-else class="mt-1 font-mono">{{ d.number ?? '—' }}</div>
                                <a
                                    v-if="d.has_file"
                                    :href="`/admin/kyc/${row.id}/document/${d.type}`"
                                    target="_blank"
                                    class="mt-2 inline-flex items-center gap-1 rounded-lg border bg-card px-2 py-1 text-xs text-muted-foreground transition hover:bg-muted"
                                >
                                    <FileText class="size-3" /> View document
                                </a>
                                <div v-else-if="!d.check?.verified" class="mt-2 text-xs text-rose-600">No file uploaded</div>

                                <div v-if="d.type === 'aadhaar' && !d.check && row.digilocker" class="mt-2 rounded-lg bg-amber-500/10 px-2 py-1.5 text-xs font-medium text-amber-800 dark:text-amber-300">{{ row.digilocker.text }}</div>
                                <div v-if="d.check" class="mt-2 rounded-lg px-2 py-1.5 text-xs" :class="d.check.verified ? 'bg-emerald-500/10 text-emerald-800 dark:text-emerald-300' : 'bg-amber-500/10 text-amber-800 dark:text-amber-300'">
                                    <div class="flex items-center gap-1 font-semibold">
                                        <CircleCheck v-if="d.check.verified" class="size-3.5" />
                                        <AlertTriangle v-else class="size-3.5" />
                                        <template v-if="d.check.status === 'passed'">
                                            {{ d.check.via === 'digilocker' ? 'DigiLocker' : 'Registry' }}: {{ d.check.name_matches === false ? 'name mismatch' : 'match' }}
                                        </template>
                                        <template v-else-if="d.check.status === 'initiated'">DigiLocker opened, not finished yet</template>
                                        <template v-else>Not checked: {{ d.check.message ?? d.check.status }}</template>
                                    </div>
                                    <div v-if="d.check.name">On record: <span class="font-medium">{{ d.check.name }}</span></div>
                                    <div v-if="d.check.alt_name && d.check.alt_name !== d.check.name">Trade name: {{ d.check.alt_name }}</div>
                                    <div v-if="d.check.detail">Status: {{ d.check.detail }}</div>
                                </div>
                                <div v-else-if="!d.missing" class="mt-2 text-xs text-muted-foreground">Not checked automatically</div>
                            </template>
                        </li>
                    </ul>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                        <div class="text-xs text-muted-foreground">
                            <p v-if="row.remarks">Remarks: {{ row.remarks }}</p>
                            <p v-if="row.next_call">KYC call: {{ row.next_call }}</p>
                        </div>
                        <div v-if="canManage" class="flex items-center gap-1.5">
                            <button
                                :disabled="row.status === 'verified'"
                                class="inline-flex items-center gap-1 rounded-lg bg-emerald-500/10 px-3 py-1.5 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-500/20 disabled:opacity-40 dark:text-emerald-300"
                                @click="approve(row.id); selectedId = null"
                            >
                                <Check class="size-3.5" /> Approve
                            </button>
                            <button
                                :disabled="row.status === 'rejected'"
                                class="inline-flex items-center gap-1 rounded-lg bg-rose-500/10 px-3 py-1.5 text-xs font-semibold text-rose-600 transition hover:bg-rose-500/20 disabled:opacity-40 dark:text-rose-400"
                                @click="reject(row.id); selectedId = null"
                            >
                                <X class="size-3.5" /> Reject
                            </button>
                        </div>
                    </div>
                </DialogContent>
            </template>
        </Dialog>
    </div>
</template>
