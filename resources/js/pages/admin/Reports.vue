<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Briefcase, Building2, ChartColumn, Download, FileText, HardHat, IndianRupee, PhoneCall, ReceiptText, UserCheck } from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import type { Component } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { indianStates } from '@/data/indianLocations';

interface Tiles {
    workers: number;
    employers: number;
    jobs: number;
    applications: number;
    hires: number;
    aiCalls: number;
    revenue: string | number | null;
    gst: string | number | null;
}

interface MonthRow {
    label: string;
    jobs: number;
    workers: number;
    employers: number;
    applications: number;
    hires: number;
    revenue: number;
}

interface LabelTotal {
    label: string;
    total: number;
}

const props = defineProps<{
    filters: { from: string; to: string; state?: string; category?: string };
    tiles: Tiles;
    monthly: MonthRow[];
    topCities: LabelTotal[];
    topCategories: LabelTotal[];
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Reports', href: '/admin/reports' }] } });

const page = usePage();
const categories = computed(() => (page.props.categories as string[] | undefined) ?? []);

const form = reactive({
    from: props.filters.from,
    to: props.filters.to,
    state: props.filters.state ?? '',
    category: props.filters.category ?? '',
});

let timer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => ({ ...form }),
    () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            const params = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== ''));
            router.get('/admin/reports', params, { preserveState: true, preserveScroll: true, replace: true });
        }, 400);
    },
);

const inr = (v: string | number | null) => '₹' + Number(v ?? 0).toLocaleString('en-IN');

const exportUrl = (type: string) => {
    const params = new URLSearchParams(
        Object.fromEntries(Object.entries({ ...form, type }).filter(([, v]) => v !== '')) as Record<string, string>,
    );
    return `/admin/reports/export?${params}`;
};

// Invoices carry no job, so the state and category filters cannot narrow money.
const moneyNote = computed(() => (form.state || form.category ? 'All states and categories' : undefined));

const tileDefs = computed<{ label: string; value: string; icon: Component; tone: string; note?: string }[]>(() => [
    { label: 'New karigars', value: props.tiles.workers.toLocaleString('en-IN'), icon: HardHat, tone: 'bg-orange-500/10 text-orange-600 dark:text-orange-300' },
    { label: 'New employers', value: props.tiles.employers.toLocaleString('en-IN'), icon: Building2, tone: 'bg-blue-500/10 text-blue-600 dark:text-blue-300' },
    { label: 'Jobs posted', value: props.tiles.jobs.toLocaleString('en-IN'), icon: Briefcase, tone: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-300' },
    { label: 'Applications', value: props.tiles.applications.toLocaleString('en-IN'), icon: FileText, tone: 'bg-purple-500/10 text-purple-600 dark:text-purple-300' },
    { label: 'Hires', value: props.tiles.hires.toLocaleString('en-IN'), icon: UserCheck, tone: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-300' },
    { label: 'AI calls', value: props.tiles.aiCalls.toLocaleString('en-IN'), icon: PhoneCall, tone: 'bg-blue-500/10 text-blue-600 dark:text-blue-300' },
    { label: 'Revenue (incl. GST)', value: inr(props.tiles.revenue), icon: IndianRupee, tone: 'bg-orange-500/10 text-orange-600 dark:text-orange-300', note: moneyNote.value },
    { label: 'GST collected', value: inr(props.tiles.gst), icon: ReceiptText, tone: 'bg-amber-500/10 text-amber-600 dark:text-amber-300', note: moneyNote.value },
]);

const exports = [
    { type: 'jobs', label: 'jobs' },
    { type: 'workers', label: 'karigars' },
    { type: 'employers', label: 'employers' },
    { type: 'revenue', label: 'revenue' },
];

// Jobs and signups differ by orders of magnitude, so each series is drawn
// against its own largest month; the numbers above the bars carry the scale.
const maxJobs = computed(() => Math.max(1, ...props.monthly.map((m) => m.jobs)));
const maxSignups = computed(() => Math.max(1, ...props.monthly.map((m) => m.workers + m.employers)));
const barHeight = (value: number, max: number) => (value === 0 ? '2px' : Math.max(4, (value / max) * 100) + '%');
const maxCity = computed(() => Math.max(1, ...props.topCities.map((c) => c.total)));
const maxCategory = computed(() => Math.max(1, ...props.topCategories.map((c) => c.total)));
</script>

<template>
    <Head title="Reports" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader :icon="ChartColumn" title="Reports" description="Platform performance with data filters" />

        <!-- Filters -->
        <div class="flex flex-wrap items-end gap-3 rounded-2xl border bg-card p-4 shadow-sm">
            <div class="grid gap-1">
                <label class="text-xs font-medium text-muted-foreground">From</label>
                <input v-model="form.from" type="date" class="h-9 rounded-xl border bg-background px-3 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/30" />
            </div>
            <div class="grid gap-1">
                <label class="text-xs font-medium text-muted-foreground">To</label>
                <input v-model="form.to" type="date" class="h-9 rounded-xl border bg-background px-3 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/30" />
            </div>
            <div class="grid gap-1">
                <label class="text-xs font-medium text-muted-foreground">State</label>
                <select v-model="form.state" class="h-9 rounded-xl border bg-background px-3 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/30">
                    <option value="">All states</option>
                    <option v-for="st in indianStates" :key="st" :value="st">{{ st }}</option>
                </select>
            </div>
            <div class="grid gap-1">
                <label class="text-xs font-medium text-muted-foreground">Category</label>
                <select v-model="form.category" class="h-9 rounded-xl border bg-background px-3 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/30">
                    <option value="">All categories</option>
                    <option v-for="c in categories" :key="c" :value="c">{{ c }}</option>
                </select>
            </div>
            <div class="flex flex-wrap items-center gap-2 xl:ml-auto">
                <!-- `type` is the backend's export slug and must stay "workers";
                     only the label follows the karigar wording. -->
                <a v-for="t in exports" :key="t.type" :href="exportUrl(t.type)"
                    class="inline-flex h-9 items-center gap-1.5 rounded-xl border px-3 text-xs font-semibold capitalize text-muted-foreground transition hover:bg-muted hover:text-foreground">
                    <Download class="size-3.5" /> {{ t.label }} CSV
                </a>
            </div>
        </div>

        <!-- Tiles -->
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div v-for="t in tileDefs" :key="t.label" class="rounded-2xl border bg-card p-5 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-sm font-medium text-muted-foreground">{{ t.label }}</span>
                    <span class="flex size-8 items-center justify-center rounded-lg" :class="t.tone"><component :is="t.icon" class="size-4" /></span>
                </div>
                <div class="mt-3 text-2xl font-bold tabular-nums tracking-tight">{{ t.value }}</div>
                <div v-if="t.note" class="mt-1 text-xs text-muted-foreground">{{ t.note }}</div>
            </div>
        </div>

        <!-- Monthly trend -->
        <div class="rounded-2xl border bg-card p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-semibold">Monthly trend</h2>
                <div class="flex items-center gap-4 text-xs font-medium text-muted-foreground">
                    <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-[#bf3a16]"></span> Jobs</span>
                    <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-[#c88a2e]"></span> Signups</span>
                </div>
            </div>
            <div v-if="monthly.length" class="mt-6 flex items-end gap-3">
                <div v-for="m in monthly" :key="m.label" class="group flex min-w-0 flex-1 flex-col items-center gap-1">
                    <div class="flex w-full items-end justify-center gap-1" style="height: 128px">
                        <div class="flex h-full w-1/3 flex-col items-center justify-end gap-1">
                            <span class="text-[10px] font-semibold tabular-nums text-muted-foreground">{{ m.jobs }}</span>
                            <div class="w-full rounded-t bg-[#bf3a16]/80 transition group-hover:bg-[#bf3a16]" :style="{ height: barHeight(m.jobs, maxJobs) }" :title="`${m.jobs} jobs`"></div>
                        </div>
                        <div class="flex h-full w-1/3 flex-col items-center justify-end gap-1">
                            <span class="text-[10px] font-semibold tabular-nums text-muted-foreground">{{ (m.workers + m.employers).toLocaleString('en-IN') }}</span>
                            <div class="w-full rounded-t bg-[#c88a2e]/80 transition group-hover:bg-[#c88a2e]" :style="{ height: barHeight(m.workers + m.employers, maxSignups) }" :title="`${m.workers + m.employers} signups`"></div>
                        </div>
                    </div>
                    <span class="text-[10px] text-muted-foreground">{{ m.label }}</span>
                </div>
            </div>
            <p v-else class="py-10 text-center text-sm text-muted-foreground">No data in this range.</p>

            <!-- The same months in numbers, with what the bars leave out. -->
            <div v-if="monthly.length" class="mt-6 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs uppercase tracking-wide text-muted-foreground">
                        <tr class="border-b">
                            <th class="py-2 pr-4 font-medium">Month</th>
                            <th class="px-3 py-2 text-right font-medium">Karigars</th>
                            <th class="px-3 py-2 text-right font-medium">Employers</th>
                            <th class="px-3 py-2 text-right font-medium">Jobs</th>
                            <th class="px-3 py-2 text-right font-medium">Applications</th>
                            <th class="px-3 py-2 text-right font-medium">Hires</th>
                            <th class="py-2 pl-3 text-right font-medium">Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="m in monthly" :key="m.label" class="border-b last:border-0">
                            <td class="py-2.5 pr-4 font-medium">{{ m.label }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ m.workers.toLocaleString('en-IN') }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ m.employers.toLocaleString('en-IN') }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ m.jobs.toLocaleString('en-IN') }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ m.applications.toLocaleString('en-IN') }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ m.hires.toLocaleString('en-IN') }}</td>
                            <td class="py-2.5 pl-3 text-right tabular-nums">{{ inr(m.revenue) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Breakdown -->
        <div class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-2xl border bg-card p-6 shadow-sm">
                <h2 class="text-sm font-semibold">Top cities <span class="font-normal text-muted-foreground">· by jobs posted</span></h2>
                <div class="mt-5 space-y-3">
                    <div v-for="c in topCities" :key="c.label">
                        <div class="flex items-center justify-between text-sm">
                            <span class="font-medium">{{ c.label }}</span>
                            <span class="tabular-nums text-muted-foreground">{{ c.total }}</span>
                        </div>
                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-secondary">
                            <div class="h-full rounded-full bg-[#bf3a16]" :style="{ width: (c.total / maxCity) * 100 + '%' }"></div>
                        </div>
                    </div>
                    <p v-if="!topCities.length" class="py-6 text-center text-sm text-muted-foreground">No data in this range.</p>
                </div>
            </div>
            <div class="rounded-2xl border bg-card p-6 shadow-sm">
                <h2 class="text-sm font-semibold">Top categories <span class="font-normal text-muted-foreground">· by jobs posted</span></h2>
                <div class="mt-5 space-y-3">
                    <div v-for="c in topCategories" :key="c.label">
                        <div class="flex items-center justify-between text-sm">
                            <span class="font-medium">{{ c.label }}</span>
                            <span class="tabular-nums text-muted-foreground">{{ c.total }}</span>
                        </div>
                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-secondary">
                            <div class="h-full rounded-full bg-[#c88a2e]" :style="{ width: (c.total / maxCategory) * 100 + '%' }"></div>
                        </div>
                    </div>
                    <p v-if="!topCategories.length" class="py-6 text-center text-sm text-muted-foreground">No data in this range.</p>
                </div>
            </div>
        </div>
    </div>
</template>
