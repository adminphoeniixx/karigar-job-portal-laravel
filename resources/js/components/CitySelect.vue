<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

// The city of a state, searchable: a state's list runs to 1,100 towns, too
// many to scroll through. Typing narrows the list (names starting with it
// first); only a city from the list can be picked, and text that is not one
// goes back to the city picked before.
defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        modelValue: string | null;
        cities: string[];
        placeholder?: string;
        disabled?: boolean;
        // The same picker for a city's areas: its own search hint and no-match line.
        searchPlaceholder?: string;
        noMatchKey?: string;
        // Areas only: a place not in the list can be used as typed, as in the
        // app ("Use …"), since the list holds post-office names only.
        allowCustom?: boolean;
        // A small text beside a name: how far an area is.
        notes?: Record<string, string>;
    }>(),
    { placeholder: '', disabled: false, searchPlaceholder: '', noMatchKey: 'jobForm.cityNoMatch', allowCustom: false, notes: () => ({}) },
);

const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const { t } = useI18n();

const open = ref(false);
const text = ref(props.modelValue ?? '');
// Whether something was typed since the list opened: until then it shows every city.
const typing = ref(false);
const active = ref(-1);
const list = ref<HTMLElement | null>(null);
const listId = `cities-${Math.random().toString(36).slice(2, 8)}`;

watch(
    () => props.modelValue,
    (city) => {
        if (!open.value) text.value = city ?? '';
    },
);

const normalize = (s: string) =>
    s
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, ' ')
        .trim();
const query = computed(() => (typing.value ? normalize(text.value) : ''));
const exact = computed(() => {
    const typed = normalize(text.value);
    return typed ? (props.cities.find((city) => normalize(city) === typed) ?? null) : null;
});

// Names starting with the text first, then a word of them starting with it,
// then any holding it, each in the list's A–Z order.
const matches = computed(() => {
    const q = query.value;
    if (!q) return props.cities;

    const rank = (city: string) => {
        const name = normalize(city);
        if (name === q) return 0;
        if (name.startsWith(q)) return 1;
        if (` ${name}`.includes(` ${q}`)) return 2;
        return name.includes(q) ? 3 : -1;
    };

    return props.cities
        .map((city, order) => ({ city, order, rank: rank(city) }))
        .filter((m) => m.rank >= 0)
        .sort((a, b) => a.rank - b.rank || a.order - b.order)
        .map((m) => m.city);
});

// The typed text, offered as it is when custom names are allowed and it is
// not already a name in the list. It sits after the matches (index = count).
const custom = computed(() => (props.allowCustom && typing.value && text.value.trim() && !exact.value ? text.value.trim() : null));
const optionCount = computed(() => matches.value.length + (custom.value ? 1 : 0));

// A name split around the typed text, so the matched part can be bold.
const parts = (city: string) => {
    const typed = text.value.trim().toLowerCase();
    const at = typed ? city.toLowerCase().indexOf(typed) : -1;
    if (!typing.value || at < 0) return [city, '', ''];
    return [city.slice(0, at), city.slice(at, at + typed.length), city.slice(at + typed.length)];
};

const scrollToActive = () => {
    list.value?.querySelector<HTMLElement>(`[data-index="${active.value}"]`)?.scrollIntoView({ block: 'nearest' });
};

const openList = () => {
    if (props.disabled) return;
    open.value = true;
    typing.value = false;
    active.value = props.modelValue ? props.cities.indexOf(props.modelValue) : -1;
    nextTick(scrollToActive);
};

const choose = (city: string) => {
    text.value = city;
    open.value = false;
    typing.value = false;
    if (city !== props.modelValue) emit('update:modelValue', city);
};

const close = () => {
    open.value = false;
    typing.value = false;
    text.value = props.modelValue ?? '';
};

const onFocus = (event: FocusEvent) => {
    openList();
    // Typing replaces the city shown.
    (event.target as HTMLInputElement).select();
};

const onInput = (event: Event) => {
    text.value = (event.target as HTMLInputElement).value;
    typing.value = true;
    open.value = true;
    // The best match is ready for Enter.
    active.value = optionCount.value ? 0 : -1;
    nextTick(() => list.value?.scrollTo({ top: 0 }));
};

const move = (step: number) => {
    if (!open.value) {
        openList();
        return;
    }
    const count = optionCount.value;
    if (!count) return;
    active.value = active.value < 0 ? (step > 0 ? 0 : count - 1) : (active.value + step + count) % count;
    nextTick(scrollToActive);
};

// Enter picks the highlighted city. It never submits the form from here.
const onEnter = () => {
    if (!open.value) {
        openList();
        return;
    }
    const city = matches.value[active.value] ?? exact.value ?? (active.value === matches.value.length ? custom.value : null);
    if (city) choose(city);
};

// Leaving the box: an exact name, or the only match, is picked; an emptied
// box clears the city; anything else goes back to the city picked before.
const onBlur = () => {
    if (!open.value) return;
    if (text.value.trim() === '') {
        open.value = false;
        typing.value = false;
        if (props.modelValue) emit('update:modelValue', '');
        return;
    }
    const city = exact.value ?? (typing.value && matches.value.length === 1 ? matches.value[0] : null);
    if (city) choose(city);
    else close();
};
</script>

<template>
    <div class="relative">
        <input
            v-bind="$attrs"
            :value="text"
            type="text"
            role="combobox"
            autocomplete="off"
            aria-autocomplete="list"
            :aria-expanded="open"
            :aria-controls="listId"
            :aria-activedescendant="open && active >= 0 ? `${listId}-${active}` : undefined"
            :placeholder="open ? searchPlaceholder || t('jobForm.citySearch') : placeholder"
            :disabled="disabled"
            class="flex h-9 w-full min-w-0 rounded-md border border-input bg-transparent py-1 pr-8 pl-3 text-base shadow-sm placeholder:text-muted-foreground focus:border-orange-500 focus:ring-2 focus:ring-orange-500/20 focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 sm:text-sm"
            @focus="onFocus"
            @click="open || openList()"
            @input="onInput"
            @blur="onBlur"
            @keydown.down.prevent="move(1)"
            @keydown.up.prevent="move(-1)"
            @keydown.enter.prevent="onEnter"
            @keydown.esc.prevent="close"
        />
        <ChevronDown class="pointer-events-none absolute top-1/2 right-2.5 size-4 -translate-y-1/2 text-muted-foreground" :class="disabled ? 'opacity-50' : ''" />
        <!-- mousedown keeps the focus in the box, so a click lands on the row -->
        <ul
            v-if="open"
            :id="listId"
            ref="list"
            role="listbox"
            class="absolute z-30 mt-1 max-h-72 w-full overflow-auto rounded-md border bg-popover p-1 text-sm text-popover-foreground shadow-lg"
            @mousedown.prevent
        >
            <li
                v-for="(city, i) in matches"
                :id="`${listId}-${i}`"
                :key="city"
                :data-index="i"
                role="option"
                :aria-selected="city === modelValue"
                class="flex cursor-pointer items-center gap-2 rounded px-2.5 py-1.5"
                :class="[active === i ? 'bg-muted' : 'hover:bg-muted/60', city === modelValue ? 'font-semibold text-orange-600 dark:text-orange-300' : '']"
                @mouseenter="active = i"
                @click="choose(city)"
            >
                <span class="min-w-0 flex-1 truncate">{{ parts(city)[0] }}<strong class="font-semibold">{{ parts(city)[1] }}</strong>{{ parts(city)[2] }}</span>
                <span v-if="notes[city]" class="shrink-0 text-xs font-normal text-muted-foreground">{{ notes[city] }}</span>
            </li>
            <li
                v-if="custom"
                :id="`${listId}-${matches.length}`"
                :data-index="matches.length"
                role="option"
                :aria-selected="false"
                class="cursor-pointer truncate rounded px-2.5 py-1.5 font-semibold text-orange-700 dark:text-orange-300"
                :class="active === matches.length ? 'bg-muted' : 'hover:bg-muted/60'"
                @mouseenter="active = matches.length"
                @click="choose(custom)"
            >
                {{ t('jobForm.areaUseTyped', { text: custom }) }}
            </li>
            <li v-else-if="!matches.length" class="px-2.5 py-2 text-muted-foreground">{{ t(noMatchKey, { text: text.trim() }) }}</li>
        </ul>
    </div>
</template>
