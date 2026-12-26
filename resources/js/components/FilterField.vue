<script setup lang="ts">
// A label over one box or select in the "More filters" part of an admin list.
defineProps<{ label: string }>();
</script>

<template>
    <label class="flex min-w-0 flex-col gap-1 text-xs font-medium text-muted-foreground">
        {{ label }}
        <slot />
    </label>
</template>
