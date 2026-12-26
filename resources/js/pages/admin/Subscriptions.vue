<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CreditCard, Search } from '@lucide/vue';
import { ref } from 'vue';
import AdminPager from '@/components/AdminPager.vue';
import PageHeader from '@/components/PageHeader.vue';

interface SubscriptionRow {
    id: number;
    employer: { name: string; contact: string | null };
    plan: string;
    status: string;
    started: string | null;
    ends: string | null;
    paid: number;
    invoices: number;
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
    filters: { status: string | null; q: string | null };
    statuses: { value: string; label: string; count: number }[];
    total: number;
    subscriptions: Paginated<SubscriptionRow>;
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Subscriptions', href: '/admin/subscriptions' }] } });

const search = ref(props.filters.q ?? '');

// Keeps the other filter when one changes, and drops the ones left empty.
const go = (changes: { status?: string | null; q?: string | null }) => {
    const merged = {
        status: props.filters.status,
        q: search.value.trim() || null,
        ...changes,
    };
    const params = Object.fromEntries(Object.entries(merged).filter(([, value]) => value));

    router.get('/admin/subscriptions', params, { preserveState: true, preserveScroll: true, replace: true });
};

const inr = (value: number) => '₹' + value.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const statusPill: Record<string, string> = {
    active: 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-300',
    completed: 'bg-sky-500/10 text-sky-700 ring-sky-500/20 dark:text-sky-300',
    created: 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-300',
    authenticated: 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-300',
    pending: 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-300',
    halted: 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300',
    cancelled: 'bg-muted text-muted-foreground ring-border',
    expired: 'bg-muted text-muted-foreground ring-border',
};
</script>

<template>
    <Head title="Subscriptions" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader
            :icon="CreditCard"
            title="Subscriptions"
            description="Every employer plan: when it started, when it ends, what it was paid and how many invoices it made."
        />

        <div class="flex flex-wrap items-center gap-2">
            <button
                class="rounded-full px-4 py-1.5 text-sm font-medium transition"
                :class="!filters.status ? 'bg-primary text-white shadow-md shadow-orange-600/25' : 'border bg-card text-muted-foreground hover:bg-muted'"
                @click="go({ status: null })"
            >
                All <span class="opacity-80">{{ total }}</span>
            </button>
            <button
                v-for="s in statuses"
                :key="s.value"
                class="rounded-full px-4 py-1.5 text-sm font-medium transition"
                :class="filters.status === s.value ? 'bg-primary text-white shadow-md shadow-orange-600/25' : 'border bg-card text-muted-foreground hover:bg-muted'"
                @click="go({ status: s.value })"
            >
                {{ s.label }} <span class="opacity-80">{{ s.count }}</span>
            </button>

            <form class="ml-auto flex items-center gap-2" @submit.prevent="go({})">
                <div class="relative">
                    <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Employer name, phone or email"
                        class="w-64 rounded-xl border bg-background py-2 pr-3 pl-9 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                    />
                </div>
                <button type="submit" class="rounded-xl border bg-card px-3 py-2 text-sm font-medium hover:bg-muted">Search</button>
            </form>
        </div>

        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/40 text-xs tracking-wide text-muted-foreground uppercase">
                        <tr>
                            <th class="px-4 py-3 font-medium">Employer</th>
                            <th class="px-4 py-3 font-medium">Plan</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium">Started</th>
                            <th class="px-4 py-3 font-medium">Ends</th>
                            <th class="px-4 py-3 text-right font-medium">Paid</th>
                            <th class="px-4 py-3 text-right font-medium">Invoices</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="row in subscriptions.data" :key="row.id" class="transition hover:bg-muted/30">
                            <td class="px-4 py-3">
                                <div class="font-medium">{{ row.employer.name }}</div>
                                <div class="text-xs text-muted-foreground">{{ row.employer.contact ?? '—' }}</div>
                            </td>
                            <td class="px-4 py-3">{{ row.plan }}</td>
                            <td class="px-4 py-3">
                                <span
                                    class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold capitalize ring-1 ring-inset"
                                    :class="statusPill[row.status] ?? statusPill.cancelled"
                                >
                                    {{ row.status }}
                                </span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-muted-foreground">{{ row.started ?? '—' }}</td>
                            <td class="px-4 py-3 whitespace-nowrap text-muted-foreground">{{ row.ends ?? '—' }}</td>
                            <td class="px-4 py-3 text-right font-medium tabular-nums">{{ inr(row.paid) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ row.invoices }}</td>
                        </tr>
                        <tr v-if="subscriptions.data.length === 0">
                            <td colspan="7" class="px-5 py-14 text-center text-muted-foreground">No subscriptions match these filters.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <AdminPager :paginator="subscriptions" noun="subscriptions" />
    </div>
</template>
