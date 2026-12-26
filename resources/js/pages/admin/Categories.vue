<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Check, EyeOff, Pencil, Plus, Search, Sparkles, Tags, Trash2, X } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import PageHeader from '@/components/PageHeader.vue';
import { useAdminAccess } from '@/composables/useAdminAccess';
import SkillTagInput from '@/components/SkillTagInput.vue';

interface Category {
    id: number;
    name: string;
    slug: string;
    is_active: boolean;
    sort_order: number;
    jobs_count: number;
    skills: string[] | null;
    job_titles: string[] | null;
}

// A job title employers typed that no category lists yet.
interface CustomTitle {
    id: number;
    title: string;
    employers: number;
    jobs: number;
    // The category its jobs were posted under most.
    category: string | null;
    last_used: string;
}

const props = defineProps<{ categories: Category[]; customTitles: CustomTitle[] }>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Categories', href: '/admin/categories' }] } });

// ── Search and filter (QA 17 Dec 2026) ─────────────────────────────
// Matches the name, its job titles (sub-categories) and its skills.
const search = ref('');
const status = ref<'all' | 'active' | 'hidden'>('all');
const filtered = computed(() => {
    const q = search.value.trim().toLowerCase();
    return props.categories.filter((c) => {
        if (status.value === 'active' && !c.is_active) return false;
        if (status.value === 'hidden' && c.is_active) return false;
        if (!q) return true;
        return [c.name, ...(c.job_titles ?? []), ...(c.skills ?? [])].some((v) => v.toLowerCase().includes(q));
    });
});
const counts = computed(() => ({
    all: props.categories.length,
    active: props.categories.filter((c) => c.is_active).length,
    hidden: props.categories.filter((c) => !c.is_active).length,
}));
// Which job titles / skills matched the search, to show why a row is listed.
const hits = (c: Category) => {
    const q = search.value.trim().toLowerCase();
    if (!q || c.name.toLowerCase().includes(q)) return [];
    return [...(c.job_titles ?? []), ...(c.skills ?? [])].filter((v) => v.toLowerCase().includes(q)).slice(0, 4);
};

const { canManage } = useAdminAccess();

// ── Add / Edit popup ───────────────────────────────────────────────
// The name, its job titles (the sub-categories employers pick from on the
// job form) and its skills, all in one place.
const dialogOpen = ref(false);
const editing = ref<Category | null>(null);
const form = useForm({
    name: '',
    is_active: true,
    sort_order: '' as number | string,
    job_titles: [] as string[],
    skills: [] as string[],
});

const openAdd = () => {
    editing.value = null;
    form.reset();
    form.clearErrors();
    form.name = search.value.trim();
    dialogOpen.value = true;
};

const openEdit = (c: Category) => {
    editing.value = c;
    form.clearErrors();
    form.name = c.name;
    form.is_active = c.is_active;
    form.sort_order = c.sort_order === 999 ? '' : c.sort_order;
    form.job_titles = [...(c.job_titles ?? [])];
    form.skills = [...(c.skills ?? [])];
    dialogOpen.value = true;
};

const save = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
    };
    form.transform((data) => ({
        ...data,
        name: data.name.trim(),
        sort_order: data.sort_order === '' ? null : Number(data.sort_order),
    }));
    if (editing.value) form.patch(`/admin/categories/${editing.value.id}`, options);
    else form.post('/admin/categories', options);
};

const toggle = (c: Category) => {
    router.patch(`/admin/categories/${c.id}`, { is_active: !c.is_active }, { preserveScroll: true });
};

const remove = (c: Category) => {
    const used = c.jobs_count ? ` ${c.jobs_count} job${c.jobs_count === 1 ? '' : 's'} use it; they keep the name but it leaves every list.` : '';
    if (window.confirm(`Delete "${c.name}" with its ${c.job_titles?.length ?? 0} job titles and ${c.skills?.length ?? 0} skills?${used} This cannot be undone. (Hide keeps it.)`)) {
        router.delete(`/admin/categories/${c.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                if (editing.value?.id === c.id) dialogOpen.value = false;
            },
        });
    }
};

// ── Job titles employers typed ──────────────────────────────────────
// Each row can be tidied before it joins a category, which starts as the one
// its jobs were posted under (when that category is live).
const activeCategories = computed(() => props.categories.filter((c) => c.is_active));
const drafts = reactive<Record<number, { title: string; categoryId: number | '' }>>({});
const customError = ref<string | null>(null);
const busy = ref<number | null>(null);

watch(
    () => props.customTitles,
    (list) => {
        for (const t of list) {
            drafts[t.id] ??= {
                title: t.title,
                categoryId: activeCategories.value.find((c) => c.name === t.category)?.id ?? '',
            };
        }
    },
    { immediate: true },
);

const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;

const customAction = (t: CustomTitle, action: 'add' | 'hide', data: Record<string, string | number> = {}) => {
    customError.value = null;
    busy.value = t.id;
    router.post(`/admin/categories/custom-titles/${t.id}/${action}`, data, {
        preserveScroll: true,
        onError: (errors) => (customError.value = Object.values(errors)[0] ?? null),
        onFinish: () => (busy.value = null),
    });
};

const addCustom = (t: CustomTitle) => {
    const draft = drafts[t.id];
    customAction(t, 'add', { title: draft.title.trim(), category_id: draft.categoryId });
};
</script>

<template>
    <Head title="Categories" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader :icon="Tags" title="Job Categories" description="The master list employers pick from when posting jobs" :count="categories.length" />

        <!-- Search, filter, add (QA 17 Dec 2026) -->
        <div class="flex flex-col gap-3 rounded-2xl border bg-card p-4 shadow-sm md:flex-row md:items-center">
            <div class="relative flex-1">
                <Search class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                <input
                    v-model="search"
                    type="search"
                    placeholder="Search categories, job titles or skills…"
                    aria-label="Search categories"
                    class="w-full rounded-xl border bg-background py-2.5 pl-10 pr-4 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                />
            </div>
            <div class="flex shrink-0 rounded-xl border bg-background p-1 text-xs font-semibold">
                <button
                    v-for="key in (['all', 'active', 'hidden'] as const)"
                    :key="key"
                    type="button"
                    class="rounded-lg px-3 py-1.5 capitalize transition"
                    :class="status === key ? 'bg-foreground text-background' : 'text-muted-foreground hover:text-foreground'"
                    @click="status = key"
                >
                    {{ key }} ({{ counts[key] }})
                </button>
            </div>
            <button
                v-if="canManage"
                type="button"
                class="inline-flex h-[42px] shrink-0 items-center justify-center gap-1.5 rounded-xl bg-primary px-5 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95"
                @click="openAdd"
            >
                <Plus class="size-4" /> Add category
            </button>
        </div>

        <!-- Job titles employers typed that no category lists yet -->
        <section class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div class="flex flex-col gap-1 border-b px-5 py-4">
                <h2 class="flex items-center gap-2 text-sm font-semibold">
                    <Sparkles class="size-4 text-orange-500" /> New job titles from employers
                    <span v-if="customTitles.length" class="rounded-full bg-orange-500/10 px-2 py-0.5 text-xs font-semibold text-orange-600 dark:text-orange-300">{{ customTitles.length }}</span>
                </h2>
                <p class="text-xs text-muted-foreground">
                    Titles employers added on the job form that no category lists. Add the good ones to a category, and the next employer finds them in the list. Hide the rest: a hidden title does not come back.
                </p>
                <p v-if="customError" class="text-xs text-rose-500">{{ customError }}</p>
            </div>
            <p v-if="customTitles.length === 0" class="px-5 py-6 text-center text-sm text-muted-foreground">Nothing new right now.</p>
            <template v-for="t in customTitles" :key="t.id">
                <div v-if="drafts[t.id]" class="flex flex-col gap-3 border-b px-5 py-3 last:border-0 md:flex-row md:items-center">
                    <div class="min-w-0 flex-1">
                        <input
                            v-model="drafts[t.id].title"
                            maxlength="60"
                            :readonly="!canManage"
                            :aria-label="`Job title: ${t.title}`"
                            class="w-full rounded-lg border bg-background px-3 py-1.5 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                        />
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{ plural(t.employers, 'employer') }} · {{ plural(t.jobs, 'job') }} · last {{ t.last_used }}<template v-if="t.category"> · posted under {{ t.category }}</template>
                        </p>
                    </div>
                    <div v-if="canManage" class="flex shrink-0 flex-wrap items-center gap-2">
                        <select
                            v-model="drafts[t.id].categoryId"
                            :aria-label="`Category for ${t.title}`"
                            class="h-9 w-48 rounded-lg border bg-background px-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                        >
                            <option value="">Add to category…</option>
                            <option v-for="c in activeCategories" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                        <button
                            :disabled="busy === t.id || drafts[t.id].categoryId === '' || !drafts[t.id].title.trim()"
                            class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-primary px-3 text-xs font-semibold text-white transition hover:opacity-90 disabled:opacity-50"
                            @click="addCustom(t)"
                        >
                            <Plus class="size-3.5" /> Add
                        </button>
                        <button
                            :disabled="busy === t.id"
                            class="inline-flex h-9 items-center gap-1.5 rounded-lg px-2.5 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground disabled:opacity-50"
                            @click="customAction(t, 'hide')"
                        >
                            <EyeOff class="size-3.5" /> Hide
                        </button>
                    </div>
                </div>
            </template>
        </section>

        <!-- List -->
        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div v-for="c in filtered" :key="c.id" class="flex flex-col gap-2 border-b px-5 py-3.5 last:border-0 md:flex-row md:items-center md:justify-between">
                <button type="button" class="min-w-0 flex-1 text-left" :disabled="!canManage" @click="openEdit(c)">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-medium">{{ c.name }}</span>
                        <span
                            class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset"
                            :class="c.is_active ? 'bg-orange-500/10 text-orange-600 ring-orange-500/20 dark:text-orange-300' : 'bg-muted text-muted-foreground ring-border'"
                        >
                            {{ c.is_active ? 'Active' : 'Hidden' }}
                        </span>
                        <span class="text-xs text-muted-foreground">{{ plural(c.job_titles?.length ?? 0, 'job title') }} · {{ plural(c.skills?.length ?? 0, 'skill') }} · {{ plural(c.jobs_count, 'job') }}</span>
                    </div>
                    <!-- Sub-categories at a glance -->
                    <div v-if="c.job_titles?.length" class="mt-1.5 flex flex-wrap gap-1">
                        <span v-for="t in c.job_titles.slice(0, 6)" :key="t" class="rounded-md bg-muted px-2 py-0.5 text-[11px] text-muted-foreground">{{ t }}</span>
                        <span v-if="c.job_titles.length > 6" class="px-1 text-[11px] text-muted-foreground">+{{ c.job_titles.length - 6 }} more</span>
                    </div>
                    <p v-if="hits(c).length" class="mt-1 text-[11px] text-orange-600 dark:text-orange-300">Matches: {{ hits(c).join(', ') }}</p>
                </button>
                <div v-if="canManage" class="flex shrink-0 items-center gap-1">
                    <button
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                        @click="openEdit(c)"
                    >
                        <Pencil class="size-3.5" /> Edit
                    </button>
                    <button
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                        @click="toggle(c)"
                    >
                        <component :is="c.is_active ? X : Check" class="size-3.5" /> {{ c.is_active ? 'Hide' : 'Activate' }}
                    </button>
                    <button
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-rose-600 transition hover:bg-rose-500/10 dark:text-rose-400"
                        @click="remove(c)"
                    >
                        <Trash2 class="size-3.5" /> Delete
                    </button>
                </div>
            </div>
            <div v-if="categories.length === 0" class="px-5 py-12 text-center text-sm text-muted-foreground">
                No categories yet — add your first one.
            </div>
            <div v-else-if="filtered.length === 0" class="px-5 py-12 text-center text-sm text-muted-foreground">
                Nothing matches "{{ search }}".
                <button v-if="canManage" type="button" class="ml-1 font-semibold text-primary hover:underline" @click="openAdd">Add it as a category</button>
            </div>
        </div>

        <!-- Add / Edit popup -->
        <Dialog v-model:open="dialogOpen">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ editing ? `Edit ${editing.name}` : 'Add category' }}</DialogTitle>
                    <DialogDescription>
                        Job titles are the sub-categories employers pick on the job form; skills are suggested once the category is picked.
                    </DialogDescription>
                </DialogHeader>

                <form id="category-form" class="grid gap-5" @submit.prevent="save">
                    <div class="grid gap-4 sm:grid-cols-[1fr_9rem]">
                        <div class="grid gap-1.5">
                            <label for="cat-name" class="text-sm font-medium">Category name <span class="text-rose-600">*</span></label>
                            <input
                                id="cat-name"
                                v-model="form.name"
                                maxlength="80"
                                placeholder="e.g. Tailoring"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                            />
                            <p v-if="form.errors.name" class="text-xs text-rose-500">{{ form.errors.name }}</p>
                            <p v-else-if="editing && editing.jobs_count && form.name.trim() !== editing.name" class="text-xs text-amber-700 dark:text-amber-300">
                                {{ plural(editing.jobs_count, 'job') }} move to the new name.
                            </p>
                        </div>
                        <div class="grid gap-1.5">
                            <label for="cat-order" class="text-sm font-medium">Display order</label>
                            <input
                                id="cat-order"
                                v-model="form.sort_order"
                                type="number"
                                min="0"
                                max="9999"
                                placeholder="Auto"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                            />
                            <p v-if="form.errors.sort_order" class="text-xs text-rose-500">{{ form.errors.sort_order }}</p>
                        </div>
                    </div>

                    <label class="flex cursor-pointer items-center justify-between gap-4 rounded-xl border p-3">
                        <span class="grid gap-0.5">
                            <span class="text-sm font-semibold">Active</span>
                            <span class="text-xs text-muted-foreground">Hidden categories stay saved but no one can pick them.</span>
                        </span>
                        <input v-model="form.is_active" type="checkbox" role="switch" class="size-5 shrink-0 accent-orange-600" />
                    </label>

                    <div class="grid gap-1.5">
                        <div class="flex items-baseline justify-between">
                            <label class="text-sm font-medium">Job titles (sub-categories)</label>
                            <span class="text-xs text-muted-foreground">{{ form.job_titles.length }} / 40</span>
                        </div>
                        <p class="text-xs text-muted-foreground">Type and press Enter to add; × removes one. Add local names too (e.g. Darzi).</p>
                        <SkillTagInput v-model="form.job_titles" placeholder="Add a job title and press Enter…" />
                        <p v-if="form.errors.job_titles" class="text-xs text-rose-500">{{ form.errors.job_titles }}</p>
                    </div>

                    <div class="grid gap-1.5">
                        <div class="flex items-baseline justify-between">
                            <label class="text-sm font-medium">Skills</label>
                            <span class="text-xs text-muted-foreground">{{ form.skills.length }} / 30</span>
                        </div>
                        <SkillTagInput v-model="form.skills" placeholder="Add a skill and press Enter…" />
                        <p v-if="form.errors.skills" class="text-xs text-rose-500">{{ form.errors.skills }}</p>
                    </div>
                </form>

                <DialogFooter class="gap-2 sm:justify-between">
                    <button
                        v-if="editing"
                        type="button"
                        class="inline-flex items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-sm font-medium text-rose-600 transition hover:bg-rose-500/10 dark:text-rose-400"
                        @click="remove(editing)"
                    >
                        <Trash2 class="size-4" /> Delete category
                    </button>
                    <span v-else></span>
                    <div class="flex gap-2">
                        <button type="button" class="rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted" @click="dialogOpen = false">Cancel</button>
                        <button
                            type="submit"
                            form="category-form"
                            :disabled="form.processing || !form.name.trim()"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2 text-sm font-semibold text-white transition hover:opacity-90 disabled:opacity-60"
                        >
                            <Check class="size-4" /> {{ editing ? 'Save changes' : 'Add category' }}
                        </button>
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
