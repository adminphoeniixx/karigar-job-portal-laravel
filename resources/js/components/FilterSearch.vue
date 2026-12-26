<script setup lang="ts">
import { Search } from '@lucide/vue';

// The search box at the start of the filters above an admin list.
defineProps<{ placeholder: string }>();

const text = defineModel<string>({ required: true });
</script>

<template>
    <label class="flex h-9 min-w-52 flex-1 items-center gap-2 rounded-xl bg-accent px-3">
        <Search class="size-4 shrink-0 text-accent-foreground/70" />
        <input v-model="text" type="search" :placeholder="placeholder" :aria-label="placeholder" class="min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-muted-foreground" />
    </label>
</template>
