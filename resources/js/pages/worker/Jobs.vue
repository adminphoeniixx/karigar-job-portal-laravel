<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, Briefcase, CalendarDays, MapPin, PauseCircle, Search, X } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/PageHeader.vue';
import { citiesFor, indianStates } from '@/data/indianLocations';
import { commonSkills } from '@/data/skills';
import { craftName } from '@/lib/crafts';
import { wageText } from '@/lib/utils';

interface Job {
    id: number;
    title: string;
    category: string | null;
    city: string | null;
    work_mode?: 'on_site' | 'remote' | 'both';
    hiring_urgency?: 'immediate' | 'can_wait' | null;
    state: string | null;
    wage_min: string | null;
    wage_max: string | null;
    wage_type: string | null;
    created_at: string;
    expires_at: string | null;
    employer: { id: number; name: string };
    // km from the karigar's point, as in the app (null without one).
    distance_km?: number | null;
    // "Applied", "Selected", "Not selected" or "Withdrawn" once applied.
    my_status?: string | null;
}

const props = defineProps<{
    jobs: { data: Job[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: Record<string, string | number | null>;
    // "Available for work" is off: no jobs, only the switch to come back.
    unavailable?: boolean;
    // No search typed: the app's feed (own crafts, nearest first, not applied).
    forYou?: boolean;
    showingAll?: boolean;
}>();

const turningOn = ref(false);
const turnOn = () => {
    turningOn.value = true;
    router.patch('/worker/availability', { available: true }, { preserveScroll: true, onFinish: () => (turningOn.value = false) });
};

defineOptions({ layout: { breadcrumbs: [{ title: 'Browse Jobs', href: '/worker/jobs' }] } });

const { t, locale } = useI18n();
const craft = (name: string | null) => craftName(name, locale.value);
// The karigar's own status words, as on My Applications.
const statusKey: Record<string, string> = { Applied: 'workerStatus.pending', Selected: 'workerStatus.accepted', 'Not selected': 'workerStatus.rejected', Withdrawn: 'status.withdrawn' };
const statusClass: Record<string, string> = {
    Applied: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
    Selected: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    'Not selected': 'bg-muted text-muted-foreground',
    Withdrawn: 'bg-muted text-muted-foreground',
};
const page = usePage();
const categories = computed(() => (page.props.categories as string[] | undefined) ?? []);

const form = reactive({
    q: (props.filters.q as string) ?? '',
    category: (props.filters.category as string) ?? '',
    skill: (props.filters.skill as string) ?? '',
    state: (props.filters.state as string) ?? '',
    city: (props.filters.city as string) ?? '',
});

const cities = computed(() => citiesFor(form.state));

// Reset city when the state changes to something that doesn't contain it.
watch(() => form.state, () => {
    if (form.city && !cities.value.includes(form.city)) form.city = '';
});

const searching = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;

const run = () => {
    const params: Record<string, string> = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== '' && v !== null));
    if (props.showingAll) params.all = '1';
    searching.value = true;
    router.get('/worker/jobs', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['jobs', 'filters', 'forYou', 'showingAll'],
        onFinish: () => (searching.value = false),
    });
};

// Instant search: debounce text typing; fire dropdowns immediately.
const debouncedRun = () => {
    clearTimeout(timer);
    timer = setTimeout(run, 300);
};

watch(() => form.q, (val) => {
    // Search as you type from 2 characters onward, or when cleared.
    if (val.length === 0 || val.length >= 2) debouncedRun();
});
watch([() => form.category, () => form.skill, () => form.state, () => form.city], run);

const clearAll = () => {
    form.q = form.category = form.skill = form.state = form.city = '';
    run();
};

const hasFilters = computed(() => Object.values(form).some((v) => v !== ''));

// The same wording as the public job list and the job page: "₹12,000–20,000 / month".
const wage = (j: Job) => wageText(j.wage_min, j.wage_max, j.wage_type)?.replace('/ month', '/ ' + t('jobs.month')) ?? t('jobs.negotiable');

const fmtDate = (iso: string | null): string =>
    iso ? new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) : '';
</script>

<template>
    <Head title="Browse Jobs" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader :icon="Briefcase" :title="$t('nav.browseJobs')" :description="$t('jobs.browseSubtitle')" />

        <div v-if="unavailable" class="rounded-2xl border border-dashed bg-card px-5 py-16 text-center">
            <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-orange-500/10 text-orange-600"><PauseCircle class="size-7" /></div>
            <h3 class="mt-4 text-base font-semibold">{{ $t('jobs.unavailableTitle') }}</h3>
            <p class="mx-auto mt-1 max-w-md text-sm text-muted-foreground">{{ $t('jobs.unavailableBody') }}</p>
            <button
                type="button"
                class="mt-5 rounded-xl bg-orange-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-orange-700 disabled:opacity-60"
                :disabled="turningOn"
                @click="turnOn"
            >
                {{ $t('jobs.unavailableCta') }}
            </button>
        </div>

        <template v-else>
        <!-- Filters -->
        <div class="rounded-2xl border bg-card p-4 shadow-sm">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                <!-- Search (instant) -->
                <div class="relative lg:col-span-2">
                    <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" :class="searching && 'animate-pulse text-orange-500'" />
                    <input v-model="form.q" :placeholder="$t('jobs.filters.search') + '…'" class="w-full rounded-xl border bg-background py-2.5 pl-9 pr-3 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40" />
                </div>

                <!-- Category dropdown (admin-managed) -->
                <select v-model="form.category" class="rounded-xl border bg-background px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40">
                    <option value="">{{ $t('common.all') }} — {{ $t('jobs.filters.category') }}</option>
                    <option v-for="c in categories" :key="c" :value="c">{{ c }}</option>
                </select>

                <!-- Skill (datalist suggestions, free text) -->
                <input v-model="form.skill" list="skill-options" :placeholder="$t('jobs.filters.skill')" class="rounded-xl border bg-background px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40" />
                <datalist id="skill-options">
                    <option v-for="s in commonSkills" :key="s" :value="s" />
                </datalist>

                <!-- State → City dependent -->
                <select v-model="form.state" class="rounded-xl border bg-background px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40">
                    <option value="">{{ $t('common.all') }} — {{ $t('jobs.filters.state') }}</option>
                    <option v-for="s in indianStates" :key="s" :value="s">{{ s }}</option>
                </select>
                <select v-model="form.city" :disabled="!form.state" class="rounded-xl border bg-background px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40 disabled:opacity-50">
                    <option value="">{{ form.state ? $t('common.all') + ' — ' + $t('jobs.filters.city') : $t('jobForm.selectStateFirst') }}</option>
                    <option v-for="c in cities" :key="c" :value="c">{{ c }}</option>
                </select>
            </div>

            <div v-if="hasFilters" class="mt-3 flex justify-end">
                <button class="inline-flex items-center gap-1 text-xs font-medium text-muted-foreground transition hover:text-foreground" @click="clearAll">
                    <X class="size-3.5" /> {{ $t('common.clear') }}
                </button>
            </div>
        </div>

        <!-- The app's feed when nothing is typed; a link to every job -->
        <div v-if="forYou || (showingAll && !hasFilters)" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border bg-card px-4 py-3 text-sm">
            <span class="text-muted-foreground">{{ forYou ? $t('jobs.forYouTitle') : '' }}</span>
            <Link :href="forYou ? '/worker/jobs?all=1' : '/worker/jobs'" class="font-semibold text-primary hover:underline">
                {{ forYou ? $t('jobs.forYouAll') : $t('jobs.forYouBack') }}
            </Link>
        </div>

        <!-- Results -->
        <div v-if="jobs.data.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Link
                v-for="job in jobs.data"
                :key="job.id"
                :href="`/worker/jobs/${job.id}`"
                class="group flex flex-col rounded-2xl border bg-card p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"
            >
                <div class="flex items-center justify-between">
                    <span v-if="job.category" class="rounded-full bg-orange-500/10 px-2.5 py-0.5 text-xs font-semibold text-orange-600 dark:text-orange-300">{{ craft(job.category) }}</span>
                    <span v-else></span>
                    <span v-if="job.my_status" class="ml-auto mr-2 rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="statusClass[job.my_status] ?? 'bg-muted text-muted-foreground'">{{ statusKey[job.my_status] ? $t(statusKey[job.my_status]) : job.my_status }}</span>
                    <ArrowUpRight class="size-4 text-muted-foreground/40 transition group-hover:text-orange-500" />
                </div>
                <h3 class="mt-3 text-lg font-bold leading-snug">{{ job.title }}</h3>
                <p class="mt-1 inline-flex items-center gap-1 text-xs text-muted-foreground">
                    <MapPin class="size-3.5" /> <template v-if="job.distance_km != null"><b class="font-semibold text-foreground">{{ $t('jobs.kmAway', { km: job.distance_km < 10 ? job.distance_km : Math.round(job.distance_km) }) }}</b> · </template>{{ [job.city, job.state].filter(Boolean).join(', ') || $t('jobs.locationNA') }}<template v-if="job.work_mode === 'remote' || job.work_mode === 'both'"> · <span class="font-semibold text-violet-700 dark:text-violet-300">{{ $t(job.work_mode === 'remote' ? 'jobs.workRemote' : 'jobs.workBoth') }}</span></template>
                </p>
                <p class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                    <span class="inline-flex items-center gap-1"><CalendarDays class="size-3.5" /> {{ $t('jobs.posted') }} {{ fmtDate(job.created_at) }}</span>
                    <span v-if="job.expires_at" class="inline-flex items-center gap-1 font-medium text-rose-500 dark:text-rose-400">{{ $t('jobs.applyBy') }} {{ fmtDate(job.expires_at) }}</span>
                </p>
                <div class="mt-4 flex items-center justify-between border-t pt-3 text-sm">
                    <span class="font-bold text-rose-500 dark:text-rose-400">{{ wage(job) }}</span>
                    <span class="text-xs text-muted-foreground">{{ job.employer.name }}</span>
                </div>
            </Link>
        </div>

        <div v-else class="rounded-2xl border border-dashed bg-card px-5 py-16 text-center">
            <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-muted text-muted-foreground"><Briefcase class="size-7" /></div>
            <p class="mt-4 font-medium">{{ $t('jobs.noJobs') }}</p>
            <p class="mt-1 text-sm text-muted-foreground">{{ $t('jobs.tryDifferent') }}</p>
        </div>

        <!-- Pagination -->
        <div v-if="jobs.links.length > 3" class="flex flex-wrap justify-center gap-1">
            <Link
                v-for="(link, i) in jobs.links"
                :key="i"
                :href="link.url ?? ''"
                :class="[
                    'min-w-9 rounded-lg border px-3 py-1.5 text-center text-sm transition',
                    link.active ? 'bg-primary text-white' : 'text-muted-foreground hover:bg-muted',
                    !link.url ? 'pointer-events-none opacity-40' : '',
                ]"
                v-html="link.label"
            />
        </div>
        </template>
    </div>
</template>
