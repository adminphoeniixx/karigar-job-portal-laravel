<script setup lang="ts">
// A city from anywhere in India, found by typing its name, with its state
// beside it: "Get karigars from → From a city". The matches come from
// GET /api/v1/reference/cities/search, as in the app (bigger places first);
// if that fails, from the city list in the page. Only a city from the list
// can be picked; text that is not one goes back to the city picked before.
import { nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { citiesByState } from '@/data/indianLocations';

export interface Place {
    city: string;
    state: string;
}

defineOptions({ inheritAttrs: false });

const props = withDefaults(defineProps<{ city: string; state?: string; placeholder?: string; id?: string; invalid?: boolean }>(), {
    state: '',
    placeholder: '',
    id: undefined,
    invalid: false,
});

const emit = defineEmits<{ pick: [place: Place] }>();

const { t } = useI18n();

const ALL: Place[] = Object.entries(citiesByState).flatMap(([state, cities]) => cities.map((city) => ({ city, state })));
const SHOWN = 8;

const text = ref(props.city);
const open = ref(false);
const active = ref(0);
const matches = ref<Place[]>([]);
const searching = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;
let seq = 0;
const listId = `places-${Math.random().toString(36).slice(2, 8)}`;

watch(
    () => props.city,
    (city) => {
        if (!open.value) text.value = city;
    },
);

const normalize = (s: string) =>
    s
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, ' ')
        .trim();

// The fallback: names starting with the text first, then a word of them,
// then any holding it.
const localSearch = (text: string): Place[] => {
    const q = normalize(text);
    if (!q) return [];

    const ranked: { place: Place; rank: number }[] = [];
    for (const place of ALL) {
        const name = normalize(place.city);
        const rank = name === q ? 0 : name.startsWith(q) ? 1 : ` ${name}`.includes(` ${q}`) ? 2 : name.includes(q) ? 3 : -1;
        if (rank >= 0) ranked.push({ place, rank });
    }

    return ranked
        .sort((a, b) => a.rank - b.rank || a.place.city.localeCompare(b.place.city))
        .slice(0, SHOWN)
        .map((m) => m.place);
};

const search = (typed: string) => {
    clearTimeout(timer);
    const q = typed.trim();
    if (!q) {
        matches.value = [];
        searching.value = false;
        return;
    }

    searching.value = true;
    timer = setTimeout(async () => {
        const mine = ++seq;
        try {
            const res = await fetch(`/api/v1/reference/cities/search?${new URLSearchParams({ q })}`, { headers: { Accept: 'application/json' } });
            if (!res.ok) throw new Error(String(res.status));
            const data = await res.json();
            if (mine === seq) matches.value = (data.cities ?? []).slice(0, SHOWN);
        } catch {
            if (mine === seq) matches.value = localSearch(q);
        } finally {
            if (mine === seq) {
                searching.value = false;
                active.value = 0;
            }
        }
    }, 200);
};

const parts = (city: string) => {
    const typed = text.value.trim().toLowerCase();
    const at = typed ? city.toLowerCase().indexOf(typed) : -1;
    if (at < 0) return [city, '', ''];
    return [city.slice(0, at), city.slice(at, at + typed.length), city.slice(at + typed.length)];
};

const choose = (place: Place) => {
    text.value = place.city;
    open.value = false;
    emit('pick', place);
};

const onInput = (event: Event) => {
    text.value = (event.target as HTMLInputElement).value;
    open.value = true;
    active.value = 0;
    search(text.value);
};

const move = (step: number) => {
    const count = matches.value.length;
    if (!open.value || !count) return;
    active.value = (active.value + step + count) % count;
};

const onEnter = () => {
    const place = matches.value[active.value];
    if (open.value && place) choose(place);
};

// Leaving the box: a name only one state has is picked; anything else goes
// back to the city picked before.
const onBlur = () => {
    if (!open.value) return;
    const typed = normalize(text.value);
    const exact = ALL.filter((p) => normalize(p.city) === typed);
    if (exact.length === 1) {
        choose(exact[0]);
        return;
    }
    open.value = false;
    text.value = props.city;
};

const onFocus = (event: FocusEvent) => {
    (event.target as HTMLInputElement).select();
    if (text.value.trim()) {
        search(text.value);
        nextTick(() => (open.value = true));
    }
};
</script>

<template>
    <div class="relative">
        <input
            :id="id"
            v-bind="$attrs"
            :value="text"
            type="text"
            role="combobox"
            autocomplete="off"
            :aria-expanded="open"
            :aria-controls="listId"
            :aria-invalid="invalid || undefined"
            :placeholder="placeholder"
            class="flex h-9 w-full rounded-md border bg-transparent px-3 py-1 text-sm shadow-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-500/20"
            :class="invalid ? 'border-rose-500' : 'border-input'"
            @input="onInput"
            @focus="onFocus"
            @blur="onBlur"
            @keydown.down.prevent="move(1)"
            @keydown.up.prevent="move(-1)"
            @keydown.enter.prevent="onEnter"
            @keydown.esc="open = false"
        />
        <ul
            v-if="open && text.trim()"
            :id="listId"
            role="listbox"
            class="absolute inset-x-0 top-full z-30 mt-1 max-h-72 overflow-y-auto rounded-md border bg-popover py-1 text-sm shadow-lg"
        >
            <li
                v-for="(place, i) in matches"
                :key="`${place.state}|${place.city}`"
                role="option"
                :aria-selected="i === active"
                class="flex cursor-pointer items-center justify-between gap-3 px-3 py-2"
                :class="i === active ? 'bg-orange-500/10' : 'hover:bg-muted'"
                @mousedown.prevent="choose(place)"
                @mouseenter="active = i"
            >
                <span>{{ parts(place.city)[0] }}<b>{{ parts(place.city)[1] }}</b>{{ parts(place.city)[2] }}</span>
                <span class="shrink-0 text-xs text-muted-foreground">{{ place.state }}</span>
            </li>
            <li v-if="!matches.length && searching" class="px-3 py-2 text-muted-foreground">{{ t('jobForm.reachCitySearching') }}</li>
            <li v-else-if="!matches.length" class="px-3 py-2 text-muted-foreground">{{ t('jobForm.reachCityNoMatch', { text: text.trim() }) }}</li>
        </ul>
    </div>
</template>
