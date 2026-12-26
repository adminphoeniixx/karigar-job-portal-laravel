<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Bell, Pencil, Plus, RotateCcw, Send, Sparkles, Trash2, Wand2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminPager from '@/components/AdminPager.vue';
import AudiencePicker from '@/components/AudiencePicker.vue';
import PageHeader from '@/components/PageHeader.vue';
import PushLinkField from '@/components/PushLinkField.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useAdminAccess } from '@/composables/useAdminAccess';
import { adminDateTime } from '@/lib/adminDate';
import { everyone, isChosen } from '@/lib/audience';
import type { Audience } from '@/lib/audience';

interface Campaign {
    id: number;
    title: string;
    body: string;
    audience: string;
    audience_label: string;
    recipients_count: number;
    sent_count: number;
    failed_count: number;
    created_by: string | null;
    created_at: string | null;
}

interface Template {
    id: number;
    name: string;
    title: string;
    body: string;
    url: string | null;
    audience: Partial<Audience> | null;
    audience_label: string | null;
    // Sent by the system: when, and whether an admin has written other words for it.
    automatic: boolean;
    when: string | null;
    placeholders: string[];
    edited: boolean;
    created_by: string | null;
}

defineProps<{
    tab: 'templates' | 'sent';
    templates: Template[];
    campaigns: { data: Campaign[]; links: { url: string | null; label: string; active: boolean }[]; total?: number };
    cities: { worker: string[]; employer: string[] };
    categories: string[];
    kycStates: Record<string, string>;
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Push Notifications', href: '/admin/push-notifications' }] } });

const { canManage } = useAdminAccess();

// --- New push ---
const composeOpen = ref(false);
const form = useForm({ title: '', body: '', url: '' });
const audience = ref<Audience>(everyone());
const startedFrom = ref<number | ''>('');

// "New push" starts empty; "Use" on a template starts with its words, link and people.
const compose = (template?: Template) => {
    form.clearErrors();
    fillFrom(template);
    composeOpen.value = true;
};
const fillFrom = (template?: Template) => {
    form.title = template?.title ?? '';
    form.body = template?.body ?? '';
    form.url = template?.url ?? '';
    audience.value = { ...everyone(), ...template?.audience };
    startedFrom.value = template?.id ?? '';
};

const canSubmit = computed(() => form.title.trim() !== '' && form.body.trim() !== '' && isChosen(audience.value));

const submit = () =>
    form
        .transform((data) => ({ ...data, ...audience.value }))
        .post('/admin/push-notifications', { preserveScroll: true, onSuccess: () => (composeOpen.value = false) });

// --- Templates ---
const editing = ref<Template | 'new' | null>(null);
const automatic = computed(() => (editing.value !== 'new' && editing.value?.automatic ? editing.value : null));
const template = useForm({ name: '', title: '', body: '', url: '' });

const openTemplate = (row: Template | 'new') => {
    template.clearErrors();
    Object.assign(template, row === 'new' ? { name: '', title: '', body: '', url: '' } : { name: row.name, title: row.title, body: row.body, url: row.url ?? '' });
    editing.value = row;
};

const saveTemplate = () => {
    const done = { preserveScroll: true, onSuccess: () => (editing.value = null) };

    if (editing.value === 'new') {
        template.post('/admin/push-notifications/templates', done);
    } else if (editing.value) {
        template.patch(`/admin/push-notifications/templates/${editing.value.id}`, done);
    }
};

const removeTemplate = (row: Template) => {
    const question = row.automatic ? `Bring back the built-in wording of "${row.name}"?` : `Delete the template "${row.name}"?`;

    if (window.confirm(question)) {
        router.delete(`/admin/push-notifications/templates/${row.id}`, { preserveScroll: true });
    }
};

const token = (name: string) => `{{ ${name} }}`;
const input = 'w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40';
const rowButton = 'inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-medium whitespace-nowrap transition hover:bg-muted';

// --- AI draft panel ---
// Copy only; nothing here sends anything. The admin picks a draft, it lands in
// the title/body fields above, and the normal compose flow takes over — which
// is why this does not touch `form` until they choose one.
interface Variation {
    title: string;
    body: string;
}

const idea = ref('');
const draftLanguage = ref<'hinglish' | 'hindi' | 'english'>('hinglish');
const draftCount = ref(5);
const drafts = ref<Variation[]>([]);
const drafting = ref(false);
const draftError = ref('');
const usedDraft = ref<number | null>(null);

const languages = [
    { value: 'hinglish', label: 'Hinglish' },
    { value: 'hindi', label: 'हिंदी' },
    { value: 'english', label: 'English' },
] as const;

const generateDrafts = async () => {
    if (!idea.value.trim() || drafting.value) {
        return;
    }

    drafting.value = true;
    draftError.value = '';
    drafts.value = [];
    usedDraft.value = null;

    try {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

        const res = await fetch('/admin/push-notifications/suggest', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token,
            },
            body: JSON.stringify({
                idea: idea.value,
                count: draftCount.value,
                language: draftLanguage.value,
            }),
        });

        if (!res.ok) {
            // 422 comes back as { errors: { idea: [...] } } — the controller
            // hand-builds it, because web routes do not render JSON validation
            // errors. Anything else is the provider having a bad day, which the
            // writer has already logged server-side.
            const payload = await res.json().catch(() => null);
            const firstError = payload?.errors ? Object.values(payload.errors).flat()[0] : null;

            throw new Error((firstError as string) ?? `Could not draft copy (${res.status}).`);
        }

        drafts.value = (await res.json()).variations ?? [];

        if (drafts.value.length === 0) {
            draftError.value = 'Nothing came back. Try rewording the idea.';
        }
    } catch (e) {
        draftError.value = e instanceof Error ? e.message : 'Could not draft copy.';
    } finally {
        drafting.value = false;
    }
};

const useDraft = (draft: Variation, index: number) => {
    form.title = draft.title;
    form.body = draft.body;
    usedDraft.value = index;
};

</script>

<template>
    <Head title="Push Notifications" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader
            :icon="Bell"
            title="Push Notifications"
            description="Messages for the phones of karigars and employers: ready templates, and everything sent so far."
            :count="tab === 'sent' ? campaigns.total : templates.length"
        >
            <template #action>
                <div v-if="canManage" class="flex flex-wrap gap-2">
                    <button type="button" class="inline-flex items-center gap-1.5 rounded-xl border bg-card px-4 py-2.5 text-sm font-semibold transition hover:bg-muted" @click="openTemplate('new')">
                        <Plus class="size-4" /> Add template
                    </button>
                    <button type="button" class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white transition hover:opacity-90" @click="compose()">
                        <Send class="size-4" /> New push
                    </button>
                </div>
            </template>
        </PageHeader>

        <div class="flex flex-wrap gap-2">
            <Link
                v-for="t in [
                    { key: 'templates', label: `Templates (${templates.length})`, href: '/admin/push-notifications' },
                    { key: 'sent', label: `Sent (${campaigns.total ?? 0})`, href: '/admin/push-notifications?tab=sent' },
                ]"
                :key="t.key"
                :href="t.href"
                preserve-scroll
                class="rounded-full px-4 py-1.5 text-sm font-medium transition"
                :class="tab === t.key ? 'bg-primary text-white shadow-md shadow-orange-600/25' : 'border bg-card text-muted-foreground hover:bg-muted'"
            >
                {{ t.label }}
            </Link>
        </div>

        <!-- Templates -->
        <div v-if="tab === 'templates'" class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <ul class="divide-y">
                <li v-for="t in templates" :key="t.id" class="flex flex-col gap-3 px-5 py-4 lg:flex-row lg:items-center lg:gap-6">
                    <div class="min-w-0 lg:w-64 lg:shrink-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium">{{ t.name }}</span>
                            <span v-if="t.automatic" class="rounded-full bg-sky-500/10 px-2 py-0.5 text-xs font-semibold text-sky-700 dark:text-sky-300">Automatic</span>
                            <span v-if="t.edited" class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground">Your wording</span>
                        </div>
                        <p class="mt-0.5 text-xs text-muted-foreground">{{ t.when ?? `For: ${t.audience_label ?? 'chosen when you send it'}` }}</p>
                    </div>
                    <div class="min-w-0 flex-1 text-sm">
                        <p class="font-medium">{{ t.title }}</p>
                        <p class="text-muted-foreground">{{ t.body }}</p>
                    </div>
                    <div v-if="canManage" class="flex shrink-0 flex-wrap gap-1.5">
                        <button v-if="!t.automatic" type="button" :class="rowButton" @click="compose(t)"><Send class="size-3.5" /> Use</button>
                        <button type="button" :class="rowButton" @click="openTemplate(t)"><Pencil class="size-3.5" /> Edit</button>
                        <button v-if="t.edited" type="button" :class="rowButton" @click="removeTemplate(t)"><RotateCcw class="size-3.5" /> Built-in wording</button>
                        <button v-else-if="!t.automatic" type="button" :class="rowButton" class="text-rose-600 dark:text-rose-400" @click="removeTemplate(t)"><Trash2 class="size-3.5" /> Delete</button>
                    </div>
                </li>
            </ul>
        </div>

        <!-- Sent so far -->
        <div v-if="tab === 'sent'" class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div v-for="c in campaigns.data" :key="c.id" class="flex flex-col gap-1 border-b px-5 py-4 last:border-0">
                <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-0.5">
                    <span class="font-medium">{{ c.title }}</span>
                    <span class="shrink-0 text-xs text-muted-foreground">{{ adminDateTime(c.created_at, '') }}</span>
                </div>
                <p class="text-sm text-muted-foreground">{{ c.body }}</p>
                <div class="mt-1 flex flex-wrap items-center gap-2 text-xs">
                    <span class="inline-flex items-center rounded-full bg-muted px-2 py-0.5 font-medium text-foreground">
                        {{ c.audience_label }}
                    </span>
                    <span class="inline-flex items-center rounded-full bg-emerald-500/10 px-2 py-0.5 font-medium text-emerald-600 dark:text-emerald-300">
                        {{ c.sent_count }} sent
                    </span>
                    <span
                        v-if="c.failed_count"
                        class="inline-flex items-center rounded-full bg-rose-500/10 px-2 py-0.5 font-medium text-rose-600 dark:text-rose-300"
                    >
                        {{ c.failed_count }} failed
                    </span>
                    <span class="text-muted-foreground">{{ c.recipients_count }} {{ c.recipients_count === 1 ? 'person' : 'people' }}</span>
                    <span v-if="c.created_by" class="text-muted-foreground">· by {{ c.created_by }}</span>
                </div>
            </div>
            <div v-if="campaigns.data.length === 0" class="px-5 py-12 text-center text-sm text-muted-foreground">No push sent yet.</div>
        </div>

        <AdminPager v-if="tab === 'sent'" :paginator="campaigns" noun="pushes" />

        <!-- New push: from a template, an AI draft, or your own words -->
        <Dialog :open="composeOpen" @update:open="(open: boolean) => { if (!open) composeOpen = false; }">
            <DialogContent class="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>New push</DialogTitle>
                    <DialogDescription>Nothing is sent until you press "Send push".</DialogDescription>
                </DialogHeader>

                <!-- Draft with AI -->
                <section class="flex flex-col gap-4 rounded-xl border bg-muted/30 p-4">
                    <div class="flex items-center gap-2">
                        <Sparkles class="size-4 text-orange-500" />
                        <h2 class="text-sm font-semibold">Draft with AI</h2>
                        <span class="text-xs text-muted-foreground">optional</span>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">What is the notification about?</label>
                        <textarea
                            v-model="idea"
                            rows="2"
                            maxlength="500"
                            placeholder="e.g. new plumbing jobs in Jaipur this week"
                            class="w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                            @keydown.ctrl.enter="generateDrafts"
                        />
                    </div>

                    <div class="flex flex-wrap items-end gap-4">
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-muted-foreground">Language</label>
                            <div class="flex gap-2">
                                <button
                                    v-for="l in languages"
                                    :key="l.value"
                                    type="button"
                                    class="rounded-lg border px-3 py-1.5 text-xs font-medium transition"
                                    :class="draftLanguage === l.value
                                        ? 'border-orange-500 bg-orange-500/10 text-orange-600 dark:text-orange-300'
                                        : 'border-border text-muted-foreground hover:bg-muted'"
                                    @click="draftLanguage = l.value"
                                >
                                    {{ l.label }}
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-muted-foreground">How many</label>
                            <input
                                v-model.number="draftCount"
                                type="number"
                                min="1"
                                max="20"
                                class="w-20 rounded-lg border bg-background px-3 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                            />
                        </div>

                        <button
                            type="button"
                            :disabled="!idea.trim() || drafting"
                            class="ml-auto inline-flex items-center gap-2 rounded-xl bg-orange-500 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-orange-600 disabled:cursor-not-allowed disabled:opacity-50"
                            @click="generateDrafts"
                        >
                            <Wand2 class="size-4" />
                            {{ drafting ? 'Writing…' : 'Generate' }}
                        </button>
                    </div>

                    <p v-if="draftError" class="text-xs text-rose-500">{{ draftError }}</p>

                    <!-- Drafts. Clicking one fills the compose form below; nothing sends. -->
                    <ul v-if="drafts.length" class="flex flex-col gap-2">
                        <li
                            v-for="(d, i) in drafts"
                            :key="i"
                            class="flex items-start gap-3 rounded-xl border p-3 transition"
                            :class="usedDraft === i ? 'border-orange-500 bg-orange-500/5' : 'border-border hover:bg-muted/50'"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-semibold">{{ d.title }}</p>
                                <p class="mt-0.5 text-sm text-muted-foreground">{{ d.body }}</p>
                            </div>
                            <button
                                type="button"
                                class="shrink-0 rounded-lg border px-3 py-1.5 text-xs font-medium transition"
                                :class="usedDraft === i
                                    ? 'border-orange-500 text-orange-600 dark:text-orange-300'
                                    : 'border-border hover:bg-muted'"
                                @click="useDraft(d, i)"
                            >
                                {{ usedDraft === i ? 'Used' : 'Use this' }}
                            </button>
                        </li>
                    </ul>
                </section>

                <form class="flex flex-col gap-4" @submit.prevent="submit">
                    <div v-if="templates.some((t) => !t.automatic)">
                        <label class="mb-1 block text-sm font-medium" for="push-template">Start from a template</label>
                        <select id="push-template" :value="startedFrom" :class="input" @change="fillFrom(templates.find((t) => t.id === Number(($event.target as HTMLSelectElement).value)))">
                            <option value="">None: write my own</option>
                            <option v-for="t in templates.filter((t) => !t.automatic)" :key="t.id" :value="t.id">{{ t.name }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Title</label>
                        <input
                            v-model="form.title"
                            maxlength="120"
                            placeholder="e.g. New jobs near you"
                            class="w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                        />
                        <p v-if="form.errors.title" class="mt-1 text-xs text-rose-500">{{ form.errors.title }}</p>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Message</label>
                        <textarea
                            v-model="form.body"
                            rows="3"
                            maxlength="500"
                            placeholder="Write the message people will see…"
                            class="w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                        />
                        <p v-if="form.errors.body" class="mt-1 text-xs text-rose-500">{{ form.errors.body }}</p>
                    </div>

                    <AudiencePicker
                        v-model="audience"
                        :cities="cities"
                        :categories="categories"
                        :kyc-states="kycStates"
                        search-url="/admin/push-notifications/people"
                        :errors="form.errors"
                    />

                    <PushLinkField v-model="form.url" />

                    <div class="flex justify-end">
                        <button
                            type="submit"
                            :disabled="!canSubmit || form.processing"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95 disabled:opacity-50"
                        >
                            <Send class="size-4" /> {{ form.processing ? 'Sending…' : 'Send push' }}
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Add or change a template -->
        <Dialog :open="editing !== null" @update:open="(open: boolean) => { if (!open) editing = null; }">
            <DialogContent class="max-h-[92vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{{ editing === 'new' ? 'Add template' : automatic ? automatic.name : 'Edit template' }}</DialogTitle>
                    <DialogDescription>
                        {{ automatic ? `${automatic.when} Until you change it, each person reads it in the language of their app; your own wording goes out exactly as you write it.` : 'Saving a template sends nothing. Press "Use" on its row to send it.' }}
                    </DialogDescription>
                </DialogHeader>

                <form class="flex flex-col gap-4" @submit.prevent="saveTemplate">
                    <div v-if="!automatic">
                        <label class="mb-1 block text-sm font-medium" for="template-name">Name <span class="font-normal text-muted-foreground">(only admins see it)</span></label>
                        <input id="template-name" v-model="template.name" required maxlength="80" placeholder="e.g. KYC reminder" :class="input" />
                        <p v-if="template.errors.name" class="mt-1 text-xs text-rose-500">{{ template.errors.name }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium" for="template-title">Title</label>
                        <input id="template-title" v-model="template.title" required maxlength="120" :class="input" />
                        <p v-if="template.errors.title" class="mt-1 text-xs text-rose-500">{{ template.errors.title }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium" for="template-body">Message</label>
                        <textarea id="template-body" v-model="template.body" required rows="4" maxlength="500" :class="input" />
                        <p v-if="automatic?.placeholders.length" class="mt-1 text-xs text-muted-foreground">
                            Keep <code v-for="p in automatic.placeholders" :key="p" class="rounded bg-muted px-1">{{ token(p) }}</code> where the reason the admin wrote should appear.
                        </p>
                        <p v-if="template.errors.body" class="mt-1 text-xs text-rose-500">{{ template.errors.body }}</p>
                    </div>
                    <PushLinkField v-if="!automatic" v-model="template.url" />
                    <div class="flex justify-end">
                        <button type="submit" :disabled="template.processing" class="rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 disabled:opacity-50">
                            {{ template.processing ? 'Saving…' : 'Save template' }}
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
