<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { indianDay } from '@/lib/adminDate';
import { rowControl } from '@/lib/filterStyles';

// "Joined today", "Posted last month", "Paid in 2026", or between any two days. Days are
// Indian days and both ends count.
defineProps<{ label: string }>();

const from = defineModel<string>('from', { required: true });
const to = defineModel<string>('to', { required: true });

const today = indianDay();
const year = Number(today.slice(0, 4));
const month = Number(today.slice(5, 7));
const pad = (n: number) => String(n).padStart(2, '0');
const last = month === 1 ? { year: year - 1, month: 12 } : { year, month: month - 1 };
const lastMonth = `${last.year}-${pad(last.month)}`;

const periods = [
    { text: 'today', from: today, to: today },
    { text: 'yesterday', from: indianDay(-1), to: indianDay(-1) },
    { text: 'in the last 7 days', from: indianDay(-6), to: today },
    { text: 'in the last 30 days', from: indianDay(-29), to: today },
    { text: 'this month', from: `${year}-${pad(month)}-01`, to: today },
    // Day 0 of a month is the last day of the one before it.
    { text: 'last month', from: `${lastMonth}-01`, to: `${lastMonth}-${pad(new Date(last.year, last.month, 0).getDate())}` },
    ...[year, year - 1, year - 2].map((y) => ({ text: `in ${y}`, from: `${y}-01-01`, to: `${y}-12-31` })),
];

// "Between…" was picked: the two boxes show even while they are still empty.
const choosing = ref(false);
watch([from, to], () => {
    if (!from.value && !to.value) {
        choosing.value = false;
    }
});

const period = computed({
    get: () => {
        if (choosing.value) {
            return 'custom';
        }

        if (!from.value && !to.value) {
            return '';
        }

        const match = periods.findIndex((p) => p.from === from.value && p.to === to.value);

        return match === -1 ? 'custom' : String(match);
    },
    set: (value: string) => {
        choosing.value = value === 'custom';

        if (choosing.value) {
            return;
        }

        const picked = value === '' ? null : periods[Number(value)];
        from.value = picked?.from ?? '';
        to.value = picked?.to ?? '';
    },
});
</script>

<template>
    <select v-model="period" :aria-label="`${label}: dates`" :class="rowControl">
        <option value="">{{ label }} any time</option>
        <option v-for="(p, i) in periods" :key="p.text" :value="String(i)">{{ label }} {{ p.text }}</option>
        <option value="custom">{{ label }} between…</option>
    </select>
    <div v-if="period === 'custom'" class="flex items-center gap-2 text-sm text-muted-foreground max-sm:w-full">
        <input v-model="from" type="date" :max="to || undefined" :aria-label="`${label}: from`" :class="rowControl" class="px-2! max-sm:flex-1" />
        to
        <input v-model="to" type="date" :min="from || undefined" :aria-label="`${label}: to`" :class="rowControl" class="px-2! max-sm:flex-1" />
    </div>
</template>
