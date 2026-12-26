<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { Component } from 'vue';

// An admin whose role may look at this page but not change it. Null for everyone who is not an admin.
const page = usePage();
const viewOnly = computed(() => (page.props.adminAccess as { can_manage: boolean } | null | undefined)?.can_manage === false);

defineProps<{
    title: string;
    description?: string;
    icon?: Component;
    // How many rows the list under this heading has in all, not just on this page.
    count?: number | null;
}>();
</script>

<template>
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex min-w-60 flex-1 items-start gap-3.5">
            <div
                v-if="icon"
                class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-primary text-white shadow-lg shadow-orange-500/25"
            >
                <component :is="icon" class="size-5" />
            </div>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <h1 class="text-2xl font-bold tracking-tight">{{ title }}</h1>
                    <span
                        v-if="count !== undefined && count !== null"
                        class="rounded-full bg-orange-500/10 px-2.5 py-0.5 text-sm font-semibold whitespace-nowrap text-orange-700 tabular-nums dark:text-orange-300"
                    >
                        Total {{ count.toLocaleString('en-IN') }}
                    </span>
                    <span v-if="viewOnly" class="rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium whitespace-nowrap text-muted-foreground" title="Your admin role can look at this page but not change it.">View only</span>
                </div>
                <p v-if="description" class="mt-0.5 text-sm text-muted-foreground">{{ description }}</p>
            </div>
        </div>
        <div v-if="$slots.action" class="shrink-0">
            <slot name="action" />
        </div>
    </div>
</template>
