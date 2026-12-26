<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Calculator, Download } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';

interface MonthRow {
    month: string;
    invoices: number;
    taxable: number;
    cgst: number;
    sgst: number;
    igst: number;
    gst: number;
    total: number;
}

const props = defineProps<{
    year: string;
    years: string[];
    months: MonthRow[];
    totals: Omit<MonthRow, 'month'>;
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'GST & tax', href: '/admin/tax' }] } });

const pick = (year: string) => router.get('/admin/tax', { fy: year }, { preserveState: true, preserveScroll: true, replace: true });

const inr = (value: number) => '₹' + value.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
</script>

<template>
    <Head title="GST & tax" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <PageHeader
                :icon="Calculator"
                title="GST & tax"
                description="The GST collected on every invoice, month by month, for one financial year (1 April to 31 March, Indian time)."
            />
            <a
                :href="`/admin/tax/export?fy=${year}`"
                class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white transition hover:opacity-90"
            >
                <Download class="size-4" /> Download GST register (CSV)
            </a>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <span class="mr-1 text-sm text-muted-foreground">Financial year</span>
            <button
                v-for="y in years"
                :key="y"
                class="rounded-full px-4 py-1.5 text-sm font-medium transition"
                :class="y === year ? 'bg-primary text-white shadow-md shadow-orange-600/25' : 'border bg-card text-muted-foreground hover:bg-muted'"
                @click="pick(y)"
            >
                {{ y }}
            </button>
        </div>

        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/40 text-xs tracking-wide text-muted-foreground uppercase">
                        <tr>
                            <th class="px-4 py-3 font-medium">Month</th>
                            <th class="px-4 py-3 text-right font-medium">Invoices</th>
                            <th class="px-4 py-3 text-right font-medium">Before GST</th>
                            <th class="px-4 py-3 text-right font-medium">CGST</th>
                            <th class="px-4 py-3 text-right font-medium">SGST</th>
                            <th class="px-4 py-3 text-right font-medium">IGST</th>
                            <th class="px-4 py-3 text-right font-medium">GST</th>
                            <th class="px-4 py-3 text-right font-medium">Paid</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="row in months" :key="row.month" class="transition hover:bg-muted/30" :class="row.invoices === 0 ? 'text-muted-foreground' : ''">
                            <td class="px-4 py-3 font-medium">{{ row.month }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ row.invoices }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ inr(row.taxable) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ inr(row.cgst) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ inr(row.sgst) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ inr(row.igst) }}</td>
                            <td class="px-4 py-3 text-right font-medium tabular-nums">{{ inr(row.gst) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ inr(row.total) }}</td>
                        </tr>
                    </tbody>
                    <tfoot class="border-t-2 bg-muted/30 font-semibold">
                        <tr>
                            <td class="px-4 py-3">Year total</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ totals.invoices }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ inr(totals.taxable) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ inr(totals.cgst) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ inr(totals.sgst) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ inr(totals.igst) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ inr(totals.gst) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ inr(totals.total) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <p class="text-xs text-muted-foreground">
            Invoices issued before the CGST and SGST split was printed carry their GST in the GST column only, so the three split columns can add up to less than GST for those months. The CSV register lists every invoice with its own figures.
        </p>
    </div>
</template>
