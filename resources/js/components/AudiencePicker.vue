<script setup lang="ts">
import { Check } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import type { Audience } from '@/lib/audience';

interface Person {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
}

// Who a push or an email goes to: karigars or employers, then all of them, one person, a
// city, a category, everyone at one point of their KYC, or everyone who left sign-up halfway.
const form = defineModel<Audience>({ required: true });

const props = defineProps<{
    cities: { worker: string[]; employer: string[] };
    categories: string[];
    kycStates: Record<string, string>;
    // Where "One person" searches. Each page has its own, since a role may open only one of them.
    searchUrl: string;
    errors?: Partial<Record<string, string>>;
}>();

const people = computed(() => (form.value.role === 'employer' ? 'employers' : 'karigars'));
const types = computed(() => [
    { value: 'all' as const, label: `All ${people.value}` },
    { value: 'worker' as const, label: 'One person' },
    { value: 'city' as const, label: 'By city' },
    { value: 'category' as const, label: 'By category' },
    { value: 'kyc' as const, label: 'By KYC' },
    { value: 'unfinished' as const, label: 'Profile not finished' },
]);

const query = ref('');
const results = ref<Person[]>([]);
const picked = ref<Person | null>(null);
const labelOf = (p: Person) => [p.name, p.phone ?? p.email].filter(Boolean).join(' · ');
let timer: ReturnType<typeof setTimeout> | undefined;

const forget = () => {
    query.value = '';
    results.value = [];
    picked.value = null;
    form.value.worker_id = null;
};

const setRole = (role: Audience['role']) => {
    if (form.value.role === role) {
        return;
    }

    form.value.role = role;
    // A city or a person of the other side does not carry over.
    form.value.city = '';
    forget();
};

watch(query, (q) => {
    clearTimeout(timer);

    if (picked.value && q === labelOf(picked.value)) {
        return;
    }

    form.value.worker_id = null;

    if (!q.trim()) {
        results.value = [];

        return;
    }

    timer = setTimeout(async () => {
        const res = await fetch(`${props.searchUrl}?role=${form.value.role}&q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } });
        results.value = res.ok ? ((await res.json()).people ?? []) : [];
    }, 250);
});

const pick = (p: Person) => {
    picked.value = p;
    form.value.worker_id = p.id;
    query.value = labelOf(p);
    results.value = [];
};

const input = 'w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40';
const chip = (on: boolean) => [
    'inline-flex items-center gap-1.5 rounded-xl border px-3.5 py-2 text-sm font-medium transition',
    on ? 'border-orange-500 bg-orange-500/10 text-orange-600 dark:text-orange-300' : 'border-border text-muted-foreground hover:bg-muted',
];
</script>

<template>
    <div class="flex flex-col gap-3">
        <div>
            <span class="mb-1.5 block text-sm font-medium">Send to</span>
            <div class="flex flex-wrap gap-2">
                <button type="button" :class="chip(form.role === 'worker')" @click="setRole('worker')"><Check v-if="form.role === 'worker'" class="size-3.5" /> Karigars</button>
                <button type="button" :class="chip(form.role === 'employer')" @click="setRole('employer')"><Check v-if="form.role === 'employer'" class="size-3.5" /> Employers</button>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <button v-for="t in types" :key="t.value" type="button" :class="chip(form.audience === t.value)" @click="form.audience = t.value">
                <Check v-if="form.audience === t.value" class="size-3.5" /> {{ t.label }}
            </button>
        </div>

        <div v-if="form.audience === 'worker'" class="relative">
            <input v-model="query" :placeholder="`Search ${people} by name or phone…`" aria-label="One person" :class="input" />
            <ul v-if="results.length" class="absolute z-10 mt-1 max-h-60 w-full overflow-auto rounded-xl border bg-card shadow-lg">
                <li v-for="p in results" :key="p.id">
                    <button type="button" class="w-full px-4 py-2 text-left text-sm hover:bg-muted" @click="pick(p)">
                        {{ p.name }} <span class="text-muted-foreground">{{ p.phone ?? p.email ?? '' }}</span>
                    </button>
                </li>
            </ul>
            <p v-if="errors?.worker_id" class="mt-1 text-xs text-rose-500">{{ errors.worker_id }}</p>
        </div>

        <div v-if="form.audience === 'city'">
            <select v-model="form.city" aria-label="City" :class="input">
                <option value="" disabled>Select a city…</option>
                <option v-for="c in cities[form.role]" :key="c" :value="c">{{ c }}</option>
            </select>
            <p v-if="errors?.city" class="mt-1 text-xs text-rose-500">{{ errors.city }}</p>
        </div>

        <div v-if="form.audience === 'category'">
            <select v-model="form.category" aria-label="Category" :class="input">
                <option value="" disabled>Select a category…</option>
                <option v-for="c in categories" :key="c" :value="c">{{ c }}</option>
            </select>
            <p v-if="errors?.category" class="mt-1 text-xs text-rose-500">{{ errors.category }}</p>
        </div>

        <div v-if="form.audience === 'kyc'">
            <select v-model="form.kyc" aria-label="KYC" :class="input">
                <option value="" disabled>Select a KYC state…</option>
                <option v-for="(label, key) in kycStates" :key="key" :value="key">{{ label }}</option>
            </select>
            <p v-if="errors?.kyc" class="mt-1 text-xs text-rose-500">{{ errors.kyc }}</p>
        </div>

        <p v-if="form.audience === 'unfinished'" class="text-xs text-muted-foreground">
            {{ form.role === 'employer' ? 'Employers with no business name or legal name saved yet.' : 'Karigars with no state, city or skills saved yet.' }}
        </p>
    </div>
</template>
