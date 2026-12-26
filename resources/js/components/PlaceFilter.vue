<script setup lang="ts">
import { computed } from 'vue';
import { citiesFor, indianStates } from '@/data/indianLocations';
import { rowControl } from '@/lib/filterStyles';

// State, then a city inside it. useListFilters drops the city when the state changes.
const state = defineModel<string>('state', { required: true });
const city = defineModel<string>('city', { required: true });

const cities = computed(() => citiesFor(state.value));
</script>

<template>
    <select v-model="state" aria-label="State" :class="rowControl">
        <option value="">All states</option>
        <option v-for="s in indianStates" :key="s" :value="s">{{ s }}</option>
    </select>
    <select v-model="city" aria-label="City" :disabled="!state" :title="state ? undefined : 'Choose a state first'" :class="rowControl">
        <option value="">All cities</option>
        <option v-for="c in cities" :key="c" :value="c">{{ c }}</option>
    </select>
</template>
