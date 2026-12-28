<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Check, ExternalLink, RotateCw, X, ZoomIn, ZoomOut } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import PdfPreview from '@/components/PdfPreview.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useAdminAccess } from '@/composables/useAdminAccess';
import { photoText, photoTone, verdictText, verdictTone } from '@/lib/kycPhoto';
import type { PhotoCheck, PhotoVerdict } from '@/lib/kycPhoto';

export interface AccountDocuments {
    files: { key: string; label: string; url: string; number: string | null; photo_check: PhotoCheck | null; photo_verdict: PhotoVerdict | null }[];
    // Documents with no photo, in words: "Aadhaar card: only the number, no photo".
    without_file: string[];
    digilocker: { state: 'verified' | 'opened' | 'failed' | 'not_used'; text: string } | null;
    kyc: { id: number; status: 'pending' | 'verified' | 'rejected'; remarks: string | null } | null;
}

/** An account's documents, seen on the page itself: look, turn, enlarge, and settle the KYC. */
const props = defineProps<{ person: { name: string; phone: string | null; documents: AccountDocuments } | null; start: string | null }>();
const emit = defineEmits<{ close: [] }>();

const { canChange } = useAdminAccess();

const shown = ref<string | null>(null);
const file = computed(() => props.person?.documents.files.find((f) => f.key === shown.value) ?? null);
const kyc = computed(() => props.person?.documents.kyc ?? null);

const turn = ref(0);
const zoom = ref(1);
const image = ref<string | null>(null);
const pdf = ref<Blob | null>(null);
const problem = ref(false);
let asked = 0;

const forget = () => {
    if (image.value) {
        URL.revokeObjectURL(image.value);
    }
    image.value = null;
    pdf.value = null;
    problem.value = false;
    turn.value = 0;
    zoom.value = 1;
};

// Fetched rather than linked, because only the answer says whether it is a photo or a PDF.
watch(file, async (now) => {
    const ask = ++asked;
    forget();
    if (!now) {
        return;
    }
    try {
        const answer = await fetch(now.url);
        const blob = await answer.blob();
        if (ask !== asked) {
            return;
        }
        const isPdf = (await blob.slice(0, 4).text()) === '%PDF';
        if (!answer.ok || (!isPdf && !blob.type.startsWith('image/'))) {
            problem.value = true;
        } else if (isPdf) {
            pdf.value = blob;
        } else {
            image.value = URL.createObjectURL(blob);
        }
    } catch {
        problem.value = ask === asked;
    }
});

const rejecting = ref(false);
const reason = ref('');
const saving = ref(false);

watch(
    () => [props.person, props.start] as const,
    () => {
        shown.value = props.person ? props.start : null;
        rejecting.value = false;
        reason.value = '';
    },
);

const settle = (action: 'approve' | 'reject') => {
    if (!kyc.value) {
        return;
    }
    router.post(`/admin/kyc/${kyc.value.id}/${action}`, action === 'reject' ? { remarks: reason.value.trim() } : {}, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => (saving.value = true),
        onSuccess: () => emit('close'),
        onFinish: () => (saving.value = false),
    });
};

const statusTone = { verified: 'text-emerald-700 dark:text-emerald-300', pending: 'text-amber-700 dark:text-amber-300', rejected: 'text-rose-600 dark:text-rose-300' };
const tool = 'inline-flex size-9 items-center justify-center rounded-lg border bg-card transition hover:bg-muted disabled:opacity-40';
</script>

<template>
    <Dialog :open="person !== null" @update:open="(open: boolean) => !open && emit('close')">
        <DialogContent v-if="person" class="flex max-h-[94vh] flex-col gap-3 overflow-y-auto sm:max-w-4xl">
            <DialogHeader>
                <DialogTitle>{{ person.name }}</DialogTitle>
                <DialogDescription>
                    {{ person.phone ? `+91 ${person.phone}` : 'Documents' }}
                    <template v-if="kyc"> · KYC <span class="font-semibold" :class="statusTone[kyc.status]">{{ kyc.status }}</span></template>
                </DialogDescription>
            </DialogHeader>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-for="f in person.documents.files"
                    :key="f.key"
                    type="button"
                    class="rounded-lg px-3 py-1.5 text-sm font-medium transition"
                    :class="shown === f.key ? 'bg-foreground text-background' : 'border bg-card hover:bg-muted'"
                    @click="shown = f.key"
                >
                    {{ f.label }}
                </button>
                <div v-if="file" class="ml-auto flex gap-1.5">
                    <template v-if="image">
                        <button type="button" :class="tool" title="Smaller" aria-label="Smaller" :disabled="zoom <= 1" @click="zoom -= 0.5"><ZoomOut class="size-4" /></button>
                        <button type="button" :class="tool" title="Bigger" aria-label="Bigger" :disabled="zoom >= 4" @click="zoom += 0.5"><ZoomIn class="size-4" /></button>
                        <button type="button" :class="tool" title="Turn" aria-label="Turn" @click="turn = (turn + 90) % 360"><RotateCw class="size-4" /></button>
                    </template>
                    <a :href="file.url" target="_blank" rel="noopener" :class="tool" title="Open in a new tab" aria-label="Open in a new tab"><ExternalLink class="size-4" /></a>
                </div>
            </div>

            <!-- Always there, so the buttons below stay put from one document to the next. -->
            <div class="flex min-h-6 flex-wrap items-center gap-3 text-sm">
                <span v-if="file?.number">Number given: <span class="font-mono font-semibold">{{ file.number }}</span></span>
                <span v-if="file?.photo_check" class="rounded-lg px-2 py-1 text-xs font-medium" :class="photoTone(file.photo_check)">{{ photoText[file.photo_check] }}</span>
                <span v-if="file?.photo_verdict" class="rounded-lg px-2 py-1 text-xs font-medium" :class="verdictTone(file.photo_verdict)">{{ verdictText[file.photo_verdict] }}</span>
                <span
                    v-if="person.documents.digilocker && file?.key !== 'resume'"
                    class="rounded-lg px-2 py-1 text-xs font-medium"
                    :class="person.documents.digilocker.state === 'verified' ? 'bg-emerald-500/10 text-emerald-800 dark:text-emerald-300' : 'bg-amber-500/10 text-amber-800 dark:text-amber-300'"
                    >{{ person.documents.digilocker.text }}</span
                >
            </div>

            <div class="h-[56vh] min-h-64 shrink-0 overflow-auto rounded-lg bg-muted">
                <div v-if="image" class="flex items-center justify-center" :style="{ width: `${zoom * 100}%`, height: `${zoom * 100}%` }">
                    <!-- Sideways, the photo's width has to fit the box's height, so it is drawn in a square. -->
                    <img :src="image" :alt="`${file?.label} of ${person.name}`" class="max-h-full max-w-full object-contain transition-transform" :style="{ transform: `rotate(${turn}deg)${turn % 180 ? ' scale(0.6)' : ''}` }" />
                </div>
                <PdfPreview v-else-if="pdf" :src="pdf" class="p-3" />
                <p v-else class="flex h-full items-center justify-center text-sm text-muted-foreground">{{ problem ? 'This file could not be opened.' : 'Opening…' }}</p>
            </div>

            <ul v-if="person.documents.without_file.length" class="text-sm text-muted-foreground">
                <li v-for="line in person.documents.without_file" :key="line">{{ line }}</li>
            </ul>
            <p v-if="kyc?.remarks" class="text-sm text-muted-foreground">Remarks: {{ kyc.remarks }}</p>

            <div v-if="kyc && canChange('kyc')" class="border-t pt-3">
                <form v-if="rejecting" class="flex flex-wrap gap-2" @submit.prevent="settle('reject')">
                    <input v-model="reason" required maxlength="500" autofocus aria-label="Reason for rejection" placeholder="Reason, which the person will see. Example: The photo is not clear" class="min-w-0 flex-1 basis-64 rounded-lg border bg-card px-3 py-2 text-sm" />
                    <button type="button" class="rounded-lg border px-3 py-2 text-sm font-medium hover:bg-muted" @click="rejecting = false">Back</button>
                    <button :disabled="saving || !reason.trim()" class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">Reject KYC</button>
                </form>
                <div v-else class="flex justify-end gap-2">
                    <button type="button" :disabled="kyc.status === 'rejected'" class="inline-flex items-center gap-1.5 rounded-lg border border-rose-500/40 px-4 py-2 text-sm font-semibold text-rose-600 transition hover:bg-rose-500/10 disabled:opacity-40 dark:text-rose-300" @click="rejecting = true"><X class="size-4" /> Reject KYC</button>
                    <button type="button" :disabled="saving || kyc.status === 'verified'" class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-700 disabled:opacity-40" @click="settle('approve')"><Check class="size-4" /> Approve KYC</button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
