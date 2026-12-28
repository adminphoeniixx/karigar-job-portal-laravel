<script setup lang="ts">
// The live board of the AI's KYC calls, above the lists: who is on the line or rung next, with
// a running clock, who follows, and the whole day as one strip where a bar is a call.
import { Link } from '@inertiajs/vue3';
import { AlertTriangle, PhoneCall, PhoneOutgoing } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AiCallDialog from '@/components/AiCallDialog.vue';
import KycCallNote from '@/components/KycCallNote.vue';
import { useAdminAccess } from '@/composables/useAdminAccess';
import { adminDateTime, adminDay } from '@/lib/adminDate';
import { minutes } from '@/lib/kycCall';

interface BoardCall {
    id: number;
    user: { id: number; name: string };
    name_missing: boolean;
    role: 'karigar' | 'employer';
    city: string | null;
    attempt: number;
    at: string;
}

type Result = 'positive' | 'neutral' | 'negative' | 'unclear' | 'missed' | 'failed' | 'live' | 'booked';

interface Board {
    now: string;
    on: boolean;
    window: { start: string; end: string };
    live: BoardCall | null;
    line_busy: boolean;
    // The AI has no voice, so no call goes out until it is back.
    voice_down: { since: string; no_credit: boolean; reason: string } | null;
    next: BoardCall[];
    booked: number;
    today: { id: number; user: { id: number; name: string }; at: string; result: Result; seconds: number | null }[];
}

const props = defineProps<{ rule: { on: boolean; text: string } | null; onCallsPage?: boolean }>();
// A call started or ended: the list under the board is out of date.
const emit = defineEmits<{ changed: [] }>();

const { canOpen } = useAdminAccess();
const allowed = computed(() => props.rule !== null && canOpen('verification_calls'));

const board = ref<Board | null>(null);
const stale = ref(false);
const clock = ref(Date.now());
// The server's clock, so a wrong clock on the admin's computer does not move the countdown.
let ahead = 0;
let lastAsked = 0;
let asking = false;
let timer: ReturnType<typeof setInterval> | undefined;

const load = async () => {
    if (asking) {
        return;
    }

    asking = true;
    lastAsked = Date.now();

    try {
        const res = await fetch('/admin/verification-calls/board', { headers: { Accept: 'application/json' } });

        if (!res.ok) {
            throw new Error(String(res.status));
        }

        const fresh: Board = await res.json();
        const state = (b: Board) => b.today.filter((c) => c.result !== 'booked').map((c) => c.id + c.result).join();
        const changed = board.value !== null && state(board.value) !== state(fresh);

        ahead = new Date(fresh.now).getTime() - Date.now();
        board.value = fresh;
        stale.value = false;

        if (changed) {
            emit('changed');
        }
    } catch {
        stale.value = true;
    } finally {
        asking = false;
    }
};

const tick = () => {
    clock.value = Date.now() + ahead;

    // Often around a call, seldom between two, never in a hidden tab.
    const near = board.value?.live || (next.value && secondsTo(next.value.at) < 5);

    if (!document.hidden && Date.now() - lastAsked > (near ? 5_000 : 20_000)) {
        void load();
    }
};

onMounted(() => {
    if (allowed.value) {
        void load();
        timer = setInterval(tick, 1000);
    }
});
onBeforeUnmount(() => clearInterval(timer));

const next = computed(() => board.value?.next[0] ?? null);
const following = computed(() => board.value?.next.slice(board.value.live ? 0 : 1, board.value.live ? 4 : 5) ?? []);
const secondsTo = (iso: string) => Math.round((new Date(iso).getTime() - clock.value) / 1000);

const spell = (seconds: number) => {
    const s = Math.max(0, seconds);
    const two = (n: number) => String(n).padStart(2, '0');

    return s >= 3600 ? `${Math.floor(s / 3600)}h ${two(Math.floor((s % 3600) / 60))}m` : `${two(Math.floor(s / 60))}:${two(s % 60)}`;
};

// "10:45 AM" today, with the day in front on any other.
const when = (iso: string) => {
    const [day, time] = adminDateTime(iso).split(', ');

    return day === adminDay(new Date(clock.value).toISOString()) ? time : `${day.slice(0, 6)}, ${time}`;
};

// The strip: minutes of the Indian day (India has no summer time).
const minuteOfDay = (ms: number) => (Math.floor(ms / 60_000) + 330) % 1440;
const hhmm = (v: string) => Number(v.slice(0, 2)) * 60 + Number(v.slice(3, 5));
const range = computed(() => {
    const at = (board.value?.today ?? []).map((c) => minuteOfDay(new Date(c.at).getTime()));

    return { from: Math.min(hhmm(board.value?.window.start ?? '10:00'), ...at), to: Math.max(hhmm(board.value?.window.end ?? '19:00'), ...at) + 5 };
});
const left = (minute: number) => ((minute - range.value.from) / (range.value.to - range.value.from)) * 100;
const nowAt = computed(() => left(minuteOfDay(clock.value)));
const hours = computed(() => {
    const list = [];

    for (let m = Math.ceil(range.value.from / 60) * 60; m < range.value.to; m += 60) {
        list.push({ left: left(m), label: `${(m / 60) % 12 || 12} ${m < 720 ? 'AM' : 'PM'}` });
    }

    return list;
});

const looks: Record<Result, { label: string; bar: string }> = {
    positive: { label: 'Positive', bar: 'bg-emerald-400' },
    neutral: { label: 'Neutral', bar: 'bg-amber-400' },
    negative: { label: 'Negative', bar: 'bg-rose-400' },
    unclear: { label: 'No clear answer', bar: 'bg-sky-400' },
    missed: { label: 'Not picked up', bar: 'bg-white/55' },
    failed: { label: 'Could not be placed', bar: 'bg-white/25' },
    live: { label: 'On the line', bar: 'bg-orange-400 animate-pulse motion-reduce:animate-none' },
    booked: { label: 'Booked', bar: 'bg-white/20' },
};
// A longer talk is a taller bar; a phone nobody took stays short.
const height = (c: Board['today'][number]) =>
    ['positive', 'neutral', 'negative', 'unclear'].includes(c.result) ? Math.min(100, 45 + (c.seconds ?? 0) / 4) : c.result === 'live' ? 100 : c.result === 'booked' ? 12 : 28;
const counts = computed(() =>
    (Object.keys(looks) as Result[])
        .map((key) => ({ key, ...looks[key], n: board.value?.today.filter((c) => c.result === key).length ?? 0 }))
        .filter((c) => c.n > 0 || ['positive', 'neutral', 'negative'].includes(c.key)),
);

const opened = ref<{ id: number; name: string } | null>(null);
const press = (c: Board['today'][number]) => {
    if (c.result !== 'booked') {
        opened.value = c.user;
    }
};
</script>

<template>
    <KycCallNote v-if="!allowed || (board && !board.on && !board.live && !next && !board.today.length)" :rule="rule" />

    <section v-else class="overflow-hidden rounded-2xl bg-sidebar text-white shadow-sm" aria-label="AI calls, live">
        <div v-if="board?.voice_down" role="alert" class="flex items-start gap-3 bg-rose-600 px-5 py-4 text-sm md:px-6">
            <AlertTriangle class="mt-0.5 size-5 shrink-0" />
            <div>
                <p class="font-semibold">
                    {{ board.voice_down.no_credit ? 'AI calls are stopped: the voice company (Inworld) has no credit left' : 'AI calls are stopped: the AI’s voice is not working' }}
                </p>
                <p class="mt-0.5 text-white/90">
                    Since {{ when(board.voice_down.since) }}. Nobody is being rung, and the booked calls keep their place.
                    {{ board.voice_down.no_credit ? 'Add credit in the Inworld account whose key the calls use.' : `The voice company answered: ${board.voice_down.reason || 'nothing'}.` }}
                    The voice is tried again every 10 minutes in calling hours, and calls start again by themselves once it works.
                </p>
            </div>
        </div>
        <div class="grid lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
            <!-- Now, or next -->
            <div class="flex min-h-40 flex-col justify-center gap-1 p-5 md:p-6">
                <div v-if="!board" class="text-sm text-white/60">{{ stale ? 'The live calls could not be loaded. Trying again…' : 'Loading the live calls…' }}</div>

                <template v-else-if="board.live">
                    <div class="flex items-center gap-2 text-sm font-semibold text-orange-300">
                        <PhoneCall class="size-4" /> On the line now
                        <span class="flex h-4 items-end gap-0.5" aria-hidden="true">
                            <span v-for="i in 5" :key="i" class="wave w-0.5 rounded-full bg-orange-300" :style="{ animationDelay: `${i * 0.13}s` }" />
                        </span>
                    </div>
                    <div class="mt-1 flex flex-wrap items-end justify-between gap-x-6 gap-y-1">
                        <Link :href="`/admin/${board.live.role}s/${board.live.user.id}`" class="min-w-0 text-2xl font-bold break-words hover:underline md:text-3xl">{{ board.live.user.name }}</Link>
                        <div class="text-4xl font-bold tabular-nums md:text-5xl">{{ spell(-secondsTo(board.live.at)) }}</div>
                    </div>
                    <p class="text-sm text-white/60">
                        <span v-if="board.live.name_missing" class="font-medium text-amber-300">Name not filled yet · </span>{{ [board.live.role === 'employer' ? 'Employer' : 'Karigar', board.live.city, `try ${board.live.attempt}`].filter(Boolean).join(' · ') }} · since {{ when(board.live.at) }}
                    </p>
                </template>

                <template v-else-if="next">
                    <div class="flex items-center gap-2 text-sm font-semibold text-orange-300"><PhoneOutgoing class="size-4" /> Next call goes to</div>
                    <div class="mt-1 flex flex-wrap items-end justify-between gap-x-6 gap-y-1">
                        <Link :href="`/admin/${next.role}s/${next.user.id}`" class="min-w-0 text-2xl font-bold break-words hover:underline md:text-3xl">{{ next.user.name }}</Link>
                        <div v-if="secondsTo(next.at) > 0" class="text-4xl font-bold tabular-nums md:text-5xl">{{ spell(secondsTo(next.at)) }}</div>
                        <div v-else class="text-xl font-bold">{{ board.line_busy ? 'Waiting for the line' : 'Dialling…' }}</div>
                    </div>
                    <p class="text-sm text-white/60">
                        <span v-if="next.name_missing" class="font-medium text-amber-300">Name not filled yet · </span>{{ [next.role === 'employer' ? 'Employer' : 'Karigar', next.city, `try ${next.attempt}`].filter(Boolean).join(' · ') }} · at {{ when(next.at) }}
                        <template v-if="board.line_busy"> · an employer's AI call is on the line</template>
                    </p>
                </template>

                <template v-else>
                    <div class="text-2xl font-bold">No call is booked</div>
                    <p class="text-sm text-white/60">{{ board.on ? 'The next sign-up without KYC is booked by itself.' : 'Automatic calls are off.' }}</p>
                </template>
            </div>

            <!-- Who follows -->
            <div class="border-t border-white/10 p-5 md:p-6 lg:border-t-0 lg:border-l">
                <div class="flex items-baseline justify-between gap-3 text-sm">
                    <h2 class="font-semibold">After that</h2>
                    <span v-if="board" class="text-white/60">{{ board.booked }} booked in all</span>
                </div>
                <ol class="mt-3 space-y-2 text-sm">
                    <li v-for="c in following" :key="c.id" class="flex items-center gap-3">
                        <span class="w-28 shrink-0 text-white/60 tabular-nums">{{ when(c.at) }}</span>
                        <Link :href="`/admin/${c.role}s/${c.user.id}`" class="min-w-0 flex-1 truncate font-medium hover:underline">{{ c.user.name }}</Link>
                        <span class="hidden max-w-32 truncate text-white/60 sm:block">{{ c.name_missing ? 'No name yet' : c.role === 'employer' ? 'Employer' : c.city }}</span>
                        <span v-if="c.attempt > 1" class="shrink-0 rounded-full bg-white/10 px-2 py-0.5 text-xs">try {{ c.attempt }}</span>
                    </li>
                    <li v-if="board && !following.length" class="text-white/60">Nobody else is waiting.</li>
                </ol>
            </div>
        </div>

        <!-- The day: one bar, one call -->
        <div v-if="board" class="border-t border-white/10 px-5 pt-4 pb-3 md:px-6">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-white/70">
                <span class="text-sm font-semibold text-white">Today</span>
                <span v-for="c in counts" :key="c.key" class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full" :class="c.bar" />{{ c.label }} <span class="font-semibold text-white tabular-nums">{{ c.n }}</span></span>
                <span v-if="stale" class="text-amber-300">Not up to date, trying again…</span>
                <Link v-if="!onCallsPage" href="/admin/verification-calls" class="ml-auto font-medium text-orange-300 hover:underline">Calls and timing</Link>
            </div>
            <div class="overflow-x-auto pb-1 lg:overflow-visible">
                <div class="relative mt-3 h-20 min-w-160">
                    <div class="absolute inset-x-0 top-0 bottom-5 border-b border-white/15">
                        <button
                            v-for="c in board.today"
                            :key="c.id"
                            type="button"
                            class="group absolute bottom-0 flex h-full w-[0.8%] min-w-1.5 items-end px-px"
                            :class="c.result === 'booked' ? 'cursor-default' : 'cursor-pointer'"
                            :style="{ left: `${left(minuteOfDay(new Date(c.at).getTime()))}%` }"
                            :title="`${c.user.name} · ${when(c.at)} · ${looks[c.result].label}${c.seconds ? ` · ${minutes(c.seconds)}` : ''}`"
                            :aria-label="`${c.user.name}, ${when(c.at)}, ${looks[c.result].label}`"
                            :tabindex="c.result === 'booked' ? -1 : 0"
                            @click="press(c)"
                        >
                            <span class="w-full rounded-t-sm transition group-hover:brightness-125" :class="looks[c.result].bar" :style="{ height: `${height(c)}%` }" />
                        </button>
                        <span v-if="nowAt >= 0 && nowAt <= 100" class="pointer-events-none absolute inset-y-0 w-px bg-orange-400" :style="{ left: `${nowAt}%` }" />
                    </div>
                    <span v-for="h in hours" :key="h.label" class="absolute bottom-0 text-[11px] whitespace-nowrap text-white/50" :class="h.left > 94 && '-translate-x-full'" :style="{ left: `${h.left}%` }">{{ h.label }}</span>
                </div>
            </div>
            <details v-if="rule && !onCallsPage" class="mt-1 text-xs text-white/60">
                <summary class="w-fit cursor-pointer hover:text-white">When do the calls go?</summary>
                <p class="mt-1 max-w-4xl">{{ rule.text }}</p>
            </details>
        </div>

        <AiCallDialog v-if="opened" :key="opened.id" :person="opened" @close="opened = null" />
    </section>
</template>

<style scoped>
.wave {
    height: 100%;
    transform-origin: bottom;
    animation: wave 0.9s ease-in-out infinite alternate;
}

@keyframes wave {
    from {
        transform: scaleY(0.25);
    }
}

@media (prefers-reduced-motion: reduce) {
    .wave {
        animation: none;
    }
}
</style>
