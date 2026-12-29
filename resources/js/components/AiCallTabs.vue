<script setup lang="ts">
// Above the Karigars and Employers lists: how the AI's KYC calls went, with how many
// people each. One press shows those people, the latest call first.
const model = defineModel<string>();
defineProps<{ counts: Record<string, number> }>();

const tabs: { key: string; label: string; hint: string; dot?: string }[] = [
    { key: '', label: 'Everyone', hint: 'With or without a call' },
    { key: 'positive', label: 'Positive', hint: 'Agreed to finish KYC, or did it on the call', dot: 'bg-emerald-500' },
    { key: 'neutral', label: 'Neutral', hint: 'Needs help, was busy or not sure', dot: 'bg-amber-500' },
    { key: 'negative', label: 'Negative', hint: 'Refused, or does not trust it', dot: 'bg-rose-500' },
    { key: 'answered', label: 'All picked up', hint: 'Talked to the AI' },
    { key: 'missed', label: 'Not picked up', hint: 'No answer or busy' },
    { key: 'failed', label: 'Could not be placed', hint: 'The call did not go through' },
    { key: 'booked', label: 'Call booked', hint: 'Still to be called' },
    { key: 'not_called', label: 'Not called yet', hint: 'KYC not done, and nobody has called them so far' },
];
</script>

<template>
    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="AI call result">
        <span class="text-sm font-medium">AI call:</span>
        <template v-for="t in tabs" :key="t.key">
            <button
                v-if="t.key in counts"
                type="button"
                :title="t.hint"
                :aria-pressed="(model ?? '') === t.key"
                class="inline-flex h-9 items-center gap-1.5 rounded-xl border px-3 text-sm font-medium transition"
                :class="(model ?? '') === t.key ? 'border-foreground bg-foreground text-background' : 'bg-card hover:bg-muted'"
                @click="model = t.key"
            >
                <span v-if="t.dot" class="size-2 rounded-full" :class="t.dot" />
                {{ t.label }}
                <span class="tabular-nums opacity-70">{{ counts[t.key] }}</span>
            </button>
        </template>
    </div>
</template>
