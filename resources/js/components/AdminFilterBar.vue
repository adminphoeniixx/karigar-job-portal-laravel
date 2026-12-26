<script setup lang="ts">
import { ChevronDown, SlidersHorizontal, X } from '@lucide/vue';
import { ref } from 'vue';

// The filter box above an admin list: the everyday filters in one row (default slot), and
// one for every other field behind "More filters" (`more` slot).
const props = defineProps<{
    // How many filters are in use, in all and behind the button.
    active: number;
    more?: number;
}>();
defineEmits<{ clear: [] }>();

// A link with one of the hidden filters in it opens with them showing.
const open = ref((props.more ?? 0) > 0);
</script>

<template>
    <div class="rounded-2xl border bg-card p-3 shadow-sm">
        <div class="flex flex-wrap items-center gap-2">
            <slot />
            <button
                v-if="$slots.more"
                type="button"
                class="inline-flex h-9 items-center gap-1.5 rounded-xl border px-3 text-sm font-medium transition hover:bg-muted"
                :class="more ? 'border-orange-500 text-orange-700 dark:text-orange-300' : ''"
                :aria-expanded="open"
                @click="open = !open"
            >
                <SlidersHorizontal class="size-4" /> More filters
                <span v-if="more" class="rounded-full bg-orange-500/15 px-1.5 text-xs font-semibold tabular-nums">{{ more }}</span>
                <ChevronDown class="size-4 transition-transform" :class="{ 'rotate-180': open }" />
            </button>
            <button v-if="active" type="button" class="inline-flex h-9 items-center gap-1 rounded-xl border px-3 text-sm text-muted-foreground transition hover:bg-muted" @click="$emit('clear')">
                <X class="size-4" /> Clear
            </button>
        </div>
        <div v-if="$slots.more && open" class="mt-3 grid grid-cols-2 gap-3 border-t pt-3 md:grid-cols-3 xl:grid-cols-4">
            <slot name="more" />
        </div>
    </div>
</template>
