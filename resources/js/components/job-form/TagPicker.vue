<script setup lang="ts">
// Tags to tap, as in the app: the usual options as chips (picked ones ticked),
// then any the employer added in their own words, and a box to add one more.
// Unticking an added one drops it. Used for skills, languages, "must have"
// and perks on the job form.
import { Check } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Input } from '@/components/ui/input';

export interface TagOption {
    value: string;
    label: string;
}

const props = withDefaults(
    defineProps<{
        modelValue: string[];
        options: (string | TagOption)[];
        placeholder: string;
        addLabel: string;
        max?: number;
        maxLength?: number;
        id?: string;
        small?: boolean;
    }>(),
    { max: 30, maxLength: 40, id: undefined, small: false },
);

const emit = defineEmits<{ 'update:modelValue': [value: string[]] }>();

const same = (a: string, b: string) => a.trim().toLowerCase() === b.trim().toLowerCase();

const opts = computed<TagOption[]>(() => props.options.map((o) => (typeof o === 'string' ? { value: o, label: o } : o)));

// The usual options, then every picked value that is not one of them.
const chips = computed<TagOption[]>(() => [
    ...opts.value,
    ...props.modelValue.filter((v) => !opts.value.some((o) => same(o.value, v) || same(o.label, v))).map((v) => ({ value: v, label: v })),
]);

const isOn = (o: TagOption) => props.modelValue.some((v) => same(v, o.value));
const full = computed(() => props.modelValue.length >= props.max);

const toggle = (o: TagOption) => {
    if (isOn(o)) {
        emit(
            'update:modelValue',
            props.modelValue.filter((v) => !same(v, o.value)),
        );
    } else if (!full.value) {
        emit('update:modelValue', [...props.modelValue, o.value]);
    }
};

const draft = ref('');

const add = () => {
    const text = draft.value.trim().replace(/\s+/g, ' ');
    draft.value = '';
    if (!text || full.value) return;

    // A usual option typed out is that option.
    const value = opts.value.find((o) => same(o.value, text) || same(o.label, text))?.value ?? text;
    if (!props.modelValue.some((v) => same(v, value))) emit('update:modelValue', [...props.modelValue, value]);
};
</script>

<template>
    <div>
        <div class="flex flex-wrap gap-2">
            <button
                v-for="o in chips"
                :key="o.value"
                type="button"
                :aria-pressed="isOn(o)"
                :disabled="!isOn(o) && full"
                class="inline-flex items-center gap-1 rounded-full border font-medium transition disabled:opacity-50"
                :class="[
                    small ? 'px-2.5 py-1 text-xs' : 'px-3 py-1.5 text-sm',
                    isOn(o) ? 'border-orange-500 bg-orange-500/10 text-orange-700 dark:text-orange-300' : 'text-muted-foreground hover:border-orange-300 hover:text-foreground',
                ]"
                @click="toggle(o)"
            >
                <Check v-if="isOn(o)" class="size-3.5" /> {{ o.label }}
            </button>
        </div>
        <div class="mt-3 flex max-w-md gap-2">
            <Input :id="id" v-model="draft" :placeholder="placeholder" :maxlength="maxLength" :disabled="full" @keydown.enter.prevent="add" />
            <button
                type="button"
                :disabled="full || !draft.trim()"
                class="shrink-0 rounded-md bg-orange-500/10 px-3 text-xs font-semibold text-orange-700 transition hover:bg-orange-500/15 disabled:opacity-50 dark:text-orange-300"
                @click="add"
            >
                {{ addLabel }}
            </button>
        </div>
    </div>
</template>
