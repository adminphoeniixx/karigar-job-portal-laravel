<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Check, Mail, Pencil, Send, X } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';

interface Template {
    id: number;
    key: string;
    name: string;
    description: string | null;
    subject: string;
    body_html: string;
    placeholders: string[] | null;
    is_active: boolean;
}

const props = defineProps<{ templates: Template[] }>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Email Templates', href: '/admin/email-templates' }] } });

// A local editable copy per template, keyed by id.
const drafts = reactive<Record<number, { subject: string; body_html: string; is_active: boolean }>>(
    Object.fromEntries(
        props.templates.map((t) => [t.id, { subject: t.subject, body_html: t.body_html, is_active: t.is_active }]),
    ),
);

// The list shows every template; one edit form opens at a time, in a dialog.
const selectedId = ref<number | null>(null);
const selectedRows = computed<Template[]>(() => props.templates.filter((t) => t.id === selectedId.value));

const saving = ref<number | null>(null);
const testEmail = reactive<Record<number, string>>({});

// Opening a template starts from its saved text, so an edit that was closed unsaved does not linger.
const errors = reactive<Record<number, Record<string, string>>>({});
const openEdit = (t: Template) => {
    drafts[t.id] = { subject: t.subject, body_html: t.body_html, is_active: t.is_active };
    errors[t.id] = {};
    selectedId.value = t.id;
};

// True once the draft differs from the saved template. A test email goes out from the saved text.
const dirty = (t: Template) =>
    drafts[t.id].subject !== t.subject || drafts[t.id].body_html !== t.body_html || drafts[t.id].is_active !== t.is_active;

const save = (t: Template) => {
    saving.value = t.id;
    router.patch(`/admin/email-templates/${t.id}`, drafts[t.id], {
        preserveScroll: true,
        onStart: () => (errors[t.id] = {}),
        onError: (e) => (errors[t.id] = e as Record<string, string>),
        onSuccess: () => (selectedId.value = null),
        onFinish: () => (saving.value = null),
    });
};

const sendTest = (t: Template) => {
    if (!testEmail[t.id] || dirty(t)) return;
    router.post(`/admin/email-templates/${t.id}/test`, { email: testEmail[t.id] }, { preserveScroll: true });
};

const token = (ph: string) => `{{ ${ph} }}`;

const insertPlaceholder = (t: Template, ph: string) => {
    drafts[t.id].body_html += token(ph);
};
</script>

<template>
    <Head title="Email Templates" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader
            :icon="Mail"
            title="Email Templates"
            description="Edit the wording of automated emails. Placeholder tokens get replaced with real values when the email is sent."
        />

        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/40 text-xs tracking-wide text-muted-foreground uppercase">
                        <tr>
                            <th class="px-4 py-3 font-medium">Email</th>
                            <th class="px-4 py-3 font-medium">Subject</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 text-right font-medium">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="t in templates" :key="t.id" class="align-middle transition hover:bg-muted/30">
                            <td class="px-4 py-3">
                                <div class="font-medium">{{ t.name }}</div>
                                <p v-if="t.description" class="mt-0.5 max-w-md text-xs text-muted-foreground">{{ t.description }}</p>
                                <code class="text-[11px] text-muted-foreground">{{ t.key }}</code>
                            </td>
                            <td class="px-4 py-3">
                                <div class="max-w-sm truncate text-muted-foreground">{{ t.subject }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset"
                                    :class="t.is_active ? 'bg-orange-500/10 text-orange-600 ring-orange-500/20 dark:text-orange-300' : 'bg-muted text-muted-foreground ring-border'"
                                >
                                    {{ t.is_active ? 'Active' : 'Paused' }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end">
                                    <button
                                        class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-medium transition hover:bg-muted"
                                        @click="openEdit(t)"
                                    >
                                        <Pencil class="size-3.5" /> Edit
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="templates.length === 0">
                            <td colspan="4" class="px-5 py-12 text-center text-muted-foreground">No email templates yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- One template's edit form, opened from its row. -->
        <Dialog :open="selectedRows.length > 0" @update:open="(open: boolean) => { if (!open) selectedId = null; }">
            <template v-for="t in selectedRows" :key="t.id">
                <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{{ t.name }}</DialogTitle>
                        <DialogDescription>{{ t.description ?? t.key }}</DialogDescription>
                    </DialogHeader>

                    <div class="flex flex-col gap-4">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm text-muted-foreground">{{ drafts[t.id].is_active ? 'This email is sent' : 'This email is paused and not sent' }}</span>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-medium transition"
                                :class="drafts[t.id].is_active ? 'text-muted-foreground hover:bg-muted' : 'text-orange-600 hover:bg-orange-500/10'"
                                @click="drafts[t.id].is_active = !drafts[t.id].is_active"
                            >
                                <component :is="drafts[t.id].is_active ? X : Check" class="size-3.5" />
                                {{ drafts[t.id].is_active ? 'Pause' : 'Activate' }}
                            </button>
                        </div>

                        <!-- Subject -->
                        <div>
                            <label class="mb-1 block text-sm font-medium">Subject</label>
                            <input
                                v-model="drafts[t.id].subject"
                                class="w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                            />
                            <p v-if="errors[t.id]?.subject" class="mt-1 text-xs text-rose-600">{{ errors[t.id].subject }}</p>
                        </div>

                        <!-- Body -->
                        <div>
                            <label class="mb-1 block text-sm font-medium">Body (HTML)</label>
                            <textarea
                                v-model="drafts[t.id].body_html"
                                rows="10"
                                class="w-full rounded-xl border bg-background px-4 py-2.5 font-mono text-xs leading-relaxed focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                            ></textarea>
                            <p v-if="errors[t.id]?.body_html" class="mt-1 text-xs text-rose-600">{{ errors[t.id].body_html }}</p>
                        </div>

                        <!-- Placeholders -->
                        <div v-if="t.placeholders?.length">
                            <p class="mb-1.5 text-xs font-medium text-muted-foreground">Available placeholders (click to insert):</p>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="ph in t.placeholders"
                                    :key="ph"
                                    type="button"
                                    class="rounded-full bg-muted px-2.5 py-1 font-mono text-[11px] text-foreground transition hover:bg-orange-500/10 hover:text-orange-600"
                                    @click="insertPlaceholder(t, ph)"
                                >
                                    {{ token(ph) }}
                                </button>
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                            <div class="flex items-center gap-2">
                                <input
                                    v-model="testEmail[t.id]"
                                    type="email"
                                    placeholder="you@example.com"
                                    class="w-48 rounded-lg border bg-background px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                                />
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-2 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground disabled:opacity-50"
                                    :disabled="dirty(t) || !testEmail[t.id]"
                                    @click="sendTest(t)"
                                >
                                    <Send class="size-3.5" /> Send test
                                </button>
                                <span v-if="dirty(t)" class="text-xs text-amber-600">Save first to send a test of these changes.</span>
                            </div>
                            <button
                                type="button"
                                :disabled="saving === t.id"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95 disabled:opacity-60"
                                @click="save(t)"
                            >
                                <Check class="size-4" /> Save changes
                            </button>
                        </div>
                    </div>
                </DialogContent>
            </template>
        </Dialog>
    </div>
</template>
