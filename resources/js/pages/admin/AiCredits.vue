<script setup lang="ts">
import AdminFilterBar from '@/components/AdminFilterBar.vue';
import AdminPager from '@/components/AdminPager.vue';
import DateRangeFilter from '@/components/DateRangeFilter.vue';
import FilterSearch from '@/components/FilterSearch.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useListFilters } from '@/composables/useListFilters';
import { adminDateTime } from '@/lib/adminDate';
import { rowControl } from '@/lib/filterStyles';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useAdminAccess } from '@/composables/useAdminAccess';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Check, Coins, FileText, Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';

interface Settings {
    enabled: boolean;
    per_minute: number;
    min_balance: number;
    low_alert: number;
    welcome: number;
    max_call_minutes: number;
}

interface Pack {
    id: number;
    name: string;
    price: number;
    price_with_gst: number;
    credits: number;
    bonus_credits: number;
    total_credits: number;
    minutes: number;
    popular: boolean;
    is_active: boolean;
    sort_order: number;
    sold: number;
}

interface Row {
    id: number;
    type: string;
    type_label: string;
    credits: number;
    balance_after: number;
    description: string;
    amount_paid: number | null;
    invoice: { number: string; web_url: string } | null;
    created_at: string | null;
    employer: { id: number | null; name: string | null; phone: string | null };
    by: string | null;
}

const props = defineProps<{
    settings: Settings;
    packs: Pack[];
    stats: { revenue: number; recharges: number; credits_spent: number; outstanding: number };
    ledger: { data: Row[]; links: { url: string | null; label: string; active: boolean }[]; total?: number };
    filters: Record<string, string | null>;
    types: { value: string; label: string }[];
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'AI Credits', href: '/admin/ai-credits' }] } });

const { canManage } = useAdminAccess();

const inr = (v: number) => '₹' + v.toLocaleString('en-IN', { maximumFractionDigits: 2 });
const num = (v: number) => v.toLocaleString('en-IN');

// The rate and limits read as facts; Edit opens them in a popup, starting from what is saved.
const settingsOpen = ref(false);
const settingsForm = useForm({
    enabled: props.settings.enabled,
    per_minute: props.settings.per_minute,
    min_balance: props.settings.min_balance,
    low_alert: props.settings.low_alert,
    welcome: props.settings.welcome,
});
const openSettings = () => {
    settingsForm.clearErrors();
    Object.assign(settingsForm, {
        enabled: props.settings.enabled,
        per_minute: props.settings.per_minute,
        min_balance: props.settings.min_balance,
        low_alert: props.settings.low_alert,
        welcome: props.settings.welcome,
    });
    settingsOpen.value = true;
};
const saveSettings = () =>
    settingsForm.patch('/admin/ai-credits/settings', { preserveScroll: true, onSuccess: () => (settingsOpen.value = false) });

const drafts = reactive<Record<number, { name: string; price: number; credits: number; bonus_credits: number; is_active: boolean; is_popular: boolean; sort_order: number }>>(
    Object.fromEntries(
        props.packs.map((p) => [
            p.id,
            { name: p.name, price: p.price, credits: p.credits, bonus_credits: p.bonus_credits, is_active: p.is_active, is_popular: p.popular, sort_order: p.sort_order },
        ]),
    ),
);

// Packs: a card each. Edit opens one pack in a dialog, starting from its saved values.
const editingPackId = ref<number | null>(null);
const editingPacks = computed(() => props.packs.filter((p) => p.id === editingPackId.value));
const packErrors = reactive<Record<number, Record<string, string>>>({});
const openPack = (p: Pack) => {
    drafts[p.id] = { name: p.name, price: p.price, credits: p.credits, bonus_credits: p.bonus_credits, is_active: p.is_active, is_popular: p.popular, sort_order: p.sort_order };
    packErrors[p.id] = {};
    editingPackId.value = p.id;
};
// A refused save keeps the dialog open and lists what the server did not accept.
const savePack = (p: Pack) =>
    router.patch(`/admin/ai-credits/packs/${p.id}`, drafts[p.id], {
        preserveScroll: true,
        onError: (errors) => (packErrors[p.id] = errors as Record<string, string>),
        onSuccess: () => (editingPackId.value = null),
    });
const deletePack = (p: Pack) => router.delete(`/admin/ai-credits/packs/${p.id}`, { preserveScroll: true, onSuccess: () => (editingPackId.value = null) });

const packOpen = ref(false);
const newPack = useForm({ name: '', price: 499, credits: 40, bonus_credits: 0, is_active: true, is_popular: false, sort_order: props.packs.length + 1 });
const addPack = () =>
    newPack.post('/admin/ai-credits/packs', {
        preserveScroll: true,
        onSuccess: () => {
            newPack.reset();
            packOpen.value = false;
        },
    });

// Manual credit adjustments: a dialog from the Ledger header, so the ledger comes first.
const adjustOpen = ref(false);
const adjust = useForm({ employer: '', credits: 10, reason: '' });
const submitAdjust = () =>
    adjust.post('/admin/ai-credits/adjust', {
        preserveScroll: true,
        onSuccess: () => {
            adjust.reset();
            adjustOpen.value = false;
        },
    });

const all = ['q', 'type', 'from', 'to'] as const;
const { form: filter, countOf, clear } = useListFilters('/admin/ai-credits', all, props.filters);

const input = 'w-full rounded-xl border bg-background px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40';
const label = 'mb-1 block text-xs font-medium text-muted-foreground';
</script>

<template>
    <Head title="AI Credits" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader :icon="Coins" title="AI Call Credits" description="What a minute of AI calling costs, the packs employers recharge with, and every credit added or spent." />

        <!-- Stats -->
        <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-2xl border bg-card p-4 shadow-sm">
                <p class="text-xs font-medium text-muted-foreground">Recharge revenue (incl. GST)</p>
                <p class="mt-1 text-xl font-semibold tabular-nums">{{ inr(stats.revenue) }}</p>
            </div>
            <div class="rounded-2xl border bg-card p-4 shadow-sm">
                <p class="text-xs font-medium text-muted-foreground">Recharges</p>
                <p class="mt-1 text-xl font-semibold tabular-nums">{{ num(stats.recharges) }}</p>
            </div>
            <div class="rounded-2xl border bg-card p-4 shadow-sm">
                <p class="text-xs font-medium text-muted-foreground">Credits spent on calls</p>
                <p class="mt-1 text-xl font-semibold tabular-nums">{{ num(stats.credits_spent) }}</p>
            </div>
            <div class="rounded-2xl border bg-card p-4 shadow-sm">
                <p class="text-xs font-medium text-muted-foreground">Unspent credits (all employers)</p>
                <p class="mt-1 text-xl font-semibold tabular-nums">{{ num(stats.outstanding) }}</p>
            </div>
        </section>

        <!-- Rate and limits -->
        <section class="rounded-2xl border bg-card p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-semibold">Rate & limits</h2>
                    <span
                        class="rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset"
                        :class="settings.enabled ? 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-300' : 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-300'"
                    >
                        {{ settings.enabled ? 'AI calls use credits' : 'AI calls are free now' }}
                    </span>
                </div>
                <button
                    v-if="canManage"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted"
                    @click="openSettings"
                >
                    <Pencil class="size-4" /> Edit
                </button>
            </div>
            <dl class="mt-4 grid grid-cols-2 gap-4 text-sm lg:grid-cols-4">
                <div><dt class="text-xs text-muted-foreground">One minute of calling</dt><dd class="font-semibold">{{ num(settings.per_minute) }} {{ settings.per_minute === 1 ? 'credit' : 'credits' }}</dd></div>
                <div><dt class="text-xs text-muted-foreground">Needed to switch AI calls on for a job</dt><dd class="font-semibold">{{ num(settings.min_balance) }} credits</dd></div>
                <div><dt class="text-xs text-muted-foreground">Low-balance alert</dt><dd class="font-semibold">Below {{ num(settings.low_alert) }} credits</dd></div>
                <div><dt class="text-xs text-muted-foreground">Welcome credits, once per employer</dt><dd class="font-semibold">{{ settings.welcome ? `${num(settings.welcome)} credits` : 'Off' }}</dd></div>
            </dl>
        </section>

        <!-- Packs: the list first; Edit and Add pack open a dialog. -->
        <section class="flex flex-col gap-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">Packs</h2>
                <button
                    v-if="canManage"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90"
                    @click="packOpen = true"
                >
                    <Plus class="size-4" /> Add pack
                </button>
            </div>
            <div v-if="packs.length" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <article v-for="p in packs" :key="p.id" class="flex flex-col rounded-2xl border bg-card p-5 shadow-sm" :class="p.is_active ? '' : 'opacity-70'">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <span v-if="p.popular" class="rounded-full bg-orange-500/10 px-2 py-0.5 text-[11px] font-semibold text-orange-600 dark:text-orange-300">Popular</span>
                            <h3 class="mt-1 truncate text-lg font-semibold">{{ p.name }}</h3>
                        </div>
                        <span
                            class="inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset"
                            :class="p.is_active ? 'bg-emerald-500/10 text-emerald-600 ring-emerald-500/20 dark:text-emerald-300' : 'bg-muted text-muted-foreground ring-border'"
                        >
                            {{ p.is_active ? 'On sale' : 'Hidden' }}
                        </span>
                    </div>
                    <div class="mt-4 rounded-xl bg-muted/40 p-4">
                        <div class="text-3xl font-bold tracking-tight">{{ inr(p.price) }}</div>
                        <p class="mt-1 text-xs text-muted-foreground">{{ inr(p.price_with_gst) }} with GST</p>
                        <p class="mt-2 text-sm">
                            <span class="font-semibold">{{ num(p.total_credits) }}</span> credits
                            <span v-if="p.bonus_credits" class="text-muted-foreground">({{ num(p.credits) }} + {{ num(p.bonus_credits) }} bonus)</span>
                        </p>
                    </div>
                    <div class="mt-5 flex items-center justify-between gap-3 border-t pt-4">
                        <span class="text-xs text-muted-foreground">Sold {{ p.sold }}</span>
                        <button
                            v-if="canManage"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted"
                            @click="openPack(p)"
                        >
                            <Pencil class="size-4" /> Edit
                        </button>
                    </div>
                </article>
            </div>
            <div v-else class="rounded-2xl border border-dashed bg-card px-5 py-12 text-center">
                <p class="font-medium">No packs yet</p>
                <p class="mt-1 text-sm text-muted-foreground">Add the first pack employers can recharge with.</p>
            </div>
        </section>

        <!-- Ledger -->
        <section class="flex flex-col gap-3">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 class="font-semibold">Ledger</h2>
                    <span class="rounded-full bg-orange-500/10 px-2.5 py-0.5 text-xs font-semibold text-orange-700 tabular-nums dark:text-orange-300">Total {{ num(ledger.total ?? 0) }}</span>
                    <button
                        v-if="canManage"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border bg-card px-3 py-1.5 text-sm font-medium transition hover:bg-muted"
                        @click="adjustOpen = true"
                    >
                        <Plus class="size-4" /> Add or take credits
                    </button>
                </div>
            </div>

            <AdminFilterBar :active="countOf(all)" @clear="clear">
                <FilterSearch v-model="filter.q" placeholder="Employer, company, phone or email…" />
                <select v-model="filter.type" aria-label="Type" :class="rowControl">
                    <option value="">All types</option>
                    <option v-for="t in types" :key="t.value" :value="t.value">{{ t.label }}</option>
                </select>
                <DateRangeFilter v-model:from="filter.from" v-model:to="filter.to" label="Made" />
            </AdminFilterBar>

            <div class="overflow-x-auto rounded-2xl border bg-card shadow-sm">
                <table class="w-full min-w-[760px] text-sm">
                    <thead class="border-b bg-muted/40 text-left text-xs text-muted-foreground">
                        <tr>
                            <th class="px-4 py-2.5 font-medium">When</th>
                            <th class="px-4 py-2.5 font-medium">Employer</th>
                            <th class="px-4 py-2.5 font-medium">What</th>
                            <th class="px-4 py-2.5 text-right font-medium">Credits</th>
                            <th class="px-4 py-2.5 text-right font-medium">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in ledger.data" :key="row.id" class="border-b last:border-b-0">
                            <td class="px-4 py-3 text-xs whitespace-nowrap text-muted-foreground">{{ adminDateTime(row.created_at, '') }}</td>
                            <td class="px-4 py-3">
                                <div class="font-medium">{{ row.employer.name }}</div>
                                <div class="text-xs text-muted-foreground">{{ row.employer.phone }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="text-xs font-semibold text-muted-foreground">{{ row.type_label }}<template v-if="row.by"> · by {{ row.by }}</template></div>
                                <div>{{ row.description }}</div>
                                <div v-if="row.invoice || row.amount_paid" class="mt-0.5 flex items-center gap-3 text-xs text-muted-foreground">
                                    <span v-if="row.amount_paid">Paid {{ inr(row.amount_paid) }}</span>
                                    <a v-if="row.invoice" :href="row.invoice.web_url" class="inline-flex items-center gap-1 text-orange-700 hover:underline dark:text-orange-300"><FileText class="size-3" /> {{ row.invoice.number }}</a>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold tabular-nums" :class="row.credits > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'">
                                {{ row.credits > 0 ? '+' : '−' }}{{ num(Math.abs(row.credits)) }}
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums text-muted-foreground">{{ num(row.balance_after) }}</td>
                        </tr>
                        <tr v-if="!ledger.data.length">
                            <td colspan="5" class="px-4 py-10 text-center text-muted-foreground">No credit movements yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <AdminPager :paginator="ledger" noun="ledger entries" />
        </section>

        <!-- Edit the rate and limits -->
        <Dialog :open="settingsOpen" @update:open="(open: boolean) => { if (!open) settingsOpen = false; }">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Rate & limits</DialogTitle>
                    <DialogDescription>A change applies to the next call.</DialogDescription>
                </DialogHeader>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label :class="label">Credits per minute of calling</label>
                        <input v-model.number="settingsForm.per_minute" type="number" min="1" :class="input" />
                        <InputError :message="settingsForm.errors.per_minute" />
                    </div>
                    <div>
                        <label :class="label">Minimum to switch AI calls on for a job</label>
                        <input v-model.number="settingsForm.min_balance" type="number" min="0" :class="input" />
                        <InputError :message="settingsForm.errors.min_balance" />
                    </div>
                    <div>
                        <label :class="label">Low-balance alert below</label>
                        <input v-model.number="settingsForm.low_alert" type="number" min="0" :class="input" />
                        <InputError :message="settingsForm.errors.low_alert" />
                    </div>
                    <div>
                        <label :class="label">Welcome credits for each employer (0 = off)</label>
                        <input v-model.number="settingsForm.welcome" type="number" min="0" :class="input" />
                        <InputError :message="settingsForm.errors.welcome" />
                    </div>
                </div>
                <p class="mt-3 text-xs text-muted-foreground">
                    Calls are charged per started minute, and only when the karigar picks up. While a call is on the line it holds
                    {{ settings.max_call_minutes }} minutes' worth ({{ settings.max_call_minutes * settingsForm.per_minute }} credits), its longest possible run, so an employer can never go below zero.
                    Welcome credits reach each employer once, the first time they open their credits or the job form.
                </p>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="settingsForm.enabled" type="checkbox" class="size-4 rounded border-input text-orange-600 focus:ring-orange-500/40" />
                        Charge credits for AI calls <span class="text-xs text-muted-foreground">(off = every AI call is free)</span>
                    </label>
                    <button
                        :disabled="settingsForm.processing"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95 disabled:opacity-50"
                        @click="saveSettings"
                    >
                        <Check class="size-4" /> Save
                    </button>
                </div>
            </DialogContent>
        </Dialog>

        <!-- Edit one pack -->
        <Dialog :open="editingPackId !== null" @update:open="(open: boolean) => { if (!open) editingPackId = null; }">
            <template v-for="p in editingPacks" :key="p.id">
                <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Edit {{ p.name }}</DialogTitle>
                        <DialogDescription>{{ p.sold }} sold. A change applies to the next purchase.</DialogDescription>
                    </DialogHeader>
                    <ul v-if="Object.keys(packErrors[p.id] ?? {}).length" class="rounded-xl bg-rose-500/10 px-4 py-3 text-xs text-rose-600 dark:text-rose-300">
                        <li v-for="(message, field) in packErrors[p.id]" :key="field">{{ message }}</li>
                    </ul>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        <div><label :class="label">Name</label><input v-model="drafts[p.id].name" :class="input" /></div>
                        <div><label :class="label">Price ₹ (before GST)</label><input v-model.number="drafts[p.id].price" type="number" min="1" :class="input" /></div>
                        <div><label :class="label">Credits</label><input v-model.number="drafts[p.id].credits" type="number" min="1" :class="input" /></div>
                        <div><label :class="label">Bonus credits</label><input v-model.number="drafts[p.id].bonus_credits" type="number" min="0" :class="input" /></div>
                        <div><label :class="label">Order</label><input v-model.number="drafts[p.id].sort_order" type="number" min="0" :class="input" /></div>
                    </div>
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                        <div class="flex items-center gap-4 text-sm">
                            <label class="flex items-center gap-2"><input v-model="drafts[p.id].is_popular" type="checkbox" class="size-4 rounded border-input text-orange-600" /> Popular badge</label>
                            <label class="flex items-center gap-2"><input v-model="drafts[p.id].is_active" type="checkbox" class="size-4 rounded border-input text-orange-600" /> On sale</label>
                        </div>
                        <div class="flex items-center gap-2">
                            <button
                                class="inline-flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-sm font-semibold text-rose-600 transition hover:bg-rose-500/10"
                                @click="deletePack(p)"
                            >
                                <Trash2 class="size-4" /> Delete
                            </button>
                            <button
                                class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95"
                                @click="savePack(p)"
                            >
                                <Check class="size-4" /> Save
                            </button>
                        </div>
                    </div>
                </DialogContent>
            </template>
        </Dialog>

        <!-- Add a pack -->
        <Dialog :open="packOpen" @update:open="(open: boolean) => { if (!open) packOpen = false; }">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Add a pack</DialogTitle>
                    <DialogDescription>Employers see it on the recharge page once it is on sale.</DialogDescription>
                </DialogHeader>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <div><label :class="label">Name</label><input v-model="newPack.name" :class="input" placeholder="Business" /><InputError :message="newPack.errors.name" /></div>
                    <div><label :class="label">Price ₹ (before GST)</label><input v-model.number="newPack.price" type="number" min="1" :class="input" /><InputError :message="newPack.errors.price" /></div>
                    <div><label :class="label">Credits</label><input v-model.number="newPack.credits" type="number" min="1" :class="input" /><InputError :message="newPack.errors.credits" /></div>
                    <div><label :class="label">Bonus credits</label><input v-model.number="newPack.bonus_credits" type="number" min="0" :class="input" /></div>
                    <div><label :class="label">Order</label><input v-model.number="newPack.sort_order" type="number" min="0" :class="input" /></div>
                </div>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                    <label class="flex items-center gap-2 text-sm"><input v-model="newPack.is_popular" type="checkbox" class="size-4 rounded border-input text-orange-600" /> Popular badge</label>
                    <button
                        :disabled="newPack.processing"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95 disabled:opacity-50"
                        @click="addPack"
                    >
                        <Plus class="size-4" /> Add pack
                    </button>
                </div>
            </DialogContent>
        </Dialog>

        <!-- Add or take credits -->
        <Dialog :open="adjustOpen" @update:open="(open: boolean) => { if (!open) adjustOpen = false; }">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Add or take credits</DialogTitle>
                    <DialogDescription>The employer sees the reason on their credits page.</DialogDescription>
                </DialogHeader>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label :class="label">Employer phone, email or ID</label>
                        <input v-model="adjust.employer" :class="input" placeholder="9000000001" />
                        <InputError :message="adjust.errors.employer" />
                    </div>
                    <div>
                        <label :class="label">Credits (− to take)</label>
                        <input v-model.number="adjust.credits" type="number" :class="input" />
                        <InputError :message="adjust.errors.credits" />
                    </div>
                    <div class="sm:col-span-2">
                        <label :class="label">Reason (the employer sees this)</label>
                        <input v-model="adjust.reason" :class="input" placeholder="Refund for a dropped call" />
                        <InputError :message="adjust.errors.reason" />
                    </div>
                </div>
                <div class="mt-4 flex justify-end border-t pt-4">
                    <button
                        :disabled="adjust.processing"
                        class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95 disabled:opacity-50"
                        @click="submitAdjust"
                    >
                        <Check class="size-4" /> Apply
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
