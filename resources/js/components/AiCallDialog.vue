<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { adminDateTime } from '@/lib/adminDate';
import { failureLabel, minutes, outcomeLabel, responseLook, sourceText, statusLabel } from '@/lib/kycCall';
import type { CallRow } from '@/lib/kycCall';

/** Every KYC call to one account: the audio, the answer, the problems and what was said. */
const props = defineProps<{ person: { id: number; name: string } }>();
const emit = defineEmits<{ close: [] }>();

const calls = ref<CallRow[] | null>(null);
const failed = ref(false);

const load = async () => {
    failed.value = false;

    try {
        const res = await fetch(`/admin/verification-calls/${props.person.id}/history`, { headers: { Accept: 'application/json' } });

        if (!res.ok) {
            throw new Error(String(res.status));
        }

        calls.value = (await res.json()).calls;
    } catch {
        failed.value = true;
    }
};

onMounted(load);

const date = (iso: string | null) => adminDateTime(iso, '');
</script>

<template>
    <Dialog :open="true" @update:open="(value: boolean) => { if (!value) emit('close'); }">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>AI calls to {{ person.name }}</DialogTitle>
                <DialogDescription>Calls that explain how to finish KYC, newest first.</DialogDescription>
            </DialogHeader>

            <div v-if="failed" class="py-8 text-center text-sm">
                <p class="text-muted-foreground">The calls could not be loaded.</p>
                <button type="button" class="mt-3 rounded-lg border px-4 py-2 font-medium transition hover:bg-muted" @click="load">Try again</button>
            </div>
            <div v-else-if="calls === null" class="flex justify-center py-10"><Spinner class="size-5" /></div>
            <p v-else-if="calls.length === 0" class="py-8 text-center text-sm text-muted-foreground">No call yet.</p>

            <ul v-else class="min-w-0 space-y-4">
                <li v-for="c in calls" :key="c.id" class="min-w-0 rounded-xl border p-4">
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="text-sm font-semibold">{{ statusLabel[c.status] ?? c.status }}</span>
                        <span v-if="c.response" class="rounded-full px-2 py-0.5 font-semibold ring-1" :class="responseLook[c.response].class">{{ responseLook[c.response].label }}</span>
                        <span v-if="c.outcome" class="rounded-full bg-muted px-2 py-0.5 text-muted-foreground ring-1 ring-border">{{ outcomeLabel[c.outcome] ?? c.outcome }}</span>
                        <span v-if="c.duration_seconds" class="text-muted-foreground">talked {{ minutes(c.duration_seconds) }}</span>
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ c.status === 'scheduled' ? 'Goes' : c.started_at ? 'Rang' : 'Booked for' }} {{ date(c.started_at ?? c.scheduled_at) }} · {{ sourceText(c) }}
                    </p>

                    <audio v-if="c.recording_url" :src="c.recording_url" controls preload="none" class="mt-3 h-10 w-full" :aria-label="`Recording of the call with ${person.name}`" />
                    <p v-else-if="c.status === 'completed'" class="mt-3 text-xs text-muted-foreground">No audio was saved for this call.</p>

                    <p v-if="c.failure_reason" class="mt-3 text-sm text-muted-foreground">Why: {{ failureLabel[c.failure_reason] ?? c.failure_reason.replaceAll('_', ' ') }}</p>
                    <template v-if="c.summary">
                        <h3 class="mt-3 text-xs font-semibold text-muted-foreground">What happened</h3>
                        <p class="mt-1 text-sm">{{ c.summary }}</p>
                    </template>
                    <template v-if="c.problems.length">
                        <h3 class="mt-3 text-xs font-semibold text-muted-foreground">What stops them</h3>
                        <p class="mt-1 text-sm">{{ c.problems.join(', ') }}</p>
                    </template>
                    <template v-if="c.transcript">
                        <h3 class="mt-3 text-xs font-semibold text-muted-foreground">Conversation</h3>
                        <pre class="mt-1 max-h-72 overflow-auto rounded-lg bg-muted p-3 font-sans text-sm break-words whitespace-pre-wrap">{{ c.transcript.replace(/^assistant: /gm, 'AI: ').replace(/^user: /gm, `${person.name}: `) }}</pre>
                    </template>
                </li>
            </ul>
        </DialogContent>
    </Dialog>
</template>
