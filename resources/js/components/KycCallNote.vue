<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { PhoneCall } from '@lucide/vue';
import { useAdminAccess } from '@/composables/useAdminAccess';

// When the AI rings people about their KYC, on every page that lists them.
defineProps<{ rule: { on: boolean; text: string } | null }>();

const { canOpen, canChange } = useAdminAccess();
</script>

<template>
    <div v-if="rule" class="flex flex-wrap items-start gap-x-3 gap-y-1 rounded-2xl border bg-card px-4 py-3 text-sm shadow-sm">
        <PhoneCall class="mt-0.5 size-4 shrink-0 text-primary" />
        <p class="min-w-60 flex-1">
            <span class="font-semibold" :class="rule.on ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-600 dark:text-rose-300'">
                Automatic KYC calls are {{ rule.on ? 'ON' : 'OFF' }}.
            </span>
            <span class="text-muted-foreground">
                <template v-if="rule.on"> {{ rule.text }}</template>
                <template v-else> The AI rings nobody about KYC by itself. An admin can still press "Call now" for one person.</template>
            </span>
        </p>
        <Link v-if="canOpen('verification_calls')" href="/admin/verification-calls" class="font-medium whitespace-nowrap text-primary hover:underline">
            {{ rule.on || !canChange('verification_calls') ? 'Calls and timing' : 'Turn on or change timing' }}
        </Link>
    </div>
</template>
