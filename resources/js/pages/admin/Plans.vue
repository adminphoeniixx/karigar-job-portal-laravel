<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Check, ChevronDown, FileText, Layers, Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { useAdminAccess } from '@/composables/useAdminAccess';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';

interface Plan {
    id: number;
    name: string;
    tagline: string | null;
    slug: string;
    type: 'job' | 'database';
    price: string;
    mrp: string | null;
    interval: string;
    interval_label?: string;
    duration_days: number | null;
    job_live_days: number | null;
    features: {
        job_post_limit?: number;
        contact_unlock_limit?: number;
        contact_database_limit?: number;
        ai_call_credits?: number;
        featured?: boolean;
        badge?: string | null;
        highlights?: string[];
    } | null;
    is_active: boolean;
    subscriptions_count: number;
    // What the plan shows when no lines of its own are written.
    auto_feature_list: string[];
}

interface Draft {
    name: string;
    tagline: string;
    price: number;
    mrp: number | null;
    duration_days: number;
    job_live_days: number | null;
    job_post_limit: number;
    contact_unlock_limit: number;
    contact_database_limit: number;
    ai_call_credits: number;
    featured: boolean;
    badge: string;
    // One feature line per line of text; blank = built from the limits.
    highlights: string;
    is_active: boolean;
}

type PageText = Record<string, string> & { faqs: { q: string; a: string }[] };

const props = defineProps<{ plans: Plan[]; gstPercent: number; pageText: PageText; pageDefaults: PageText }>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Plans', href: '/admin/plans' }] } });

const { canManage } = useAdminAccess();

const inr = (n: number | null) => '₹' + Number(n ?? 0).toLocaleString('en-IN', { maximumFractionDigits: 2 });
const withGst = (price: number) => Math.round(price * (100 + props.gstPercent)) / 100;

// Percent off the struck-out MRP; 0 when there is no discount.
const offPercent = (price: number, mrp: number | null) => (mrp && mrp > price ? Math.round(((mrp - price) / mrp) * 100) : 0);
const priceOf = (p: Plan) => Number(p.price);
const mrpOf = (p: Plan) => (p.mrp !== null ? Number(p.mrp) : null);
const offOf = (p: Plan) => offPercent(priceOf(p), mrpOf(p));

// Monthly / yearly plans from before keep their calendar period.
const calendarBased = (p: Plan) => p.interval === 'monthly' || p.interval === 'yearly';
const period = (p: Plan) => (calendarBased(p) ? p.interval_label : `${p.duration_days ?? 30} days`);

// The lines the pricing page shows: the plan's own, or the built-in ones made from its limits.
const lines = (p: Plan) => (p.features?.highlights?.length ? p.features.highlights : p.auto_feature_list);

const toDraft = (p: Plan): Draft => ({
    name: p.name,
    tagline: p.tagline ?? '',
    price: Number(p.price),
    mrp: p.mrp !== null ? Number(p.mrp) : null,
    duration_days: p.duration_days ?? 30,
    job_live_days: p.job_live_days,
    job_post_limit: p.features?.job_post_limit ?? 0,
    contact_unlock_limit: p.features?.contact_unlock_limit ?? 0,
    contact_database_limit: p.features?.contact_database_limit ?? 0,
    ai_call_credits: p.features?.ai_call_credits ?? 0,
    featured: p.features?.featured ?? false,
    badge: p.features?.badge ?? '',
    highlights: (p.features?.highlights ?? []).join('\n'),
    is_active: p.is_active,
});

const drafts = reactive<Record<number, Draft>>({});
// Fresh rows after every save, add or delete.
watch(
    () => props.plans,
    (plans) => {
        for (const key of Object.keys(drafts)) delete drafts[Number(key)];
        for (const p of plans) drafts[p.id] = toDraft(p);
    },
    { immediate: true },
);

const payload = (d: Draft) => ({
    ...d,
    tagline: d.tagline.trim() || null,
    mrp: d.mrp || null,
    job_live_days: d.job_live_days || null,
    badge: d.badge.trim() || null,
    highlights: d.highlights
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean),
});

const page = usePage();
const errors = computed(() => Object.values(page.props.errors as Record<string, string>));

// Two clicks: the first arms the delete button, the second deletes.
const confirming = ref<number | null>(null);

// ── Edit one plan (opens in a dialog) ───────────────────────────────
const editingId = ref<number | null>(null);
const editingPlans = computed(() => props.plans.filter((p) => p.id === editingId.value));

const openEdit = (p: Plan) => {
    // Start from the saved values, not from an unsaved edit left over from before.
    drafts[p.id] = toDraft(p);
    editingId.value = p.id;
};

const closeEdit = () => {
    editingId.value = null;
    confirming.value = null;
};

const save = (p: Plan) => {
    const d = drafts[p.id];
    router.patch(
        `/admin/plans/${p.id}`,
        { ...payload(d), ...(calendarBased(p) ? { duration_days: undefined } : {}) },
        { preserveScroll: true, onSuccess: () => closeEdit() },
    );
};

const remove = (p: Plan) => {
    if (confirming.value !== p.id) {
        confirming.value = p.id;
        return;
    }
    router.delete(`/admin/plans/${p.id}`, { preserveScroll: true, onSuccess: () => closeEdit() });
};

// ── New plan (opens in a dialog) ────────────────────────────────────
const adding = ref(false);
const blank = (): Draft & { type: 'job' | 'database' } => ({
    type: 'job',
    name: '',
    tagline: '',
    price: 999,
    mrp: null,
    duration_days: 30,
    job_live_days: 15,
    job_post_limit: 3,
    contact_unlock_limit: 50,
    contact_database_limit: 3000,
    ai_call_credits: 0,
    featured: false,
    badge: '',
    highlights: '',
    is_active: true,
});
const fresh = reactive(blank());

const openNew = () => {
    Object.assign(fresh, blank());
    adding.value = true;
};

const create = () => {
    router.post('/admin/plans', payload(fresh), {
        preserveScroll: true,
        onSuccess: () => {
            Object.assign(fresh, blank());
            adding.value = false;
        },
    });
};

// ── Pricing page text ───────────────────────────────────────────────
const editingPage = ref(false);
const pageForm = reactive<PageText>(JSON.parse(JSON.stringify(props.pageText)));
watch(
    () => props.pageText,
    (text) => Object.assign(pageForm, JSON.parse(JSON.stringify(text))),
);

// Grouped as the page reads, top to bottom. `long` fields get a textarea.
const pageGroups: { title: string; fields: { key: string; label: string; long?: boolean }[] }[] = [
    {
        title: 'Top of the page',
        fields: [
            { key: 'eyebrow', label: 'Small line above the heading' },
            { key: 'headline', label: 'Heading' },
            { key: 'intro', label: 'Intro', long: true },
            { key: 'gst_note', label: 'GST line after the intro ({gst} = rate)', long: true },
        ],
    },
    {
        title: 'Job plans section',
        fields: [
            { key: 'job_label', label: 'Small label' },
            { key: 'job_title', label: 'Title' },
            { key: 'job_lede', label: 'Description', long: true },
        ],
    },
    {
        title: 'Karigar Database section',
        fields: [
            { key: 'database_label', label: 'Small label' },
            { key: 'database_title', label: 'Title' },
            { key: 'database_lede', label: 'Description', long: true },
        ],
    },
    {
        title: 'AI call credits section',
        fields: [
            { key: 'credits_label', label: 'Small label' },
            { key: 'credits_title', label: 'Title' },
            { key: 'credits_lede', label: 'Description', long: true },
            { key: 'credits_badge', label: 'Badge on the popular pack' },
        ],
    },
    {
        title: 'Bottom block',
        fields: [
            { key: 'cta_title', label: 'Heading' },
            { key: 'cta_text', label: 'Text', long: true },
            { key: 'cta_button', label: 'Button (signed-out visitors)' },
        ],
    },
    {
        title: 'Search engines',
        fields: [
            { key: 'meta_title', label: 'Browser tab / Google title' },
            { key: 'meta_description', label: 'Google description', long: true },
        ],
    },
];

const addFaq = () => pageForm.faqs.push({ q: '', a: '' });
const moveFaq = (i: number, by: number) => {
    const [item] = pageForm.faqs.splice(i, 1);
    pageForm.faqs.splice(i + by, 0, item);
};
const savePage = () => router.put('/admin/plans/page', { ...pageForm }, { preserveScroll: true });
const resetPage = () => Object.assign(pageForm, JSON.parse(JSON.stringify(props.pageDefaults)));

const input = 'w-full rounded-xl border bg-background px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40';
const label = 'mb-1 block text-xs font-medium text-muted-foreground';
</script>

<template>
    <Head title="Plans" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader
            :icon="Layers"
            title="Plans & Limits"
            description="Everything on the pricing page comes from here: plans, their feature lines and badges, and the page text below them. A new price or length reaches Razorpay by itself on the next checkout; running subscriptions keep what they signed up for."
            :count="plans.length"
        >
            <template #action>
                <button
                    v-if="canManage"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white transition hover:opacity-90"
                    @click="openNew"
                >
                    <Plus class="size-4" /> New plan
                </button>
            </template>
        </PageHeader>

        <ul v-if="errors.length" class="rounded-2xl border border-rose-500/30 bg-rose-500/10 px-5 py-3 text-sm text-rose-700 dark:text-rose-300">
            <li v-for="error in errors" :key="error">{{ error }}</li>
        </ul>

        <!-- Plan boxes: each one reads as it does on /pricing. Edit opens the full form. -->
        <div v-if="plans.length" class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
            <article
                v-for="p in plans"
                :key="p.id"
                class="flex flex-col rounded-2xl border bg-card p-5 shadow-sm transition hover:shadow-md"
                :class="p.is_active ? '' : 'opacity-70'"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span
                                class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                :class="p.type === 'database' ? 'bg-sky-500/10 text-sky-600 dark:text-sky-300' : 'bg-muted text-muted-foreground'"
                            >{{ p.type === 'database' ? 'Database plan' : 'Job plan' }}</span>
                            <span v-if="p.features?.featured" class="rounded-full bg-orange-500/10 px-2 py-0.5 text-[11px] font-semibold text-orange-600 dark:text-orange-300">
                                {{ p.features?.badge || 'Popular' }}
                            </span>
                        </div>
                        <h3 class="mt-2 truncate text-lg font-semibold">{{ p.name }}</h3>
                        <p v-if="p.tagline" class="text-xs text-muted-foreground">{{ p.tagline }}</p>
                    </div>
                    <span
                        class="inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset"
                        :class="p.is_active ? 'bg-emerald-500/10 text-emerald-600 ring-emerald-500/20 dark:text-emerald-300' : 'bg-muted text-muted-foreground ring-border'"
                    >
                        {{ p.is_active ? 'Active' : 'Hidden' }}
                    </span>
                </div>

                <div class="mt-4 rounded-xl bg-muted/40 p-4">
                    <div class="flex flex-wrap items-baseline gap-x-2">
                        <span v-if="offOf(p)" class="text-sm text-muted-foreground line-through">{{ inr(mrpOf(p)) }}</span>
                        <span class="text-3xl font-bold tracking-tight">{{ inr(priceOf(p)) }}</span>
                        <span class="text-sm text-muted-foreground">/ {{ period(p) }}</span>
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        <span v-if="offOf(p)" class="mr-1 font-semibold text-emerald-600 dark:text-emerald-400">{{ offOf(p) }}% OFF</span>
                        <template v-if="gstPercent > 0">{{ inr(withGst(priceOf(p))) }} with {{ gstPercent }}% GST</template>
                    </p>
                </div>

                <ul class="mt-4 flex-1 space-y-2 text-sm">
                    <li v-for="line in lines(p).slice(0, 6)" :key="line" class="flex gap-2">
                        <Check class="mt-0.5 size-4 shrink-0 text-orange-600" />
                        <span>{{ line }}</span>
                    </li>
                    <li v-if="lines(p).length > 6" class="pl-6 text-xs text-muted-foreground">+{{ lines(p).length - 6 }} more</li>
                    <li v-if="lines(p).length === 0" class="text-xs text-muted-foreground">No feature lines yet</li>
                </ul>

                <div class="mt-5 flex items-center justify-between gap-3 border-t pt-4">
                    <span class="text-xs text-muted-foreground">{{ p.subscriptions_count ? `${p.subscriptions_count} bought` : 'Not bought yet' }}</span>
                    <button
                        v-if="canManage"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted"
                        @click="openEdit(p)"
                    >
                        <Pencil class="size-4" /> Edit
                    </button>
                </div>
            </article>
        </div>
        <div v-else class="rounded-2xl border border-dashed bg-card px-5 py-14 text-center">
            <p class="font-medium">No plans yet</p>
            <p class="mt-1 text-sm text-muted-foreground">Add the first plan. It shows on /pricing once it is active.</p>
        </div>

        <!-- Pricing page text: every word on /pricing around the plans -->
        <div v-if="canManage" class="rounded-2xl border bg-card shadow-sm">
            <button class="flex w-full items-center justify-between gap-3 p-5 text-left" @click="editingPage = !editingPage">
                <span class="flex items-center gap-3">
                    <FileText class="size-5 text-orange-600" />
                    <span>
                        <span class="block font-semibold">Pricing page text</span>
                        <span class="block text-xs text-muted-foreground">Headings, descriptions, badges, FAQ and the bottom block on the public /pricing page. A blank box shows the built-in text.</span>
                    </span>
                </span>
                <ChevronDown class="size-5 shrink-0 text-muted-foreground transition" :class="editingPage ? 'rotate-180' : ''" />
            </button>

            <div v-if="editingPage" class="border-t p-5">
                <div class="grid gap-6 lg:grid-cols-2">
                    <fieldset v-for="group in pageGroups" :key="group.title" class="rounded-xl border p-4">
                        <legend class="px-1 text-sm font-semibold">{{ group.title }}</legend>
                        <div class="space-y-3">
                            <div v-for="field in group.fields" :key="field.key">
                                <label :class="label">{{ field.label }}</label>
                                <textarea v-if="field.long" v-model="pageForm[field.key]" rows="3" :class="input" :placeholder="pageDefaults[field.key]"></textarea>
                                <input v-else v-model="pageForm[field.key]" :class="input" :placeholder="pageDefaults[field.key]" />
                            </div>
                        </div>
                    </fieldset>
                </div>

                <fieldset class="mt-6 rounded-xl border p-4">
                    <legend class="px-1 text-sm font-semibold">FAQ</legend>
                    <div class="mb-3 grid gap-3 sm:grid-cols-2">
                        <div>
                            <label :class="label">Small label</label>
                            <input v-model="pageForm.faq_label" :class="input" :placeholder="pageDefaults.faq_label" />
                        </div>
                        <div>
                            <label :class="label">Title</label>
                            <input v-model="pageForm.faq_title" :class="input" :placeholder="pageDefaults.faq_title" />
                        </div>
                    </div>
                    <p class="mb-3 text-xs text-muted-foreground">Write {gst} for the GST rate. Remove every question to hide the FAQ.</p>
                    <div class="space-y-3">
                        <div v-for="(faq, i) in pageForm.faqs" :key="i" class="rounded-xl border bg-background/50 p-3">
                            <div class="flex items-start gap-2">
                                <span class="mt-2 w-5 shrink-0 text-xs font-semibold text-muted-foreground">{{ i + 1 }}.</span>
                                <div class="flex-1 space-y-2">
                                    <input v-model="faq.q" :class="input" placeholder="Question" />
                                    <textarea v-model="faq.a" rows="2" :class="input" placeholder="Answer"></textarea>
                                </div>
                                <div class="flex shrink-0 flex-col gap-1">
                                    <button class="rounded-lg px-2 py-1 text-xs text-muted-foreground hover:bg-muted disabled:opacity-30" :disabled="i === 0" title="Move up" @click="moveFaq(i, -1)">↑</button>
                                    <button class="rounded-lg px-2 py-1 text-xs text-muted-foreground hover:bg-muted disabled:opacity-30" :disabled="i === pageForm.faqs.length - 1" title="Move down" @click="moveFaq(i, 1)">↓</button>
                                    <button class="rounded-lg p-1.5 text-rose-600 hover:bg-rose-500/10" title="Remove" @click="pageForm.faqs.splice(i, 1)"><Trash2 class="size-3.5" /></button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <button class="mt-3 inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-sm font-semibold hover:bg-muted" @click="addFaq">
                        <Plus class="size-4" /> Add question
                    </button>
                </fieldset>

                <div class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                    <div class="flex items-center gap-3 text-sm">
                        <button class="text-muted-foreground underline-offset-2 hover:underline" @click="resetPage">Fill in the built-in text</button>
                        <a href="/pricing" target="_blank" class="text-orange-600 underline-offset-2 hover:underline">Open /pricing ↗</a>
                    </div>
                    <button
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95"
                        @click="savePage"
                    >
                        <Check class="size-4" /> Save page text
                    </button>
                </div>
            </div>
        </div>

        <!-- Edit one plan: the full form -->
        <Dialog :open="editingId !== null" @update:open="(open: boolean) => { if (!open) closeEdit(); }">
            <template v-for="p in editingPlans" :key="p.id">
                <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>Edit {{ p.name }}</DialogTitle>
                        <DialogDescription>
                            <span v-if="p.subscriptions_count">{{ p.subscriptions_count }} bought. </span>A new price reaches Razorpay on the next checkout; running subscriptions keep what they signed up for.
                        </DialogDescription>
                    </DialogHeader>

                    <ul v-if="errors.length" class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-2 text-sm text-rose-700 dark:text-rose-300">
                        <li v-for="error in errors" :key="error">{{ error }}</li>
                    </ul>

                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label :class="label">Name</label>
                            <input v-model="drafts[p.id].name" :class="input" />
                        </div>
                        <div class="sm:col-span-1 lg:col-span-3">
                            <label :class="label">Tagline (optional)</label>
                            <input v-model="drafts[p.id].tagline" :class="input" placeholder="Ideal for small teams" />
                        </div>
                        <div>
                            <label :class="label">Price ₹ (before GST)</label>
                            <input v-model.number="drafts[p.id].price" type="number" min="1" step="1" :class="input" />
                        </div>
                        <div>
                            <label :class="label">MRP ₹, struck out (optional)</label>
                            <input v-model.number="drafts[p.id].mrp" type="number" min="0" step="1" :class="input" />
                        </div>
                        <div>
                            <label :class="label">Plan runs for (days, min 7)</label>
                            <input v-if="!calendarBased(p)" v-model.number="drafts[p.id].duration_days" type="number" min="7" :class="input" />
                            <p v-else class="py-2 text-sm text-muted-foreground">1 {{ p.interval_label }} (calendar)</p>
                        </div>
                        <!-- A database plan posts no jobs. -->
                        <div v-if="p.type !== 'database'">
                            <label :class="label">Each job live for (days)</label>
                            <input v-model.number="drafts[p.id].job_live_days" type="number" min="1" :class="input" placeholder="Whole plan" />
                        </div>
                        <div v-if="p.type !== 'database'">
                            <label :class="label">Job posts per plan period (0 = unlimited)</label>
                            <input v-model.number="drafts[p.id].job_post_limit" type="number" min="0" :class="input" />
                        </div>
                        <div>
                            <label :class="label">Database unlocks (0 = unlimited)</label>
                            <input v-model.number="drafts[p.id].contact_unlock_limit" type="number" min="0" :class="input" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-orange-600 dark:text-orange-400">Karigar-database contacts</label>
                            <input v-model.number="drafts[p.id].contact_database_limit" type="number" min="0" :class="input" />
                        </div>
                        <div>
                            <label :class="label">AI call credits with each payment</label>
                            <input v-model.number="drafts[p.id].ai_call_credits" type="number" min="0" :class="input" />
                        </div>
                        <div class="sm:col-span-2 lg:col-span-4">
                            <label :class="label">Feature lines on the pricing page and app, one per line. Blank shows the lines below, built from the limits.</label>
                            <textarea v-model="drafts[p.id].highlights" rows="5" :class="input" :placeholder="p.auto_feature_list.join('\n')"></textarea>
                            <button
                                v-if="!drafts[p.id].highlights.trim()"
                                class="mt-1 text-xs text-orange-600 underline-offset-2 hover:underline"
                                @click="drafts[p.id].highlights = p.auto_feature_list.join('\n')"
                            >
                                Start from these lines
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                        <div class="flex items-center gap-4 text-sm">
                            <label class="flex items-center gap-2"><input v-model="drafts[p.id].featured" type="checkbox" class="size-4 rounded border-input text-orange-600 focus:ring-orange-500/40" /> Badge</label>
                            <input v-if="drafts[p.id].featured" v-model="drafts[p.id].badge" maxlength="30" class="w-40 rounded-lg border bg-background px-2 py-1 text-sm" placeholder="Most popular" />
                            <label class="flex items-center gap-2"><input v-model="drafts[p.id].is_active" type="checkbox" class="size-4 rounded border-input text-orange-600 focus:ring-orange-500/40" /> Active</label>
                        </div>
                        <div class="flex items-center gap-2">
                            <!-- A plan someone bought stays for its invoices; hide it instead. -->
                            <button
                                v-if="!p.subscriptions_count"
                                class="inline-flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-sm font-semibold text-rose-600 transition hover:bg-rose-500/10"
                                @click="remove(p)"
                            >
                                <Trash2 class="size-4" /> {{ confirming === p.id ? 'Sure? Delete' : 'Delete' }}
                            </button>
                            <button
                                class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95"
                                @click="save(p)"
                            >
                                <Check class="size-4" /> Save
                            </button>
                        </div>
                    </div>
                </DialogContent>
            </template>
        </Dialog>

        <!-- New plan -->
        <Dialog :open="adding" @update:open="(open: boolean) => { if (!open) adding = false; }">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>New plan</DialogTitle>
                    <DialogDescription>It shows on /pricing once it is active.</DialogDescription>
                </DialogHeader>

                <ul v-if="errors.length" class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-2 text-sm text-rose-700 dark:text-rose-300">
                    <li v-for="error in errors" :key="error">{{ error }}</li>
                </ul>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label :class="label">Type</label>
                        <select v-model="fresh.type" :class="input">
                            <option value="job">Job plan</option>
                            <option value="database">Database plan</option>
                        </select>
                    </div>
                    <div>
                        <label :class="label">Name</label>
                        <input v-model="fresh.name" :class="input" placeholder="1 Month" />
                    </div>
                    <div class="sm:col-span-2">
                        <label :class="label">Tagline (optional)</label>
                        <input v-model="fresh.tagline" :class="input" placeholder="Ideal for small teams" />
                    </div>
                    <div>
                        <label :class="label">Price ₹ (before GST)</label>
                        <input v-model.number="fresh.price" type="number" min="1" :class="input" />
                    </div>
                    <div>
                        <label :class="label">MRP ₹, struck out (optional)</label>
                        <input v-model.number="fresh.mrp" type="number" min="0" :class="input" />
                    </div>
                    <div>
                        <label :class="label">Plan runs for (days, min 7)</label>
                        <input v-model.number="fresh.duration_days" type="number" min="7" :class="input" />
                    </div>
                    <div v-if="fresh.type === 'job'">
                        <label :class="label">Each job live for (days)</label>
                        <input v-model.number="fresh.job_live_days" type="number" min="1" :class="input" />
                    </div>
                    <div v-if="fresh.type === 'job'">
                        <label :class="label">Job posts per plan period</label>
                        <input v-model.number="fresh.job_post_limit" type="number" min="0" :class="input" />
                    </div>
                    <div>
                        <label :class="label">Database unlocks (0 = unlimited)</label>
                        <input v-model.number="fresh.contact_unlock_limit" type="number" min="0" :class="input" />
                    </div>
                    <div>
                        <label :class="label">Karigar-database contacts</label>
                        <input v-model.number="fresh.contact_database_limit" type="number" min="0" :class="input" />
                    </div>
                    <div>
                        <label :class="label">AI call credits with each payment</label>
                        <input v-model.number="fresh.ai_call_credits" type="number" min="0" :class="input" />
                    </div>
                    <div class="sm:col-span-2 lg:col-span-4">
                        <label :class="label">Feature lines, one per line (optional; blank = built from the limits)</label>
                        <textarea v-model="fresh.highlights" rows="4" :class="input" placeholder="1 job post, live for 15 days&#10;AI-ranked applicants&#10;GST invoice for every payment"></textarea>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                    <div class="flex items-center gap-4 text-sm">
                        <label class="flex items-center gap-2"><input v-model="fresh.featured" type="checkbox" class="size-4 rounded border-input text-orange-600" /> Badge</label>
                        <input v-if="fresh.featured" v-model="fresh.badge" maxlength="30" class="w-40 rounded-lg border bg-background px-2 py-1 text-sm" placeholder="Most popular" />
                        <label class="flex items-center gap-2"><input v-model="fresh.is_active" type="checkbox" class="size-4 rounded border-input text-orange-600" /> Active</label>
                    </div>
                    <button
                        :disabled="!fresh.name.trim()"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 disabled:opacity-50"
                        @click="create"
                    >
                        <Plus class="size-4" /> Add plan
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
