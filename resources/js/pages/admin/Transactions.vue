<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Bell, FileText, Mail, Receipt, Send } from '@lucide/vue';
import { ref } from 'vue';
import AdminFilterBar from '@/components/AdminFilterBar.vue';
import AdminPager from '@/components/AdminPager.vue';
import DateCell from '@/components/DateCell.vue';
import DateRangeFilter from '@/components/DateRangeFilter.vue';
import FilterSearch from '@/components/FilterSearch.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useAdminAccess } from '@/composables/useAdminAccess';
import { useListFilters } from '@/composables/useListFilters';
import { rowControl } from '@/lib/filterStyles';

interface PaymentRow {
    id: number;
    number: string;
    issued: string | null;
    employer: { name: string; contact: string | null };
    plan: string;
    taxable: number;
    gst: number;
    total: number;
    payment_id: string | null;
    pdf: string;
    // When it last went to the employer, and the address when it went by email.
    sent_at: string | null;
    emailed_to: string | null;
    can_send: boolean;
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total?: number;
    from?: number | null;
    to?: number | null;
    current_page?: number;
    last_page?: number;
}

const props = defineProps<{
    filters: Record<string, string | null>;
    plans: string[];
    totals: { count: number; paid: number; gst: number };
    invoices: Paginated<PaymentRow>;
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Transactions', href: '/admin/transactions' }] } });

const { canManage } = useAdminAccess();

const all = ['q', 'plan', 'sent', 'from', 'to'] as const;
const { form, countOf, clear } = useListFilters('/admin/transactions', all, props.filters);

const sending = ref<number | null>(null);
const sendAgain = (row: PaymentRow) => {
    if (!window.confirm(`Send invoice ${row.number} to ${row.employer.name}${row.sent_at ? ' again' : ''}?`)) return;
    sending.value = row.id;
    router.post(`/admin/transactions/${row.id}/send`, {}, { preserveScroll: true, onFinish: () => (sending.value = null) });
};

const inr = (value: number) => '₹' + value.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
</script>

<template>
    <Head title="Transactions" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader
            :icon="Receipt"
            title="Transactions"
            description="Every payment an employer made, one invoice each, and whether the invoice reached them. It goes to the employer by itself when the payment lands."
            :count="invoices.total"
        />

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="rounded-2xl border bg-card p-5 shadow-sm">
                <div class="text-xs font-medium tracking-wide text-muted-foreground uppercase">Payments</div>
                <div class="mt-1 text-2xl font-semibold tabular-nums">{{ totals.count }}</div>
            </div>
            <div class="rounded-2xl border bg-card p-5 shadow-sm">
                <div class="text-xs font-medium tracking-wide text-muted-foreground uppercase">Total paid</div>
                <div class="mt-1 text-2xl font-semibold tabular-nums">{{ inr(totals.paid) }}</div>
            </div>
            <div class="rounded-2xl border bg-card p-5 shadow-sm">
                <div class="text-xs font-medium tracking-wide text-muted-foreground uppercase">GST inside those payments</div>
                <div class="mt-1 text-2xl font-semibold tabular-nums">{{ inr(totals.gst) }}</div>
            </div>
        </div>

        <AdminFilterBar :active="countOf(all)" @clear="clear">
            <FilterSearch v-model="form.q" placeholder="Invoice no., payment id, employer or phone…" />
            <select v-model="form.plan" aria-label="Plan" :class="rowControl">
                <option value="">All plans</option>
                <option v-for="p in plans" :key="p" :value="p">{{ p }}</option>
            </select>
            <select v-model="form.sent" aria-label="Sent to employer" :class="rowControl">
                <option value="">Sent or not</option>
                <option value="email">Emailed to the employer</option>
                <option value="app">App notification only</option>
                <option value="unknown">No record</option>
            </select>
            <DateRangeFilter v-model:from="form.from" v-model:to="form.to" label="Paid" />
        </AdminFilterBar>

        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/40 text-xs tracking-wide text-muted-foreground uppercase">
                        <tr>
                            <th class="px-3 py-3 font-medium">Invoice</th>
                            <th class="px-3 py-3 font-medium">Issued</th>
                            <th class="px-3 py-3 font-medium">Employer</th>
                            <th class="px-3 py-3 font-medium">Plan</th>
                            <th class="px-3 py-3 text-right font-medium">Paid</th>
                            <th class="px-3 py-3 font-medium">Sent to employer</th>
                            <th class="px-3 py-3 text-right font-medium">Invoice</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="row in invoices.data" :key="row.id" class="transition hover:bg-muted/30">
                            <td class="px-3 py-3 font-mono text-xs">
                                <div class="whitespace-nowrap">{{ row.number }}</div>
                                <div v-if="row.payment_id" class="mt-0.5 text-[11px] break-all text-muted-foreground" title="Razorpay payment id">{{ row.payment_id }}</div>
                            </td>
                            <td class="px-3 py-3 text-muted-foreground"><DateCell :value="row.issued" /></td>
                            <td class="px-3 py-3">
                                <div class="font-medium">{{ row.employer.name }}</div>
                                <div class="text-xs text-muted-foreground">{{ row.employer.contact ?? '—' }}</div>
                            </td>
                            <td class="px-3 py-3">{{ row.plan }}</td>
                            <td class="px-3 py-3 text-right whitespace-nowrap tabular-nums">
                                <div class="font-medium">{{ inr(row.total) }}</div>
                                <div class="text-xs text-muted-foreground">{{ inr(row.taxable) }} + {{ inr(row.gst) }} GST</div>
                            </td>
                            <td class="px-3 py-3 text-xs">
                                <template v-if="row.sent_at">
                                    <div class="inline-flex items-center gap-1 font-medium text-emerald-700 dark:text-emerald-300">
                                        <Mail v-if="row.emailed_to" class="size-3.5 shrink-0" />
                                        <Bell v-else class="size-3.5 shrink-0" />
                                        {{ row.emailed_to ? 'Emailed' : 'App notification only' }}
                                    </div>
                                    <div class="break-all">{{ row.emailed_to ?? 'No email went out' }}</div>
                                    <div class="text-muted-foreground">{{ row.sent_at }}</div>
                                </template>
                                <template v-else>
                                    <div class="font-medium text-amber-700 dark:text-amber-300">No record</div>
                                    <div class="text-muted-foreground">Made before sending was tracked</div>
                                </template>
                            </td>
                            <td class="px-3 py-3">
                                <div class="flex flex-col items-end gap-1.5">
                                    <a
                                        :href="row.pdf"
                                        target="_blank"
                                        class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs font-medium whitespace-nowrap transition hover:bg-muted"
                                    >
                                        <FileText class="size-3.5" /> Open PDF
                                    </a>
                                    <button
                                        v-if="canManage && row.can_send"
                                        type="button"
                                        :disabled="sending === row.id"
                                        class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs font-medium whitespace-nowrap transition hover:bg-muted disabled:opacity-50"
                                        @click="sendAgain(row)"
                                    >
                                        <Send class="size-3.5" /> {{ row.sent_at ? 'Send again' : 'Send' }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="invoices.data.length === 0">
                            <td colspan="7" class="px-5 py-14 text-center text-muted-foreground">No payments match these filters.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <AdminPager :paginator="invoices" noun="payments" />
    </div>
</template>
