<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, BadgeCheck, Briefcase, Check, KeyRound, Mail, MapPin, Phone, RotateCcw, Send, Star, ThumbsDown, UserRound, Users } from '@lucide/vue';
import { computed, ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { wageText } from '@/lib/utils';

interface Review {
    rating: number;
    comment: string | null;
    reviewer: string;
    created_at: string;
}

const props = defineProps<{
    worker: {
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
        available: boolean;
        location_label: string | null;
        distance_label: string | null;
        distance_approx: boolean;
        unlocked_by_count: number;
        rejected: boolean;
        phone: string | null;
        email: string | null;
        contact_unlocked: boolean;
        can_unlock: boolean;
    };
    unlocks: { used: number; limit: number; remaining: number | null };
    reviews: { average: number; count: number; items: Review[] } | null;
    // The employer's live jobs, for "Invite to a job".
    inviteJobs: { id: number; title: string; city: string | null; invited: boolean; applied: boolean }[];
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Find Karigars', href: '/employer/workers' }, { title: 'Profile', href: '#' }] } });

const unlocksLeft = computed(() => props.unlocks.remaining);

const unlocking = ref(false);
const unlock = () => {
    unlocking.value = true;
    router.post(`/employer/workers/${props.worker.id}/unlock`, {}, { preserveScroll: true, onFinish: () => (unlocking.value = false) });
};

// Not interested: free, no unlock spent.
const rejecting = ref(false);
const toggleReject = () => {
    rejecting.value = true;
    const done = { preserveScroll: true, onFinish: () => (rejecting.value = false) };

    if (props.worker.rejected) {
        router.delete(`/employer/workers/${props.worker.id}/reject`, done);
    } else {
        router.post(`/employer/workers/${props.worker.id}/reject`, {}, done);
    }
};

// ── Invite to a job, as in the app (QA 17 Dec 2026) ──
const inviteOpen = ref(false);
const inviteJobId = ref<number | null>(null);
const inviteMessage = ref('');
const inviting = ref(false);
const invitable = computed(() => props.inviteJobs.filter((j) => !j.invited && !j.applied));
const openInvite = () => {
    inviteJobId.value = invitable.value[0]?.id ?? null;
    inviteMessage.value = '';
    inviteOpen.value = true;
};
const sendInvite = () => {
    if (inviteJobId.value === null) return;
    inviting.value = true;
    router.post(
        `/employer/jobs/${inviteJobId.value}/invite`,
        { worker_id: props.worker.user_id, message: inviteMessage.value.trim() || null },
        { preserveScroll: true, onSuccess: () => (inviteOpen.value = false), onFinish: () => (inviting.value = false) },
    );
};
</script>

<template>
    <Head :title="worker.name ?? 'Karigar'" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <Link href="/employer/workers" class="inline-flex items-center gap-1.5 text-sm font-medium text-muted-foreground transition hover:text-foreground">
            <ArrowLeft class="size-4" /> Back to directory
        </Link>

        <div class="grid gap-6 lg:grid-cols-3">
            <!-- Main -->
            <div class="lg:col-span-2">
                <div class="rounded-2xl border bg-card p-6 shadow-sm">
                    <div class="flex items-center gap-4">
                        <img v-if="worker.avatar_url" :src="worker.avatar_url" alt="" class="size-16 rounded-2xl object-cover" />
                        <div v-else class="flex size-16 items-center justify-center rounded-2xl bg-primary text-white"><UserRound class="size-8" /></div>
                        <div>
                            <div class="flex items-center gap-2">
                                <h1 class="text-2xl font-bold tracking-tight">{{ worker.name }}</h1>
                                <span v-if="worker.available" class="inline-flex items-center gap-1 rounded-full bg-orange-500/10 px-2 py-0.5 text-xs font-semibold text-orange-600 dark:text-orange-300"><BadgeCheck class="size-3" /> Available</span>
                            </div>
                            <div class="mt-1 flex items-center gap-3 text-sm text-muted-foreground">
                                <span class="inline-flex items-center gap-1">
                                    <MapPin class="size-3.5" />
                                    <span
                                        v-if="worker.distance_label"
                                        class="font-semibold text-foreground"
                                        :title="worker.distance_approx ? 'Approximate: the karigar has not set their area yet' : undefined"
                                    >{{ worker.distance_label }} ·</span>
                                    {{ worker.location_label || [worker.city, worker.state].filter(Boolean).join(', ') || '—' }}
                                </span>
                                <span v-if="reviews && reviews.count" class="inline-flex items-center gap-0.5 text-amber-500"><Star class="size-3.5" fill="currentColor" /> {{ reviews.average }} ({{ reviews.count }})</span>
                            </div>
                        </div>
                    </div>

                    <p v-if="worker.bio" class="mt-5 whitespace-pre-line text-sm leading-relaxed text-muted-foreground">{{ worker.bio }}</p>

                    <div v-if="worker.skills.length" class="mt-5">
                        <h2 class="mb-2 flex items-center gap-2 text-sm font-semibold"><Briefcase class="size-4 text-orange-600" /> Skills</h2>
                        <div class="flex flex-wrap gap-1.5">
                            <span v-for="s in worker.skills" :key="s" class="rounded-full bg-muted px-3 py-1 text-xs font-medium text-muted-foreground">{{ s }}</span>
                        </div>
                    </div>

                    <div class="mt-5 grid gap-3 sm:grid-cols-2">
                        <div class="rounded-xl border p-3">
                            <div class="text-xs text-muted-foreground">Experience</div>
                            <div class="font-semibold">{{ worker.experience_years != null ? worker.experience_years + ' years' : '—' }}</div>
                        </div>
                        <div class="rounded-xl border p-3">
                            <div class="text-xs text-muted-foreground">Expected wage</div>
                            <div class="font-semibold">{{ wageText(worker.expected_wage, null, worker.wage_type) ?? '—' }}</div>
                        </div>
                    </div>
                </div>

                <!-- Reviews -->
                <div v-if="reviews && reviews.items.length" class="mt-6 rounded-2xl border bg-card p-6 shadow-sm">
                    <h2 class="mb-4 text-lg font-semibold">Reviews</h2>
                    <div class="space-y-4">
                        <div v-for="(r, i) in reviews.items" :key="i" class="border-b pb-4 last:border-0 last:pb-0">
                            <div class="flex items-center justify-between">
                                <span class="font-medium">{{ r.reviewer }}</span>
                                <span class="inline-flex items-center gap-0.5 text-amber-500"><Star class="size-3.5" fill="currentColor" /> {{ r.rating }}</span>
                            </div>
                            <p v-if="r.comment" class="mt-1 text-sm text-muted-foreground">{{ r.comment }}</p>
                            <p class="mt-1 text-xs text-muted-foreground/70">{{ r.created_at }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Contact card -->
            <div>
                <div class="rounded-2xl border bg-card p-6 shadow-sm">
                    <h2 class="text-sm font-semibold">Contact</h2>
                    <div v-if="worker.contact_unlocked" class="mt-3 space-y-2 text-sm">
                        <p v-if="worker.email" class="inline-flex items-center gap-2"><Mail class="size-4 text-orange-600" /> {{ worker.email }}</p>
                        <p v-if="worker.phone" class="inline-flex items-center gap-2"><Phone class="size-4 text-orange-600" /> {{ worker.phone }}</p>
                    </div>
                    <div v-else-if="worker.can_unlock" class="mt-3">
                        <p class="text-sm text-muted-foreground">
                            Unlocking reveals this karigar's number and uses one contact unlock.
                            <template v-if="unlocksLeft !== null">You have {{ unlocksLeft }} left.</template>
                        </p>
                        <button
                            type="button"
                            :disabled="unlocking"
                            class="mt-3 inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90 disabled:opacity-60"
                            @click="unlock"
                        >
                            <KeyRound class="size-4" /> Unlock contact
                        </button>
                    </div>
                    <div v-else class="mt-3">
                        <p class="text-sm text-muted-foreground">Subscribe to a plan to unlock karigar contacts.</p>
                        <Link href="/subscription#database" class="mt-3 inline-flex rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted">View plans</Link>
                    </div>

                    <p v-if="worker.unlocked_by_count > 0" class="mt-4 inline-flex items-center gap-1.5 text-xs text-muted-foreground">
                        <Users class="size-3.5" /> {{ worker.unlocked_by_count }} HR{{ worker.unlocked_by_count === 1 ? '' : 's' }} unlocked this karigar
                    </p>

                    <!-- Invite to apply for one of the employer's live jobs -->
                    <div v-if="worker.available && !worker.rejected" class="mt-4 border-t pt-4">
                        <button
                            v-if="invitable.length"
                            type="button"
                            class="inline-flex w-full items-center justify-center gap-1.5 rounded-xl bg-orange-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-orange-700"
                            @click="openInvite"
                        >
                            <Send class="size-4" /> Invite to a job
                        </button>
                        <p v-else-if="inviteJobs.length" class="text-center text-xs text-muted-foreground">Already invited to (or applied for) all your live jobs.</p>
                        <p v-else class="text-center text-xs text-muted-foreground">
                            Post a job to invite this karigar.
                            <Link href="/employer/jobs/create" class="font-semibold text-primary hover:underline">Post a job</Link>
                        </p>
                        <ul v-if="inviteJobs.some((j) => j.invited || j.applied)" class="mt-3 space-y-1 text-xs text-muted-foreground">
                            <li v-for="j in inviteJobs.filter((j) => j.invited || j.applied)" :key="j.id" class="flex items-center gap-1.5">
                                <Check class="size-3.5 text-emerald-600" /> {{ j.applied ? 'Applied' : 'Invited' }}: {{ j.title }}
                            </li>
                        </ul>
                    </div>

                    <div class="mt-4 border-t pt-4">
                        <button
                            type="button"
                            :disabled="rejecting"
                            class="inline-flex w-full items-center justify-center gap-1.5 rounded-xl border px-4 py-2 text-sm font-medium transition disabled:opacity-60"
                            :class="worker.rejected ? 'hover:bg-muted' : 'text-muted-foreground hover:border-rose-500/40 hover:bg-rose-500/10 hover:text-rose-600'"
                            @click="toggleReject"
                        >
                            <template v-if="worker.rejected"><RotateCcw class="size-4" /> Rejected · bring back</template>
                            <template v-else><ThumbsDown class="size-4" /> Not interested</template>
                        </button>
                        <p v-if="!worker.rejected" class="mt-2 text-center text-xs text-muted-foreground">Free: no unlock is used, and they leave your search.</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Invite popup -->
        <div v-if="inviteOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="inviteOpen = false">
            <div class="w-full max-w-md rounded-2xl border bg-card p-6 shadow-xl">
                <h3 class="text-lg font-semibold">Invite {{ worker.name }} to apply</h3>
                <p class="mt-1 text-sm text-muted-foreground">They get a notification with the job. No contact unlock is used.</p>
                <div class="mt-4 max-h-60 space-y-2 overflow-y-auto">
                    <label
                        v-for="j in invitable"
                        :key="j.id"
                        class="flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-2.5 text-sm transition"
                        :class="inviteJobId === j.id ? 'border-orange-500 bg-orange-500/5' : 'hover:bg-muted'"
                    >
                        <input v-model="inviteJobId" type="radio" :value="j.id" class="accent-orange-600" />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium">{{ j.title }}</span>
                            <span v-if="j.city" class="text-xs text-muted-foreground">{{ j.city }}</span>
                        </span>
                    </label>
                </div>
                <label for="invite-msg" class="mt-4 block text-xs font-semibold text-muted-foreground">Message (optional)</label>
                <textarea id="invite-msg" v-model="inviteMessage" rows="2" maxlength="500" placeholder="e.g. Your work looks great, please apply" class="mt-1 w-full rounded-xl border bg-background px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40"></textarea>
                <div class="mt-5 flex justify-end gap-2">
                    <button class="rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted" @click="inviteOpen = false">Cancel</button>
                    <button :disabled="inviteJobId === null || inviting" class="inline-flex items-center gap-1.5 rounded-xl bg-orange-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-orange-700 disabled:opacity-50" @click="sendInvite">
                        <Send class="size-4" /> Send invite
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
