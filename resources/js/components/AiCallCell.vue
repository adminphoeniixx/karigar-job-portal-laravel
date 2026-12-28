<script lang="ts">
export interface AiCall {
    label: string;
    tone: string;
    at: string | null;
    next: string | null;
    why: string | null;
    response: 'positive' | 'neutral' | 'negative' | null;
    outcome: string | null;
    seconds: number | null;
    audio: boolean;
    open: boolean;
}
</script>

<script setup lang="ts">
// The "AI call" column of the Karigars and Employers lists: whether the AI rang about
// KYC, how that went, and when the next call goes. Pressed, it opens the calls themselves.
import { Volume2 } from '@lucide/vue';
import { ref } from 'vue';
import AiCallDialog from '@/components/AiCallDialog.vue';
import { minutes, outcomeLabel, responseLook } from '@/lib/kycCall';

defineProps<{ call: AiCall; person: { id: number; name: string } }>();

const open = ref(false);

const tones: Record<string, string> = {
    emerald: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    sky: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
    amber: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
    rose: 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
    muted: 'bg-muted text-muted-foreground',
};
</script>

<template>
    <div class="min-w-32" :title="call.why ?? undefined">
        <div class="flex flex-wrap items-center gap-1">
            <span class="rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap" :class="tones[call.tone] ?? tones.muted">{{ call.label }}</span>
            <span v-if="call.response" class="rounded-full px-2 py-0.5 text-xs font-semibold ring-1" :class="responseLook[call.response].class">{{ responseLook[call.response].label }}</span>
        </div>
        <div v-if="call.outcome" class="mt-1 text-xs font-medium">{{ outcomeLabel[call.outcome] ?? call.outcome }}</div>
        <div v-if="call.at" class="mt-0.5 text-xs text-muted-foreground"><span v-for="part in call.at.split(', ')" :key="part" class="block whitespace-nowrap">{{ part }}</span></div>
        <button
            v-if="call.open"
            type="button"
            class="mt-1 inline-flex items-center gap-1.5 rounded-lg border px-2 py-1 text-xs font-medium whitespace-nowrap transition hover:border-primary hover:text-primary"
            @click="open = true"
        >
            <Volume2 v-if="call.audio" class="size-3.5" />
            {{ call.audio ? 'Audio and details' : 'Details' }}<template v-if="call.seconds"> · {{ minutes(call.seconds) }}</template>
        </button>
        <div v-if="call.next" class="mt-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-300">{{ call.next }}</div>

        <AiCallDialog v-if="open" :person="person" @close="open = false" />
    </div>
</template>
