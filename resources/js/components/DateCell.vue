<script setup lang="ts">
import { computed } from 'vue';

// A date and time from the server ("26 Dec 2026, 04:13 AM") on two lines, so a table
// with many columns still fits the screen.
const props = defineProps<{ value: string | null | undefined }>();

const parts = computed(() => (props.value ?? '').split(', '));
</script>

<template>
    <span v-if="value" class="inline-block whitespace-nowrap">
        {{ parts[0] }}<span v-if="parts[1]" class="block text-xs text-muted-foreground">{{ parts[1] }}</span>
    </span>
    <span v-else>—</span>
</template>
