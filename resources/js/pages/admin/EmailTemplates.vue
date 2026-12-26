<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Check, Eye, Mail, Pencil, Plus, Send, Trash2 } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import AudiencePicker from '@/components/AudiencePicker.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useAdminAccess } from '@/composables/useAdminAccess';
import { everyone, isChosen } from '@/lib/audience';
import type { Audience } from '@/lib/audience';

interface Template {
    id: number;
    key: string;
    name: string;
    description: string | null;
    subject: string;
    body_html: string;
    placeholders: string[] | null;
    is_active: boolean;
    // Added by an admin and sent by hand. The system sends the others by itself.
    is_custom: boolean;
    last_sent_at: string | null;
    last_sent_count: number | null;
}

defineProps<{
    templates: Template[];
    cities: { worker: string[]; employer: string[] };
    categories: string[];
    kycStates: Record<string, string>;
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Email Templates', href: '/admin/email-templates' }] } });

const { canManage } = useAdminAccess();

// --- Add or change a template ---
// A new one starts with the same button the system's emails have, so only the words need changing.
const starter = `<p>Hi {{ name }},</p>
<p>Write your message here.</p>
<p style="margin-top:24px;">
  <a href="{{ action_url }}" style="display:inline-block;background:#bf3a16;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:10px;font-weight:600;">Open {{ app_name }}</a>
</p>`;
const blank = { name: '', description: '', subject: '', body_html: starter, is_active: true };

const editing = ref<Template | 'new' | null>(null);
const saved = computed(() => (editing.value === 'new' ? null : editing.value));
const form = useForm({ ...blank });

const openEdit = (t: Template | 'new') => {
    form.defaults(t === 'new' ? { ...blank } : { name: t.name, description: t.description ?? '', subject: t.subject, body_html: t.body_html, is_active: t.is_active });
    form.reset();
    form.clearErrors();
    previewing.value = false;
    editing.value = t;
};

const save = () => {
    const done = { preserveScroll: true, onSuccess: () => (editing.value = null) };

    if (editing.value === 'new') {
        form.post('/admin/email-templates', done);
    } else if (editing.value) {
        form.patch(`/admin/email-templates/${editing.value.id}`, done);
    }
};

const remove = (t: Template) => {
    if (window.confirm(`Delete the template "${t.name}"? Emails already sent are not affected.`)) {
        router.delete(`/admin/email-templates/${t.id}`, { preserveScroll: true });
    }
};

const token = (name: string) => `{{ ${name} }}`;
const placeholders = computed(() => (editing.value === 'new' ? ['name', 'app_name', 'action_url'] : (editing.value?.placeholders ?? [])));

// A placeholder goes in where the cursor is.
const bodyBox = ref<HTMLTextAreaElement | null>(null);
const insert = async (name: string) => {
    const box = bodyBox.value;
    const from = box?.selectionStart ?? form.body_html.length;
    const to = box?.selectionEnd ?? from;
    form.body_html = form.body_html.slice(0, from) + token(name) + form.body_html.slice(to);
    await nextTick();
    box?.focus();
    box?.setSelectionRange(from + token(name).length, from + token(name).length);
};

// How the message will look, with example values. It shows in a sandboxed frame: nothing in it can run.
const previewing = ref(false);
const examples: Record<string, string> = {
    name: 'Ramesh Kumar',
    worker_name: 'Ramesh Kumar',
    employer_name: 'Sharma Furniture',
    job_title: 'Carpenter',
    job_location: 'Jaipur, Rajasthan',
    reason: 'The photo of the PAN card is not clear.',
    interview_at: 'Monday, 28 Dec 2026, 11:00 AM',
    app_name: 'Super Karigar',
    action_url: '#',
};
const preview = computed(() => {
    const html = /<[a-z!/]/i.test(form.body_html) ? form.body_html : form.body_html.replace(/\n/g, '<br>');
    const filled = html.replace(/\{\{\s*(\w+)\s*\}\}/g, (_, name: string) => examples[name] ?? `[${name}]`);

    return `<div style="font-family:-apple-system,'Segoe UI',Roboto,Arial,sans-serif;font-size:15px;line-height:1.6;color:#334155;">${filled}</div>`;
});

// --- Test email ---
const testEmail = ref('');
const sendTest = () => {
    if (saved.value && testEmail.value && !form.isDirty) {
        router.post(`/admin/email-templates/${saved.value.id}/test`, { email: testEmail.value }, { preserveScroll: true, preserveState: true });
    }
};

// --- Send one to people ---
const sending = ref<Template | null>(null);
const audience = ref<Audience>(everyone());
const reach = ref<{ people: number; with_email: number } | null>(null);
const sendErrors = ref<Record<string, string>>({});
const busy = ref(false);

const openSend = (t: Template) => {
    audience.value = everyone();
    sendErrors.value = {};
    sending.value = t;
};

let timer: ReturnType<typeof setTimeout> | undefined;
let asked = 0;
watch(
    [audience, sending],
    () => {
        clearTimeout(timer);
        reach.value = null;
        const mine = ++asked;

        if (!sending.value || !isChosen(audience.value)) {
            return;
        }

        timer = setTimeout(async () => {
            const params = Object.fromEntries(Object.entries(audience.value).filter(([, v]) => v !== '' && v !== null)) as Record<string, string>;
            const res = await fetch(`/admin/email-templates/recipients?${new URLSearchParams(params)}`, { headers: { Accept: 'application/json' } });

            // Only the newest choice counts, however late an older answer arrives.
            if (res.ok && mine === asked) {
                reach.value = await res.json();
            }
        }, 250);
    },
    { deep: true },
);

const send = () => {
    if (!sending.value) {
        return;
    }

    router.post(
        `/admin/email-templates/${sending.value.id}/send`,
        { ...audience.value },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onSuccess: () => (sending.value = null),
            onError: (errors) => (sendErrors.value = errors as Record<string, string>),
            onFinish: () => (busy.value = false),
        },
    );
};

const input = 'w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40';
const rowButton = 'inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-medium whitespace-nowrap transition hover:bg-muted';
</script>

<template>
    <Head title="Email Templates" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader
            :icon="Mail"
            title="Email Templates"
            description="The wording of the emails the system sends by itself, and your own emails to send to karigars or employers."
            :count="templates.length"
        >
            <template #action>
                <button
                    v-if="canManage"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white transition hover:opacity-90"
                    @click="openEdit('new')"
                >
                    <Plus class="size-4" /> Add template
                </button>
            </template>
        </PageHeader>

        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/40 text-xs tracking-wide text-muted-foreground uppercase">
                        <tr>
                            <th class="px-4 py-3 font-medium">Email</th>
                            <th class="px-4 py-3 font-medium">Subject</th>
                            <th class="px-4 py-3 font-medium">Sent</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 text-right font-medium">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="t in templates" :key="t.id" class="align-middle transition hover:bg-muted/30">
                            <td class="px-4 py-3">
                                <div class="font-medium">{{ t.name }}</div>
                                <p v-if="t.description" class="mt-0.5 max-w-md text-xs text-muted-foreground">{{ t.description }}</p>
                                <code v-if="!t.is_custom" class="text-[11px] text-muted-foreground">{{ t.key }}</code>
                            </td>
                            <td class="px-4 py-3">
                                <div class="max-w-xs truncate text-muted-foreground" :title="t.subject">{{ t.subject }}</div>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <template v-if="t.is_custom">
                                    <div class="font-medium">By hand</div>
                                    <div class="text-muted-foreground">
                                        {{ t.last_sent_at ? `${t.last_sent_at} to ${t.last_sent_count} ${t.last_sent_count === 1 ? 'person' : 'people'}` : 'Not sent yet' }}
                                    </div>
                                </template>
                                <span v-else class="text-muted-foreground">By the system</span>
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
                                <div v-if="canManage" class="flex justify-end gap-1.5">
                                    <button v-if="t.is_custom" type="button" :class="rowButton" @click="openSend(t)"><Send class="size-3.5" /> Send</button>
                                    <button type="button" :class="rowButton" @click="openEdit(t)"><Pencil class="size-3.5" /> Edit</button>
                                    <button v-if="t.is_custom" type="button" :class="rowButton" class="text-rose-600 dark:text-rose-400" :aria-label="`Delete ${t.name}`" @click="remove(t)">
                                        <Trash2 class="size-3.5" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="templates.length === 0">
                            <td colspan="5" class="px-5 py-12 text-center text-muted-foreground">No email templates yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Add or change a template -->
        <Dialog :open="editing !== null" @update:open="(open: boolean) => { if (!open) editing = null; }">
            <DialogContent class="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ saved ? saved.name : 'Add template' }}</DialogTitle>
                    <DialogDescription>
                        {{ saved && !saved.is_custom ? (saved.description ?? saved.key) : 'Saving a template sends nothing. Press "Send" on its row to choose who gets it.' }}
                    </DialogDescription>
                </DialogHeader>

                <form class="flex flex-col gap-4" @submit.prevent="save">
                    <div v-if="saved" class="flex items-center justify-between gap-3">
                        <span class="text-sm text-muted-foreground">{{ form.is_active ? (saved.is_custom ? 'This email can be sent' : 'This email is sent') : 'This email is paused and not sent' }}</span>
                        <button type="button" :class="rowButton" @click="form.is_active = !form.is_active">{{ form.is_active ? 'Pause' : 'Activate' }}</button>
                    </div>

                    <template v-if="!saved || saved.is_custom">
                        <div>
                            <label class="mb-1 block text-sm font-medium" for="email-name">Name <span class="font-normal text-muted-foreground">(only admins see it)</span></label>
                            <input id="email-name" v-model="form.name" required maxlength="80" placeholder="e.g. Diwali offer for employers" :class="input" />
                            <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600">{{ form.errors.name }}</p>
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium" for="email-note">What it is for <span class="font-normal text-muted-foreground">(optional)</span></label>
                            <input id="email-note" v-model="form.description" maxlength="255" :class="input" />
                            <p v-if="form.errors.description" class="mt-1 text-xs text-rose-600">{{ form.errors.description }}</p>
                        </div>
                    </template>

                    <div>
                        <label class="mb-1 block text-sm font-medium" for="email-subject">Subject</label>
                        <input id="email-subject" v-model="form.subject" required maxlength="255" :class="input" />
                        <p v-if="form.errors.subject" class="mt-1 text-xs text-rose-600">{{ form.errors.subject }}</p>
                    </div>

                    <div>
                        <div class="mb-1 flex items-center justify-between gap-3">
                            <label class="text-sm font-medium" for="email-body">Message <span class="font-normal text-muted-foreground">(plain text or HTML)</span></label>
                            <button type="button" class="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline" :aria-pressed="previewing" @click="previewing = !previewing">
                                <Eye class="size-3.5" /> {{ previewing ? 'Hide preview' : 'Preview' }}
                            </button>
                        </div>
                        <textarea
                            id="email-body"
                            ref="bodyBox"
                            v-model="form.body_html"
                            required
                            rows="10"
                            class="w-full rounded-xl border bg-background px-4 py-2.5 font-mono text-xs leading-relaxed focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                        ></textarea>
                        <p v-if="form.errors.body_html" class="mt-1 text-xs text-rose-600">{{ form.errors.body_html }}</p>
                    </div>

                    <div v-if="placeholders.length">
                        <p class="mb-1.5 text-xs font-medium text-muted-foreground">These are filled in for each person (click to insert):</p>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="p in placeholders"
                                :key="p"
                                type="button"
                                class="rounded-full bg-muted px-2.5 py-1 font-mono text-[11px] text-foreground transition hover:bg-orange-500/10 hover:text-orange-600"
                                @click="insert(p)"
                            >
                                {{ token(p) }}
                            </button>
                        </div>
                    </div>

                    <div v-if="previewing">
                        <p class="mb-1.5 text-xs font-medium text-muted-foreground">Preview with example values. The logo and the company details are added around it.</p>
                        <iframe title="Email preview" sandbox="" :srcdoc="preview" class="h-72 w-full rounded-xl border bg-white"></iframe>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                        <div v-if="saved" class="flex flex-wrap items-center gap-2">
                            <!-- Enter here sends the test; it does not save the template. -->
                            <input
                                v-model="testEmail"
                                type="email"
                                placeholder="you@example.com"
                                aria-label="Test email address"
                                class="w-48 rounded-lg border bg-background px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-orange-500/40"
                                @keydown.enter.prevent="sendTest"
                            />
                            <button type="button" :class="rowButton" class="disabled:opacity-50" :disabled="form.isDirty || !testEmail" @click="sendTest"><Send class="size-3.5" /> Send test</button>
                            <span v-if="form.isDirty" class="text-xs text-amber-600">Save first to send a test of these changes.</span>
                        </div>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="ml-auto inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95 disabled:opacity-60"
                        >
                            <Check class="size-4" /> {{ saved ? 'Save changes' : 'Add template' }}
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Send one to people -->
        <Dialog :open="sending !== null" @update:open="(open: boolean) => { if (!open) sending = null; }">
            <DialogContent class="max-h-[92vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Send “{{ sending?.name }}”</DialogTitle>
                    <DialogDescription>Each person gets their own email. Suspended accounts and people without an email address are left out.</DialogDescription>
                </DialogHeader>

                <AudiencePicker
                    v-model="audience"
                    :cities="cities"
                    :categories="categories"
                    :kyc-states="kycStates"
                    search-url="/admin/email-templates/people"
                    :errors="sendErrors"
                />

                <div class="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                    <p class="text-sm text-muted-foreground" aria-live="polite">
                        <template v-if="reach">
                            {{ reach.people.toLocaleString('en-IN') }} {{ reach.people === 1 ? 'person' : 'people' }} in this choice,
                            <span class="font-medium text-foreground">{{ reach.with_email.toLocaleString('en-IN') }} with an email address</span>.
                        </template>
                        <template v-else>{{ isChosen(audience) ? 'Counting…' : 'Choose who gets it.' }}</template>
                    </p>
                    <button
                        type="button"
                        :disabled="busy || !reach?.with_email"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 disabled:opacity-50"
                        @click="send"
                    >
                        <Send class="size-4" />
                        {{ busy ? 'Sending…' : reach?.with_email ? `Send to ${reach.with_email.toLocaleString('en-IN')} ${reach.with_email === 1 ? 'person' : 'people'}` : 'Send' }}
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
