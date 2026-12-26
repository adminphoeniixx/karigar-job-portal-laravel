<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Ban, BriefcaseBusiness, CalendarDays, Check, Link2, LoaderCircle, MapPin, Pencil, Phone, Plus, RotateCcw, Search, ShieldCheck, Trash2, Users, UsersRound, X } from '@lucide/vue';
import { onUnmounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/PageHeader.vue';

interface Job {
    id: number;
    title: string;
    status: 'draft' | 'active' | 'closed';
    // The safety check: checking (queued, a draft until it decides), held
    // for an admin (pending), or passed/turned down. Null: never checked.
    moderation_status: 'checking' | 'pending' | 'approved' | 'rejected' | null;
    moderation_note: string | null;
    // How it was checked: the AI read it, or only the phrase list ran.
    moderation_method: 'ai' | 'phrases' | null;
    moderated_at: string | null;
    city: string | null;
    state: string | null;
    vacancies: number;
    created_at: string;
    expires_at: string | null;
    contact_mode: 'apply' | 'call' | 'both';
    applications_count: number;
}

const props = defineProps<{
    jobs: { data: Job[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { q?: string; status?: string };
    hiringPaused: boolean;
}>();

const { t } = useI18n();

defineOptions({ layout: { breadcrumbs: [{ title: 'My Jobs', href: '/employer/jobs' }] } });

const statusPill: Record<string, string> = {
    active: 'bg-orange-500/10 text-orange-600 ring-orange-500/20 dark:text-orange-300',
    closed: 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300',
    draft: 'bg-muted text-muted-foreground ring-border',
};

const form = reactive({
    q: props.filters.q ?? '',
    status: props.filters.status ?? '',
});

let timer: ReturnType<typeof setTimeout> | undefined;

const run = () => {
    const params = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== ''));
    router.get('/employer/jobs', params, { preserveState: true, preserveScroll: true, replace: true, only: ['jobs', 'filters'] });
};

watch(
    () => ({ ...form }),
    () => {
        clearTimeout(timer);
        timer = setTimeout(run, 350);
    },
);

const clearFilters = () => {
    form.q = '';
    form.status = '';
};

const fmtDate = (iso: string | null): string =>
    iso ? new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) : '—';

const isExpired = (job: Job): boolean => job.status !== 'draft' && !!job.expires_at && new Date(job.expires_at).getTime() <= Date.now();

// A closed or expired job can go live again as a fresh copy (a new job post).
const canRepost = (job: Job): boolean => job.status === 'closed' || (job.status === 'active' && isExpired(job));
const repost = (id: number) => {
    router.post(`/employer/jobs/${id}/repost`, {}, { preserveScroll: true });
};

// While a safety check runs, look again every few seconds so the row turns
// live (or "Under review") by itself.
let poll: ReturnType<typeof setInterval> | undefined;

watch(
    () => props.jobs.data.some((job) => job.moderation_status === 'checking'),
    (checking) => {
        clearInterval(poll);
        poll = checking ? setInterval(() => router.reload({ only: ['jobs'] }), 4000) : undefined;
    },
    { immediate: true },
);

onUnmounted(() => clearInterval(poll));

const checkedTitle = (job: Job): string =>
    t(job.moderation_method === 'phrases' ? 'myJobs.basicCheckedOn' : 'myJobs.aiCheckedOn', {
        date: job.moderated_at ? new Date(job.moderated_at).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '—',
    });

// As in the app (QA 17 Dec 2026): copy the public job link to share on
// WhatsApp, and close a live job without opening the edit form.
const copied = ref<number | null>(null);
const copyLink = async (job: Job) => {
    const url = `${window.location.origin}/jobs/${job.id}`;
    try {
        await navigator.clipboard.writeText(url);
    } catch {
        window.prompt(t('myJobs.copyLinkPrompt'), url);
        return;
    }
    copied.value = job.id;
    setTimeout(() => (copied.value = copied.value === job.id ? null : copied.value), 2000);
};
const canClose = (job: Job): boolean => job.status === 'active' && job.moderation_status !== 'checking' && !isExpired(job);
const close = (job: Job) => {
    if (window.confirm(t('myJobs.closeConfirm', { title: job.title }))) {
        router.post(`/employer/jobs/${job.id}/close`, {}, { preserveScroll: true });
    }
};

const destroy = (id: number) => {
    if (window.confirm(t('myJobs.deleteConfirm'))) {
        router.delete(`/employer/jobs/${id}`, { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="My Jobs" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader :icon="BriefcaseBusiness" :title="$t('myJobs.title')" :description="$t('myJobs.subtitle')">
            <template #action>
                <Link
                    href="/employer/jobs/create"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-orange-600/25 transition hover:opacity-90 active:scale-95"
                >
                    <Plus class="size-4" /> {{ $t('jobs.postJob') }}
                </Link>
            </template>
        </PageHeader>

        <!-- The job plan ran out: live jobs are paused until it is renewed. -->
        <div v-if="hiringPaused" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-400/40 bg-amber-500/10 p-4 text-sm text-amber-700 dark:text-amber-300">
            <span>{{ $t('myJobs.pausedInfo') }}</span>
            <Link href="/subscription" class="shrink-0 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white">{{ $t('myJobs.renewPlan') }}</Link>
        </div>

        <!-- Filters -->
        <div class="flex flex-wrap items-center gap-2 rounded-2xl border bg-card p-3 shadow-sm">
            <div class="flex min-w-52 flex-1 items-center gap-2 rounded-xl bg-accent px-3">
                <Search class="size-4 text-accent-foreground/70" />
                <input
                    v-model="form.q"
                    type="text"
                    :placeholder="$t('myJobs.searchPlaceholder')"
                    class="flex-1 bg-transparent py-2 text-sm outline-none placeholder:text-muted-foreground"
                />
            </div>
            <select
                v-model="form.status"
                class="h-9 rounded-xl border bg-background px-3 text-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-500/20"
            >
                <option value="">{{ $t('myJobs.allStatuses') }}</option>
                <option value="active">{{ $t('status.active') }}</option>
                <option value="draft">{{ $t('status.draft') }}</option>
                <option value="closed">{{ $t('status.closed') }}</option>
                <option value="expired">{{ $t('status.expired') }}</option>
            </select>
            <button
                v-if="form.q || form.status"
                type="button"
                class="inline-flex h-9 items-center gap-1 rounded-xl border px-3 text-sm text-muted-foreground transition hover:bg-muted"
                @click="clearFilters"
            >
                <X class="size-4" /> {{ $t('common.clear') }}
            </button>
        </div>

        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div class="overflow-x-auto">
                <!-- On a phone each job is a card: title and status, then its buttons. -->
                <table class="w-full text-sm max-md:block">
                    <thead class="bg-muted/40 text-left text-xs uppercase tracking-wide text-muted-foreground max-md:hidden">
                        <tr>
                            <th class="px-3 py-3 font-medium xl:px-5">{{ $t('myJobs.titleCol') }}</th>
                            <th class="hidden px-3 py-3 font-medium md:table-cell xl:px-5">{{ $t('common.location') }}</th>
                            <th class="px-3 py-3 font-medium xl:px-5">{{ $t('jobs.applicants') }}</th>
                            <th class="hidden px-3 py-3 font-medium md:table-cell xl:px-5">{{ $t('jobs.posted') }}</th>
                            <th class="hidden px-3 py-3 font-medium md:table-cell xl:px-5">{{ $t('jobs.expires') }}</th>
                            <th class="px-3 py-3 font-medium xl:px-5">{{ $t('kyc.status') }}</th>
                            <th class="px-3 py-3 text-right font-medium xl:px-5">{{ $t('common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="max-md:block">
                        <tr
                            v-for="job in jobs.data"
                            :key="job.id"
                            class="border-t transition hover:bg-muted/30 max-md:grid max-md:grid-cols-[minmax(0,1fr)_auto] max-md:gap-x-3 max-md:gap-y-2 max-md:px-4 max-md:py-3.5 max-md:first:border-t-0"
                        >
                            <td class="py-3.5 max-md:p-0 md:min-w-40 md:px-3 xl:px-5">
                                <div class="flex flex-wrap items-center gap-1.5 font-medium">
                                    {{ job.title }}
                                    <span
                                        v-if="job.contact_mode !== 'apply'"
                                        class="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-semibold text-emerald-600 ring-1 ring-inset ring-emerald-500/20 dark:text-emerald-300"
                                        :title="job.contact_mode === 'call' ? 'Karigars call you directly' : 'Karigars can call or apply'"
                                    >
                                        <Phone class="size-2.5" /> {{ job.contact_mode === 'call' ? $t('myJobs.directCall') : $t('myJobs.callApply') }}
                                    </span>
                                </div>
                                <div class="text-xs text-muted-foreground"><Users class="mr-0.5 inline size-3" /> {{ $t('jobs.vacancies') }}: {{ job.vacancies }}</div>
                                <!-- Phones: location and dates under the title instead of their own columns. -->
                                <div class="mt-0.5 text-xs text-muted-foreground md:hidden">
                                    <MapPin class="mr-0.5 inline size-3" /> {{ [job.city, job.state].filter(Boolean).join(', ') || '—' }}
                                </div>
                                <div class="mt-0.5 text-xs md:hidden" :class="isExpired(job) ? 'font-medium text-rose-600 dark:text-rose-400' : 'text-muted-foreground'">
                                    {{ $t('jobs.posted') }} {{ fmtDate(job.created_at) }}<template v-if="job.status !== 'draft'"> · {{ $t('jobs.expires') }} {{ fmtDate(job.expires_at) }}</template>
                                </div>
                            </td>
                            <td class="hidden px-3 py-3.5 text-muted-foreground md:table-cell xl:px-5">
                                <span class="inline-flex items-center gap-1">
                                    <MapPin class="size-3.5" />
                                    {{ [job.city, job.state].filter(Boolean).join(', ') || '—' }}
                                </span>
                            </td>
                            <td class="px-3 py-3.5 max-md:hidden xl:px-5">
                                <span class="inline-flex items-center gap-1 font-medium">
                                    <UsersRound class="size-3.5 text-orange-500" /> {{ job.applications_count }}
                                </span>
                            </td>
                            <td class="hidden px-3 py-3.5 whitespace-nowrap text-muted-foreground md:table-cell xl:px-5">
                                <span class="inline-flex items-center gap-1"><CalendarDays class="size-3.5" /> {{ fmtDate(job.created_at) }}</span>
                            </td>
                            <td class="hidden px-3 py-3.5 whitespace-nowrap md:table-cell xl:px-5" :class="isExpired(job) ? 'font-medium text-rose-600 dark:text-rose-400' : 'text-muted-foreground'">
                                <!-- A draft isn't live yet: its expiry means nothing so far. -->
                                {{ job.status === 'draft' ? '—' : fmtDate(job.expires_at) }}
                            </td>
                            <td class="py-3.5 max-md:p-0 max-md:text-right md:px-3 xl:px-5">
                                <span
                                    v-if="isExpired(job)"
                                    class="inline-flex items-center rounded-full bg-rose-500/10 px-2.5 py-0.5 text-xs font-semibold text-rose-600 ring-1 ring-inset ring-rose-500/20 dark:text-rose-300"
                                >
                                    {{ $t('status.expired') }}
                                </span>
                                <span
                                    v-else-if="job.moderation_status === 'checking'"
                                    class="inline-flex items-center gap-1 rounded-full bg-sky-500/10 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-500/20 dark:text-sky-300"
                                    :title="$t('myJobs.checkingHint')"
                                >
                                    <LoaderCircle class="size-3 animate-spin" /> {{ $t('status.checking') }}
                                </span>
                                <span
                                    v-else-if="job.moderation_status === 'pending' || job.moderation_status === 'rejected'"
                                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset"
                                    :class="job.moderation_status === 'pending' ? 'bg-sky-500/10 text-sky-700 ring-sky-500/20 dark:text-sky-300' : 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300'"
                                    :title="job.moderation_note ?? undefined"
                                >
                                    {{ job.moderation_status === 'pending' ? $t('status.underReview') : $t('status.notApproved') }}
                                </span>
                                <span
                                    v-else-if="hiringPaused && job.status === 'active'"
                                    class="inline-flex items-center rounded-full bg-amber-500/10 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-500/20 dark:text-amber-300"
                                >
                                    {{ $t('status.paused') }}
                                </span>
                                <span v-else class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ring-1 ring-inset" :class="statusPill[job.status]">
                                    {{ $t(`status.${job.status}`) }}
                                </span>
                                <!-- Passed the safety check: when, and whether the AI read it. -->
                                <div
                                    v-if="job.moderation_status === 'approved' && job.status === 'active' && !isExpired(job)"
                                    class="mt-1 inline-flex items-center gap-1 text-[11px] font-medium whitespace-nowrap"
                                    :class="job.moderation_method === 'phrases' ? 'text-muted-foreground' : 'text-emerald-700 dark:text-emerald-300'"
                                    :title="checkedTitle(job)"
                                >
                                    <ShieldCheck class="size-3" /> {{ job.moderation_method === 'phrases' ? $t('myJobs.basicChecked') : $t('myJobs.aiChecked') }}
                                </div>
                            </td>
                            <td class="py-3.5 max-md:col-span-2 max-md:p-0 md:px-3 xl:px-5">
                                <div class="flex flex-wrap items-center gap-1 max-md:-ml-2.5 md:justify-end [&>*]:whitespace-nowrap">
                                    <Link
                                        :href="`/employer/jobs/${job.id}/applicants`"
                                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-orange-600 transition hover:bg-orange-500/10 dark:text-orange-300"
                                    >
                                        <UsersRound class="size-3.5" /> {{ $t('jobs.applicants') }}<span class="md:hidden">({{ job.applications_count }})</span>
                                    </Link>
                                    <button
                                        v-if="canRepost(job)"
                                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-emerald-700 transition hover:bg-emerald-500/10 dark:text-emerald-300"
                                        @click="repost(job.id)"
                                    >
                                        <RotateCcw class="size-3.5" /> {{ $t('myJobs.repost') }}
                                    </button>
                                    <button
                                        v-if="job.status === 'active' && !isExpired(job)"
                                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                                        :title="$t('myJobs.copyLink')"
                                        @click="copyLink(job)"
                                    >
                                        <component :is="copied === job.id ? Check : Link2" class="size-3.5" /> {{ copied === job.id ? $t('myJobs.copied') : $t('myJobs.share') }}
                                    </button>
                                    <button
                                        v-if="canClose(job)"
                                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                                        @click="close(job)"
                                    >
                                        <Ban class="size-3.5" /> {{ $t('myJobs.close') }}
                                    </button>
                                    <Link
                                        v-if="job.moderation_status !== 'checking'"
                                        :href="`/employer/jobs/${job.id}/edit`"
                                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                                    >
                                        <Pencil class="size-3.5" /> {{ $t('common.edit') }}
                                    </Link>
                                    <button
                                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-rose-600 transition hover:bg-rose-500/10 dark:text-rose-400"
                                        @click="destroy(job.id)"
                                    >
                                        <Trash2 class="size-3.5" /> {{ $t('common.delete') }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="jobs.data.length === 0" class="max-md:block">
                            <td colspan="7" class="px-5 py-16 text-center max-md:block">
                                <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-muted text-muted-foreground">
                                    <BriefcaseBusiness class="size-7" />
                                </div>
                                <p class="mt-4 font-medium">{{ form.q || form.status ? $t('myJobs.noMatch') : $t('myJobs.noJobs') }}</p>
                                <p class="mt-1 text-sm text-muted-foreground">{{ form.q || form.status ? $t('myJobs.noMatchHint') : $t('myJobs.noJobsHint') }}</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
