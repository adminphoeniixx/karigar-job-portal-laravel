<script setup lang="ts">
import { useI18n } from 'vue-i18n';

// The few areas around the person's own position, to pick with one tap.
defineProps<{ modelValue: string | null; names: string[]; notes: Record<string, string> }>();
defineEmits<{ 'update:modelValue': [value: string] }>();

const { t } = useI18n();
</script>

<template>
    <div v-if="names.length" class="grid gap-1.5">
        <p class="text-xs text-muted-foreground">{{ t('jobForm.areasNearYou') }}</p>
        <div class="flex flex-wrap gap-1.5">
            <button
                v-for="name in names"
                :key="name"
                type="button"
                class="rounded-full border px-3 py-1 text-xs font-medium transition"
                :class="name === modelValue ? 'border-orange-500 bg-orange-500/10 text-orange-700 dark:text-orange-300' : 'hover:bg-muted'"
                :aria-pressed="name === modelValue"
                @click="$emit('update:modelValue', name)"
            >
                {{ name }} · {{ notes[name] }}
            </button>
        </div>
    </div>
</template>
