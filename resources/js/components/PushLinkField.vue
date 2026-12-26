<script setup lang="ts">
import { computed } from 'vue';

// What opens when somebody taps the push. The phone apps have a screen for these links;
// any other link only opens the app.
const url = defineModel<string>({ required: true });

const jobId = computed(() => /^\/jobs\/(\d*)$/.exec(url.value)?.[1]);

const choice = computed({
    get: () => {
        if (jobId.value !== undefined) {
            return 'job';
        }

        return ['', '/kyc', '/plans'].includes(url.value) ? url.value : 'other';
    },
    set: (value: string) => (url.value = value === 'job' ? '/jobs/' : value),
});

const input = 'w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40';
</script>

<template>
    <div>
        <label class="mb-1 block text-sm font-medium" for="push-link">When tapped, open</label>
        <div class="flex gap-2">
            <select id="push-link" v-model="choice" :class="input">
                <option value="">The app</option>
                <option value="/kyc">The KYC screen</option>
                <option value="/plans">Plans (employers only)</option>
                <option value="job">One job (karigars only)</option>
                <option v-if="choice === 'other'" value="other">{{ url }}</option>
            </select>
            <input
                v-if="choice === 'job'"
                :value="jobId"
                type="number"
                min="1"
                required
                placeholder="Job number"
                aria-label="Job number"
                :class="input"
                @input="url = `/jobs/${($event.target as HTMLInputElement).value}`"
            />
        </div>
    </div>
</template>
