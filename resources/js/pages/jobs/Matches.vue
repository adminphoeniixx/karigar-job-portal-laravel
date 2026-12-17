<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, BadgeCheck, Briefcase, Check, MapPin, Send, Sparkles, Star, Users } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { wageText } from '@/lib/utils';

// The app's "View matched karigars" on the web (QA 17 Dec 2026): available
// karigars who fit this job and have not applied, each one an Invite away.
interface MatchedWorker {
    id: number;
    user_id: number;
    name: string | null;
    avatar_url: string | null;
    skills: string[];
    city: string | null;
    experience_years: number | null;
    expected_wage: string | null;
    wage_type: string | null;
    verified: boolean;
    rating: number;
    location_label?: string | null;
    distance_label?: string | null;
    unlocked_by_count: number;
    invited: boolean;
}

const props = defineProps<{
    job: { id: number; title: string; city: string | null; category: string | null; open: boolean };
    workers: MatchedWorker[];
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'My Jobs', href: '/employer/jobs' }, { title: 'Matched karigars', href: '#' }] } });

const sending = ref<number | null>(null);
const invite = (w: MatchedWorker) => {
    sending.value = w.user_id;
    router.post(`/employer/jobs/${props.job.id}/invite`, { worker_id: w.user_id }, { preserveScroll: true, onFinish: () => (sending.value = null) });
};
</script>

<template>
    <Head :title="`Matched karigars · ${job.title}`" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <Link :href="`/employer/jobs/${job.id}/applicants`" class="inline-flex items-center gap-1.5 text-sm font-medium text-muted-foreground transition hover:text-foreground">
            <ArrowLeft class="size-4" /> Applicants of {{ job.title }}
        </Link>

        <PageHeader
            :icon="Sparkles"
            title="Matched karigars"
            :description="`Available karigars who fit ${job.title}${job.city ? ` in ${job.city}` : ''} and have not applied yet. Invite them to apply.`"
        />

        <p v-if="!job.open" class="rounded-xl bg-amber-500/10 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-500/20 dark:text-amber-200">
            This job is not taking applications (closed, expired or paused), so nobody can be invited to it.
        </p>

        <div v-if="workers.length === 0" class="rounded-2xl border bg-card px-6 py-16 text-center shadow-sm">
            <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-muted text-muted-foreground"><Users class="size-7" /></div>
            <p class="mt-4 font-medium">No matching karigars right now</p>
            <p class="mt-1 text-sm text-muted-foreground">Try the Karigar Database for a wider search.</p>
            <Link href="/employer/workers" class="mt-4 inline-flex rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted">Open Karigar Database</Link>
        </div>

        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <div v-for="w in workers" :key="w.id" class="flex flex-col rounded-2xl border bg-card p-5 shadow-sm">
                <div class="flex items-center gap-3">
                    <img v-if="w.avatar_url" :src="w.avatar_url" alt="" class="size-12 rounded-xl object-cover" />
                    <div v-else class="flex size-12 items-center justify-center rounded-xl bg-orange-500/10 text-lg font-bold text-orange-600">{{ (w.name ?? '?').charAt(0) }}</div>
                    <div class="min-w-0 flex-1">
                        <Link :href="`/employer/workers/${w.id}`" class="flex items-center gap-1.5 font-semibold hover:underline">
                            <span class="truncate">{{ w.name }}</span>
                            <BadgeCheck v-if="w.verified" class="size-4 shrink-0 text-emerald-600" />
                        </Link>
                        <p class="flex items-center gap-1 text-xs text-muted-foreground">
                            <MapPin class="size-3" /> {{ w.distance_label ? `${w.distance_label} · ` : '' }}{{ w.location_label || w.city || '—' }}
                        </p>
                    </div>
                    <span v-if="w.rating > 0" class="inline-flex items-center gap-0.5 text-xs font-semibold text-amber-500"><Star class="size-3.5" fill="currentColor" /> {{ w.rating.toFixed(1) }}</span>
                </div>
                <div class="mt-3 flex flex-wrap gap-1">
                    <span v-for="s in w.skills.slice(0, 5)" :key="s" class="rounded-md bg-muted px-2 py-0.5 text-[11px] text-muted-foreground">{{ s }}</span>
                </div>
                <p class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                    <span v-if="w.experience_years !== null" class="inline-flex items-center gap-1"><Briefcase class="size-3" /> {{ w.experience_years }} yrs</span>
                    <span v-if="w.expected_wage">{{ wageText(w.expected_wage, null, w.wage_type) }}</span>
                    <span v-if="w.unlocked_by_count > 0">{{ w.unlocked_by_count }} HR{{ w.unlocked_by_count === 1 ? '' : 's' }} unlocked</span>
                </p>
                <div class="mt-auto flex gap-2 pt-4">
                    <Link :href="`/employer/workers/${w.id}`" class="flex-1 rounded-xl border px-3 py-2 text-center text-sm font-semibold transition hover:bg-muted">View profile</Link>
                    <button
                        v-if="w.invited"
                        disabled
                        class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-emerald-500/10 px-3 py-2 text-sm font-semibold text-emerald-700 dark:text-emerald-300"
                    >
                        <Check class="size-4" /> Invited
                    </button>
                    <button
                        v-else
                        :disabled="!job.open || sending === w.user_id"
                        class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-orange-600 px-3 py-2 text-sm font-semibold text-white transition hover:bg-orange-700 disabled:opacity-50"
                        @click="invite(w)"
                    >
                        <Send class="size-4" /> Invite
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
