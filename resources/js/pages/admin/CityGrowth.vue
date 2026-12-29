<script setup lang="ts">
// Which cities have karigars enough to run ads for job posts, recommended by the
// system: Start ads → mark the ad as started → see the employers and jobs it brought.
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Check, Copy, MapPinned, Megaphone } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useAdminAccess } from '@/composables/useAdminAccess';

type Status = 'ready' | 'ad_running' | 'close' | 'growing' | 'served';

interface City {
    state: string;
    city: string;
    nearby: string[];
    karigars: number;
    new_karigars: number;
    kyc_pending: number;
    kyc_missing: number;
    crafts: { name: string; count: number }[];
    employers: number;
    open_jobs: number;
    missing: number;
    days_left: number | null;
    status: Status;
    ad: { since: string; employers: number; jobs: number } | null;
    ad_text: string;
}

const props = defineProps<{ cities: City[]; target: number; nearKm: number; karigarsPerJob: number; kycAsked: boolean }>();

defineOptions({ layout: { breadcrumbs: [{ title: 'City Growth', href: '/admin/city-growth' }] } });

const { canManage } = useAdminAccess();

const ready = computed(() => props.cities.filter((c) => c.status === 'ready'));
const running = computed(() => props.cities.filter((c) => c.status === 'ad_running'));
const rest = computed(() => props.cities.filter((c) => !['ready', 'ad_running'].includes(c.status)));

const num = (n: number) => n.toLocaleString('en-IN');
const count = (n: number, one: string, many: string) => `${num(n)} ${n === 1 ? one : many}`;
const id = (c: City) => `${c.state}|${c.city}`;
// Only verified karigars may apply, so only they count; everyone does while no KYC is asked for.
const verified = computed(() => (props.kycAsked ? 'verified ' : ''));
const karigars = (n: number) => count(n, `${verified.value}karigar`, `${verified.value}karigars`);
const share = (c: City) => Math.min(100, Math.round((c.karigars / props.target) * 100));

const form = useForm({ target: props.target });
const saveTarget = () => form.post('/admin/city-growth/target', { preserveScroll: true });

const busy = ref('');
const setAd = (c: City, on: boolean) =>
    router.post('/admin/city-growth/ad', { state: c.state, city: c.city, running: on }, {
        preserveScroll: true,
        onStart: () => (busy.value = id(c)),
        onFinish: () => (busy.value = ''),
    });

const copied = ref('');
const copy = async (c: City) => {
    await navigator.clipboard.writeText(c.ad_text);
    copied.value = id(c);
    setTimeout(() => (copied.value = ''), 2000);
};

const note = (c: City) => {
    if (c.status === 'served') return 'Enough jobs already, no ad needed';
    const more = `${num(c.missing)} more ${verified.value}${c.missing === 1 ? 'karigar' : 'karigars'} needed`;
    return c.days_left ? `${more}, about ${count(c.days_left, 'day', 'days')} at this pace` : more;
};
</script>

<template>
    <Head title="City Growth" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader :icon="MapPinned" title="City Growth" :description="`Where enough ${verified}karigars are looking for work to start ads for job posts. You are told by bell and email when a city gets there.`" />

        <form v-if="canManage" class="flex flex-wrap items-center gap-2 text-sm" @submit.prevent="saveTarget">
            <label for="target">A city is ready at</label>
            <input id="target" v-model.number="form.target" type="number" min="1" class="h-9 w-24 rounded-lg border bg-background px-3 tabular-nums outline-none focus:border-primary focus:ring-2 focus:ring-primary/20" />
            <span>{{ verified }}karigars looking for work</span>
            <button type="submit" class="h-9 rounded-lg border bg-card px-3 font-medium transition hover:bg-muted disabled:opacity-50" :disabled="form.processing || form.target === target">Save</button>
            <InputError :message="form.errors.target" />
        </form>
        <p v-else class="text-sm">A city is ready at {{ num(target) }} {{ verified }}karigars looking for work.</p>

        <section>
            <h2 class="font-semibold">Start job post ads here</h2>
            <p v-if="!ready.length" class="mt-2 rounded-xl border bg-card p-5 text-sm text-muted-foreground">No city is ready yet. The closest ones are below.</p>
            <div v-else class="mt-3 grid items-start gap-4 lg:grid-cols-2">
                <article v-for="c in ready" :key="id(c)" class="rounded-xl border border-emerald-500/40 bg-card p-5">
                    <h3 class="text-lg font-semibold">{{ c.city }}, {{ c.state }}</h3>
                    <p v-if="c.nearby.length" class="text-xs text-muted-foreground">With {{ c.nearby.join(', ') }}</p>
                    <p class="mt-2 text-sm">
                        <span class="font-semibold">{{ karigars(c.karigars) }}</span> looking for work,
                        {{ count(c.open_jobs, 'open job', 'open jobs') }}, {{ count(c.employers, 'employer', 'employers') }}.
                    </p>
                    <p v-if="c.crafts.length" class="mt-1 text-sm text-muted-foreground">Look for employers who need: {{ c.crafts.map((k) => `${k.name} (${num(k.count)})`).join(', ') }}</p>
                    <p class="mt-3 rounded-lg bg-muted p-3 text-sm">{{ c.ad_text }}</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button type="button" class="inline-flex h-9 items-center gap-1.5 rounded-lg border px-3 text-sm font-medium transition hover:bg-muted" @click="copy(c)">
                            <component :is="copied === id(c) ? Check : Copy" class="size-4" /> {{ copied === id(c) ? 'Copied' : 'Copy ad text' }}
                        </button>
                        <button v-if="canManage" type="button" class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-primary px-3 text-sm font-semibold text-white transition hover:opacity-90 disabled:opacity-50" :disabled="busy === id(c)" @click="setAd(c, true)">
                            <Megaphone class="size-4" /> I have started the ad
                        </button>
                    </div>
                </article>
            </div>
        </section>

        <section v-if="running.length">
            <h2 class="font-semibold">Ads running</h2>
            <ul class="mt-3 divide-y rounded-xl border bg-card">
                <li v-for="c in running" :key="id(c)" class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 text-sm">
                    <div>
                        <p class="font-semibold">{{ c.city }}, {{ c.state }}</p>
                        <p class="text-muted-foreground">
                            Since {{ c.ad?.since }}: {{ count(c.ad?.employers ?? 0, 'new employer', 'new employers') }}, {{ count(c.ad?.jobs ?? 0, 'new job', 'new jobs') }}.
                            Now {{ karigars(c.karigars) }}, {{ count(c.open_jobs, 'open job', 'open jobs') }}.
                        </p>
                    </div>
                    <button v-if="canManage" type="button" class="h-9 rounded-lg border px-3 font-medium transition hover:bg-muted disabled:opacity-50" :disabled="busy === id(c)" @click="setAd(c, false)">Ad stopped</button>
                </li>
            </ul>
        </section>

        <section v-if="rest.length">
            <h2 class="font-semibold">Other cities</h2>
            <div class="mt-3 overflow-x-auto rounded-xl border bg-card">
                <table class="w-full min-w-[56rem] text-left text-sm">
                    <thead class="border-b text-xs text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 font-medium">City</th>
                            <th class="px-4 py-3 font-medium">{{ kycAsked ? 'Verified karigars' : 'Karigars looking for work' }}</th>
                            <th v-if="kycAsked" class="px-4 py-3 font-medium">KYC in review</th>
                            <th v-if="kycAsked" class="px-4 py-3 font-medium">KYC not done</th>
                            <th class="px-4 py-3 font-medium">{{ kycAsked ? 'Verified' : 'Joined' }} in 14 days</th>
                            <th class="px-4 py-3 font-medium">Open jobs</th>
                            <th class="px-4 py-3 font-medium">What is left</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="c in rest" :key="id(c)">
                            <td class="px-5 py-3">
                                <span class="font-medium">{{ c.city }}</span>, {{ c.state }}
                                <span v-if="c.nearby.length" class="block text-xs text-muted-foreground">With {{ c.nearby.join(', ') }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <span class="tabular-nums">{{ num(c.karigars) }} of {{ num(target) }}</span>
                                <span class="mt-1 block h-1.5 w-32 overflow-hidden rounded-full bg-muted"><span class="block h-full rounded-full bg-primary" :style="{ width: `${share(c)}%` }" /></span>
                            </td>
                            <td v-if="kycAsked" class="px-4 py-3 tabular-nums">
                                <Link v-if="c.kyc_pending" :href="`/admin/karigars?kyc=pending&state=${encodeURIComponent(c.state)}`" class="font-medium text-primary hover:underline">{{ num(c.kyc_pending) }}</Link>
                                <template v-else>0</template>
                            </td>
                            <td v-if="kycAsked" class="px-4 py-3 tabular-nums">{{ num(c.kyc_missing) }}</td>
                            <td class="px-4 py-3 tabular-nums">{{ num(c.new_karigars) }}</td>
                            <td class="px-4 py-3 tabular-nums">{{ num(c.open_jobs) }}</td>
                            <td class="px-4 py-3" :class="c.status === 'close' ? 'font-medium text-amber-700 dark:text-amber-300' : 'text-muted-foreground'">{{ note(c) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <p class="text-xs text-muted-foreground">
            Counted: karigars {{ kycAsked ? 'with a verified KYC, ' : '' }}available for work, with a city on their profile. Places within {{ nearKm }} km in the same state are counted together. A city with an open job for fewer than {{ karigarsPerJob }} karigars each is not recommended.
        </p>
    </div>
</template>
