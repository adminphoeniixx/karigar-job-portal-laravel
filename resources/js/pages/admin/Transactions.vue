<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { FileText, Receipt, Search } from '@lucide/vue';
import { ref } from 'vue';
import AdminPager from '@/components/AdminPager.vue';
import PageHeader from '@/components/PageHeader.vue';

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
    filters: { q: string | null; from: string | null; to: string | null };
    totals: { count: number; paid: number; gst: number };
    invoices: Paginated<PaymentRow>;
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Transactions', href: '/admin/transactions' }] } });

const search = ref(props.filters.q ?? '');
const from = ref(props.filters.from ?? '');
const to = ref(props.filters.to ?? '');

const apply = () => {
    const params = Object.fromEntries(
        Object.entries({ q: search.value.trim(), from: from.value, to: to.value }).filter(([, value]) => value),
    );

    router.get('/admin/transactions', params, { preserveState: true, preserveScroll: true, replace: true });
};

const clear = () => {
    search.value = '';
    from.value = '';
    to.value = '';
    router.get('/admin/transactions', {}, { preserveState: true, replace: true });
};

const inr = (value: number) => '₹' + value.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
</script>

<template>
    <Head title="Transactions" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader
            :icon="Receipt"
            title="Transactions"
            description="Every payment an employer made, one invoice each. The invoice opens as the PDF the employer was emailed."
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

        <form class="flex flex-wrap items-end gap-3 rounded-2xl border bg-card p-4 shadow-sm" @submit.prevent="apply">
            <div class="relative">
                <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <input
                    v-model="search"
                    type="search"
                    placeholder="Invoice no., payment id, employer"
                    class="w-72 rounded-xl border bg-background py-2 pr-3 pl-9 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                />
            </div>
            <label class="flex flex-col gap-1 text-xs text-muted-foreground">
                From
                <input v-model="from" type="date" class="rounded-xl border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-orange-500/40" />
            </label>
            <label class="flex flex-col gap-1 text-xs text-muted-foreground">
                To
                <input v-model="to" type="date" class="rounded-xl border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-orange-500/40" />
            </label>
            <button type="submit" class="rounded-xl bg-primary px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90">Apply</button>
            <button type="button" class="rounded-xl px-3 py-2 text-sm font-medium text-muted-foreground transition hover:bg-muted" @click="clear">Clear</button>
        </form>

        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/40 text-xs tracking-wide text-muted-foreground uppercase">
                        <tr>
                            <th class="px-4 py-3 font-medium">Invoice</th>
                            <th class="px-4 py-3 font-medium">Issued</th>
                            <th class="px-4 py-3 font-medium">Employer</th>
                            <th class="px-4 py-3 font-medium">Plan</th>
                            <th class="px-4 py-3 text-right font-medium">Before GST</th>
                            <th class="px-4 py-3 text-right font-medium">GST</th>
                            <th class="px-4 py-3 text-right font-medium">Paid</th>
                            <th class="px-4 py-3 font-medium">Payment id</th>
                            <th class="px-4 py-3 text-right font-medium">PDF</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="row in invoices.data" :key="row.id" class="transition hover:bg-muted/30">
                            <td class="px-4 py-3 font-mono text-xs whitespace-nowrap">{{ row.number }}</td>
                            <td class="px-4 py-3 whitespace-nowrap text-muted-foreground">{{ row.issued ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <div class="font-medium">{{ row.employer.name }}</div>
                                <div class="text-xs text-muted-foreground">{{ row.employer.contact ?? '—' }}</div>
                            </td>
                            <td class="px-4 py-3">{{ row.plan }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ inr(row.taxable) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ inr(row.gst) }}</td>
                            <td class="px-4 py-3 text-right font-medium tabular-nums">{{ inr(row.total) }}</td>
                            <td class="px-4 py-3 font-mono text-[11px] text-muted-foreground">{{ row.payment_id ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                <a
                                    :href="row.pdf"
                                    target="_blank"
                                    class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs font-medium transition hover:bg-muted"
                                >
                                    <FileText class="size-3.5" /> Invoice
                                </a>
                            </td>
                        </tr>
                        <tr v-if="invoices.data.length === 0">
                            <td colspan="9" class="px-5 py-14 text-center text-muted-foreground">No payments match these filters.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <AdminPager :paginator="invoices" noun="payments" />
    </div>
</template>
