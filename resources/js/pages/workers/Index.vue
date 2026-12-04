<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { KeyRound, Lock, Mail, MapPin, Phone, RotateCcw, Search, Star, ThumbsDown, UserRound, Users } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import WorkerDatabaseTabs from '@/components/WorkerDatabaseTabs.vue';
import { citiesFor, indianStates } from '@/data/indianLocations';
import { commonSkills } from '@/data/skills';
import { wageText } from '@/lib/utils';

interface Worker {
    id: number;
    user_id: number;
    name: string | null;
    avatar_url: string | null;
    bio: string | null;
    skills: string[];
    city: string | null;
    state: string | null;
    experience_years: number | null;
    expected_wage: string | null;
    wage_type: string | null;
    rating: number;
    // "Sanganer, Jaipur", and "1.5 km" (exact) or "~4 km" (only the city known).
    location_label: string | null;
    distance_label: string | null;
    distance_approx: boolean;
    // Other employers who unlocked this karigar's number.
    unlocked_by_count: number;
    rejected: boolean;
    phone: string | null;
    email: string | null;
    locked: boolean;
    can_unlock: boolean;
}

const props = defineProps<{
    workers: { data: Worker[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { q?: string; state?: string; city?: string; skill?: string; match_job?: string; rejected?: string | boolean };
    access: { quota: number; accessible: number; total: number; has_plan: boolean };
    unlocks: { used: number; limit: number; remaining: number | null };
    contactCounts: { database_total: number; applicants_total: number };
    rejectedCount: number;
    // "Matching skills" choices: the employer's live jobs with a craft.
    matchJobs: { id: number; title: string; category: string }[];
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Karigar Database', href: '/employer/workers' }] } });

const form = reactive({
    q: props.filters.q ?? '',
    city: props.filters.city ?? '',
    state: props.filters.state ?? '',
    skill: props.filters.skill ?? '',
    // "Matching skills": '' (any), 'all' (every live job) or a job id.
    match_job: props.filters.match_job ?? '',
    // The "Rejected" tab.
    rejected: props.filters.rejected === true || props.filters.rejected === '1' ? '1' : '',
});

const cities = computed(() => citiesFor(form.state));

const submit = () => {
    const params = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== ''));
    router.get('/employer/workers', params, { preserveState: true, preserveScroll: true, replace: true });
};

// Reset city when the state changes to something that doesn't contain it,
// and refresh results as soon as a dropdown changes.
watch(() => form.state, () => {
    if (form.city && !cities.value.includes(form.city)) form.city = '';
    submit();
});
watch(() => form.city, submit);
watch(() => form.match_job, submit);

const go = (url: string | null) => {
    if (url) router.get(url, {}, { preserveState: true, preserveScroll: true });
};

const num = (n: number) => n.toLocaleString('en-IN');

// Unlocks left on the plans; null = the plan does not meter them.
const unlocksLeft = computed(() => props.unlocks.remaining);

const unlocking = ref<number | null>(null);
const unlock = (w: Worker) => {
    unlocking.value = w.id;
    router.post(`/employer/workers/${w.id}/unlock`, {}, { preserveScroll: true, onFinish: () => (unlocking.value = null) });
};

// Not interested: free, no unlock spent; the karigar leaves the list.
const rejecting = ref<number | null>(null);
const reject = (w: Worker) => {
    rejecting.value = w.id;
    router.post(`/employer/workers/${w.id}/reject`, {}, { preserveScroll: true, onFinish: () => (rejecting.value = null) });
};
const restore = (w: Worker) => {
    rejecting.value = w.id;
    router.delete(`/employer/workers/${w.id}/reject`, { preserveScroll: true, onFinish: () => (rejecting.value = null) });
};

const showTab = (rejected: boolean) => {
    form.rejected = rejected ? '1' : '';
    submit();
};

const unlockedByText = (n: number) => `${n} HR${n === 1 ? '' : 's'} unlocked this karigar`;
</script>

<template>
    <Head title="Karigar Database" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader :icon="UserRound" title="Karigar Database" description="Browse karigar contacts and call them directly to hire" />

        <WorkerDatabaseTabs active="find" :counts="contactCounts" />

        <!-- Access banner -->
        <div v-if="!access.has_plan" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-400/40 bg-amber-500/10 p-4 text-sm text-amber-700 dark:text-amber-300">
            <span class="inline-flex items-center gap-2"><Lock class="size-4 shrink-0" /> Buy a database plan to unlock karigar contact numbers.</span>
            <Link href="/subscription#database" class="shrink-0 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white">Buy Database</Link>
        </div>
        <div v-else class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-orange-500/5 px-5 py-4 text-sm">
            <span>
                Your plan gives access to <strong>{{ num(access.quota) }}</strong> karigar contacts.
                <span v-if="unlocksLeft !== null"><strong>{{ num(unlocksLeft) }}</strong> contact unlocks left.</span>
                <span v-else>Unlimited contact unlocks.</span>{{ ' ' }}<span class="text-muted-foreground">Unlocking a karigar shows their number and uses one unlock. Applicants’ numbers are always free.</span>
            </span>
            <Link href="/subscription#database" class="shrink-0 text-xs font-semibold text-orange-600 hover:underline dark:text-orange-400">Need more? Upgrade →</Link>
        </div>

        <form class="grid gap-3 rounded-2xl border bg-card p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-6" @submit.prevent="submit">
            <div class="relative lg:col-span-2">
                <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                <input v-model="form.q" placeholder="Skill, name…" class="w-full rounded-xl border bg-background py-2.5 pl-9 pr-3 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40" />
            </div>
            <input v-model="form.skill" list="worker-skill-options" placeholder="Skill" class="rounded-xl border bg-background px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40" />
            <datalist id="worker-skill-options">
                <option v-for="sk in commonSkills" :key="sk" :value="sk" />
            </datalist>
            <select
                v-model="form.match_job"
                :title="matchJobs.length ? 'Karigars with this craft, or who applied to a similar job.' : 'Post a job to see karigars matching its skills.'"
                class="rounded-xl border bg-background px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"
            >
                <option value="">Matching skills: Any</option>
                <option v-if="matchJobs.length" value="all">Skills of all my live jobs</option>
                <option v-for="j in matchJobs" :key="j.id" :value="String(j.id)">{{ j.title }} · {{ j.category }}</option>
            </select>
            <select v-model="form.state" class="rounded-xl border bg-background px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40">
                <option value="">All states</option>
                <option v-for="st in indianStates" :key="st" :value="st">{{ st }}</option>
            </select>
            <div class="flex gap-2">
                <select v-model="form.city" :disabled="!form.state" class="w-full rounded-xl border bg-background px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40 disabled:opacity-50">
                    <option value="">{{ form.state ? 'All cities' : 'Select state first' }}</option>
                    <option v-for="c in cities" :key="c" :value="c">{{ c }}</option>
                </select>
                <button type="submit" class="shrink-0 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white">Go</button>
            </div>
        </form>

        <!-- All / Rejected -->
        <div class="flex items-center gap-2 text-sm">
            <button
                type="button"
                class="rounded-full border px-4 py-1.5 font-medium transition"
                :class="!form.rejected ? 'border-primary bg-primary text-white' : 'hover:bg-muted'"
                @click="showTab(false)"
            >
                All karigars
            </button>
            <button
                type="button"
                class="rounded-full border px-4 py-1.5 font-medium transition"
                :class="form.rejected ? 'border-primary bg-primary text-white' : 'hover:bg-muted'"
                @click="showTab(true)"
            >
                Rejected ({{ rejectedCount }})
            </button>
            <span v-if="!form.rejected" class="text-xs text-muted-foreground">Rejecting is free and doesn't use an unlock.</span>
        </div>

        <div v-if="workers.data.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div
                v-for="w in workers.data"
                :key="w.id"
                class="relative flex flex-col rounded-2xl border bg-card p-5 shadow-sm transition hover:shadow-md"
            >
                <div class="flex items-center gap-3">
                    <img v-if="w.avatar_url" :src="w.avatar_url" alt="" class="size-12 rounded-full object-cover" />
                    <div v-else class="flex size-12 items-center justify-center rounded-full bg-primary text-white"><UserRound class="size-6" /></div>
                    <div class="min-w-0">
                        <div class="font-semibold">{{ w.name }}</div>
                        <div class="inline-flex items-center gap-1 text-xs text-muted-foreground">
                            <MapPin class="size-3 shrink-0" />
                            <span
                                v-if="w.distance_label"
                                class="font-semibold text-foreground"
                                :title="w.distance_approx ? 'Approximate: the karigar has not set their area yet' : undefined"
                            >{{ w.distance_label }} ·</span>
                            {{ w.location_label || [w.city, w.state].filter(Boolean).join(', ') || '—' }}
                        </div>
                    </div>
                    <span v-if="w.rating > 0" class="ml-auto inline-flex items-center gap-0.5 text-sm text-amber-500"><Star class="size-3.5" fill="currentColor" /> {{ w.rating }}</span>
                </div>
                <p v-if="w.bio" class="mt-3 line-clamp-2 text-sm text-muted-foreground">{{ w.bio }}</p>
                <div v-if="w.skills.length" class="mt-3 flex flex-wrap gap-1.5">
                    <span v-for="s in w.skills.slice(0, 4)" :key="s" class="rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium text-muted-foreground">{{ s }}</span>
                </div>
                <div class="mt-3 flex items-center justify-between text-xs text-muted-foreground">
                    <span v-if="w.experience_years != null">{{ w.experience_years }} yrs exp</span>
                    <span v-if="w.expected_wage" class="font-medium text-foreground">{{ wageText(w.expected_wage, null, w.wage_type) }}</span>
                </div>
                <div v-if="w.unlocked_by_count > 0" class="mt-2 inline-flex items-center gap-1 text-xs text-muted-foreground">
                    <Users class="size-3.5" /> {{ unlockedByText(w.unlocked_by_count) }}
                </div>

                <!-- Contact / actions -->
                <div class="mt-4 flex items-center gap-2 border-t pt-4">
                    <template v-if="!w.locked && w.phone">
                        <a
                            :href="`tel:${w.phone}`"
                            class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-primary px-3 py-2 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95"
                        >
                            <Phone class="size-4" /> {{ w.phone }}
                        </a>
                        <a v-if="w.email" :href="`mailto:${w.email}`" class="inline-flex items-center justify-center rounded-xl border px-3 py-2 text-muted-foreground transition hover:bg-muted" title="Email">
                            <Mail class="size-4" />
                        </a>
                    </template>
                    <template v-else-if="!w.locked">
                        <span class="flex-1 text-center text-xs text-muted-foreground">No phone on file</span>
                    </template>
                    <template v-else-if="w.can_unlock">
                        <button
                            type="button"
                            :disabled="unlocking === w.id"
                            class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-primary px-3 py-2 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95 disabled:opacity-60"
                            @click="unlock(w)"
                        >
                            <KeyRound class="size-4" /> Unlock contact
                        </button>
                    </template>
                    <template v-else>
                        <span class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-muted px-3 py-2 text-xs font-medium text-muted-foreground">
                            <Lock class="size-3.5" /> {{ access.has_plan ? 'Beyond your quota' : 'Locked' }}
                        </span>
                    </template>
                    <Link :href="`/employer/workers/${w.id}`" class="inline-flex items-center justify-center rounded-xl border px-3 py-2 text-xs font-medium text-muted-foreground transition hover:bg-muted">View</Link>
                    <button
                        v-if="w.rejected"
                        type="button"
                        :disabled="rejecting === w.id"
                        class="inline-flex items-center justify-center gap-1 rounded-xl border px-3 py-2 text-xs font-medium text-muted-foreground transition hover:bg-muted disabled:opacity-60"
                        title="Bring back into your search"
                        @click="restore(w)"
                    >
                        <RotateCcw class="size-3.5" /> Undo
                    </button>
                    <button
                        v-else
                        type="button"
                        :disabled="rejecting === w.id"
                        class="inline-flex items-center justify-center rounded-xl border px-3 py-2 text-muted-foreground transition hover:border-rose-500/40 hover:bg-rose-500/10 hover:text-rose-600 disabled:opacity-60"
                        title="Not interested: hide this karigar (free, no unlock used)"
                        aria-label="Reject"
                        @click="reject(w)"
                    >
                        <ThumbsDown class="size-4" />
                    </button>
                </div>
            </div>
        </div>

        <div v-else class="rounded-2xl border bg-card px-5 py-16 text-center shadow-sm">
            <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-muted text-muted-foreground"><UserRound class="size-7" /></div>
            <p class="mt-4 font-medium">{{ form.rejected ? 'No rejected karigars' : 'No karigars found' }}</p>
            <p class="mt-1 text-sm text-muted-foreground">
                {{ form.rejected ? 'Karigars you reject from the list show up here, and you can bring them back.' : 'Try a different skill or location.' }}
            </p>
        </div>

        <!-- Pagination -->
        <div v-if="workers.data.length && workers.links.length > 3" class="flex flex-wrap items-center justify-center gap-1">
            <button
                v-for="link in workers.links"
                :key="link.label"
                :disabled="!link.url"
                class="min-w-9 rounded-lg border px-3 py-1.5 text-sm transition disabled:opacity-40"
                :class="link.active ? 'border-orange-500 bg-orange-500/10 font-semibold text-orange-600 dark:text-orange-300' : 'hover:bg-muted'"
                @click="go(link.url)"
                v-html="link.label"
            />
        </div>
    </div>
</template>
