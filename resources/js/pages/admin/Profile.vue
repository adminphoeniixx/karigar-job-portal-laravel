<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, BadgeCheck, BriefcaseBusiness, FileText, HardHat, Phone, PhoneCall, ShieldCheck, Star, UserRound } from '@lucide/vue';
import { computed } from 'vue';
import DateCell from '@/components/DateCell.vue';
import { useAdminAccess } from '@/composables/useAdminAccess';
import { adminDateTime as fmt, adminDay as day } from '@/lib/adminDate';

type Kind = 'karigar' | 'employer';

interface Person {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    role: string;
    joined_at: string | null;
    suspended: boolean;
    locale: string | null;
    team_of: string | null;
}

interface Kyc {
    status: string | null;
    remarks: string | null;
    reviewed_at: string | null;
    reviewed_by: string | null;
    aadhaar_last4: string | null;
    auto_verified: boolean;
    can_see_documents: boolean;
    documents: { label: string; url: string | null }[];
    checks: { document: string | null; method: string | null; status: string | null; name: string | null; message: string | null; at: string | null }[];
}

interface Call {
    kind: string;
    status: string | null;
    outcome: string | null;
    summary: string | null;
    job: string | null;
    attempt: number | null;
    source: string | null;
    duration_seconds: number | null;
    failure_reason: string | null;
    at: string | null;
}

interface Review {
    rating: number;
    comment: string | null;
    by: string | null;
    at: string | null;
}

const { canOpen } = useAdminAccess();

const props = defineProps<{
    kind: Kind;
    person: Person;
    profile: Record<string, any> | null;
    kyc: Kyc | null;
    // When the AI rings about KYC, or why it does not; null once the KYC is sent.
    kyc_call: { label: string; rule: string } | null;
    // Karigar
    applications?: { id: number; job: string | null; city: string | null; company: string | null; status: string | null; ai_score: number | null; rejection_reason: string | null; applied_at: string | null }[];
    reviews?: Review[];
    calls?: Call[];
    calls_made?: { karigar: string | null; job: string | null; status: string | null; outcome: string | null; summary: string | null; duration_seconds: number | null; at: string | null }[];
    unlocks?: { company: string | null; source: string | null; at: string | null }[];
    // Employer
    plans?: { name: string | null; kind: string; ends_at: string | null }[];
    team?: { name: string | null; phone: string | null; role: string | null }[];
    subscriptions?: { plan: string | null; status: string | null; status_label: string; starts_at: string | null; ends_at: string | null; paid: number }[];
    invoices?: { number: string | null; plan: string | null; total_amount: number; issued_at: string | null }[];
    jobs?: { id: number; title: string; city: string | null; status: string | null; applications: number; created_at: string | null; expires_at: string | null }[];
    ai_credits?: { type: string; credits: number; balance_after: number | null; description: string | null; at: string | null }[];
    counts: Record<string, number>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Profile', href: '#' }] },
});

const isKarigar = computed(() => props.kind === 'karigar');

const money = (n: number | null | undefined) => (n == null ? '—' : `₹${Number(n).toLocaleString('en-IN')}`);

const label = (value: string | null | undefined) => (value ? value.replaceAll('_', ' ').replace(/^\w/, (c) => c.toUpperCase()) : '—');

const seconds = (s: number | null | undefined) => (s ? (s < 60 ? `${s}s` : `${Math.floor(s / 60)}m ${s % 60}s`) : '');

const list = (value: unknown) => (Array.isArray(value) && value.length ? value.join(', ') : '—');

const initials = computed(() =>
    props.person.name
        .split(' ')
        .slice(0, 2)
        .map((p) => p[0] ?? '')
        .join('')
        .toUpperCase(),
);

// The facts a karigar's profile has, as label and value rows.
const karigarFacts = computed(() => {
    const p = props.profile;

    if (!p) return [];

    return [
        ['Gender', label(p.gender)],
        ['Date of birth', day(p.birth_date)],
        ['Experience', p.experience_years != null ? `${p.experience_years} years` : '—'],
        ['Skills', list(p.skills)],
        ['Education', label(p.education)],
        ['Languages spoken', list(p.spoken_languages)],
        ['English level', label(p.english_level)],
        ['Expected wage', p.expected_wage ? `${money(p.expected_wage)} ${p.wage_type ?? ''}`.trim() : '—'],
        ['Shifts', list(p.shift_preferences)],
        ['Skill certificate', label(p.skill_certificate)],
        ['Tools and resources', label(p.resources)],
        ['Area', [p.area, p.city, p.state].filter(Boolean).join(', ') || '—'],
        ['Travels up to', p.travel_radius_km ? `${p.travel_radius_km} km` : '—'],
        ['Contact phone', p.contact_phone ?? '—'],
        ['Available for work', p.available ? 'Yes' : 'No (hidden from jobs and alerts)'],
        ['AI calls', p.screening_calls_opted_out ? 'Turned off by the karigar' : 'On'],
    ] as [string, string][];
});

const employerFacts = computed(() => {
    const p = props.profile;

    if (!p) return [];

    return [
        ['Company', p.company_name ?? '—'],
        ['Legal name', p.legal_name ?? '—'],
        ['Business type', label(p.business_type)],
        ['Hiring as', label(p.hiring_as)],
        ['Industry', p.industry_other ? `${label(p.industry)}: ${p.industry_other}` : label(p.industry)],
        ['Company size', label(p.company_size)],
        ['Hiring frequency', label(p.hiring_frequency)],
        ['Hires for', list(p.hiring_categories)],
        ['GSTIN', p.gstin ?? '—'],
        ['PAN', p.pan_masked ?? '—'],
        ['Address', p.address ?? '—'],
        ['Registered address', p.registered_address ?? '—'],
        ['Area', [p.area, p.city, p.state].filter(Boolean).join(', ') || '—'],
        ['Contact phone', p.contact_phone ?? '—'],
        ['About', p.about ?? '—'],
        ['Contact quota', `${(p.contact_quota_total ?? 0).toLocaleString('en-IN')} (bonus ${(p.contact_quota_bonus ?? 0).toLocaleString('en-IN')})`],
        ['AI credit balance', `${(p.ai_credit_balance ?? 0).toLocaleString('en-IN')}`],
        ['First free post used', fmt(p.free_post_used_at)],
    ] as [string, string][];
});

const kycTone = (status: string | null) => {
    if (status === 'verified') return 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-300';
    if (status === 'rejected') return 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300';
    if (status === 'pending') return 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-300';

    return 'bg-muted text-muted-foreground ring-border';
};

const statusTone = (status: string | null) => {
    if (['hired', 'completed', 'active', 'verified', 'will_verify'].includes(status ?? '')) return 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-300';
    if (['rejected', 'failed', 'cancelled', 'expired', 'no_answer', 'busy'].includes(status ?? '')) return 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300';

    return 'bg-muted text-muted-foreground ring-border';
};

const card = 'rounded-2xl border bg-card';
// The app language they picked.
const localeNames: Record<string, string> = { en: 'English', hi: 'Hindi', hinglish: 'Hinglish', mr: 'Marathi', bn: 'Bengali', ta: 'Tamil', te: 'Telugu', gu: 'Gujarati' };

const th = 'px-3 py-2.5 first:pl-4 last:pr-4 text-left text-xs font-medium tracking-wide text-muted-foreground uppercase';
const td = 'px-3 py-2.5 align-top first:pl-4 last:pr-4';
</script>

<template>
    <Head :title="person.name" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <Link :href="isKarigar ? '/admin/karigars' : '/admin/employers'" class="inline-flex w-fit items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground">
            <ArrowLeft class="size-4" /> Back to {{ isKarigar ? 'karigars' : 'employers' }}
        </Link>

        <!-- Who this is -->
        <div :class="card" class="flex flex-wrap items-center gap-5 p-5">
            <img
                v-if="isKarigar && profile?.avatar_url"
                :src="profile.avatar_url"
                :alt="person.name"
                class="size-20 shrink-0 rounded-2xl object-cover"
            />
            <div v-else class="flex size-20 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-2xl font-bold text-primary">
                {{ initials }}
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-bold tracking-tight">{{ person.name }}</h1>
                    <span class="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">{{ isKarigar ? 'Karigar' : 'Employer' }}</span>
                    <span v-if="person.suspended" class="rounded-full bg-rose-500/10 px-2 py-0.5 text-xs text-rose-600 ring-1 ring-rose-500/20">Suspended</span>
                    <span v-if="kyc?.status" class="rounded-full px-2 py-0.5 text-xs ring-1" :class="kycTone(kyc.status)">KYC {{ label(kyc.status) }}</span>
                </div>
                <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
                    <span class="inline-flex items-center gap-1"><Phone class="size-3.5" /> {{ person.phone ?? 'No phone' }}</span>
                    <span v-if="person.email">{{ person.email }}</span>
                    <span>Joined {{ fmt(person.joined_at) }}</span>
                    <span v-if="person.team_of">Team member of {{ person.team_of }}</span>
                    <span v-if="person.locale">Language: {{ localeNames[person.locale] ?? person.locale }}</span>
                </div>
            </div>
            <div class="flex flex-wrap gap-2 text-sm">
                <div v-if="isKarigar" class="rounded-xl bg-muted px-3 py-2 text-center">
                    <div class="text-lg font-bold">{{ counts.applications ?? 0 }}</div>
                    <div class="text-xs text-muted-foreground">Applications</div>
                </div>
                <div v-if="isKarigar" class="rounded-xl bg-muted px-3 py-2 text-center">
                    <div class="text-lg font-bold">{{ counts.unlocks ?? 0 }}</div>
                    <div class="text-xs text-muted-foreground">Employers saw contact</div>
                </div>
                <template v-else>
                    <div class="rounded-xl bg-muted px-3 py-2 text-center">
                        <div class="text-lg font-bold">{{ counts.jobs ?? 0 }}</div>
                        <div class="text-xs text-muted-foreground">Jobs posted</div>
                    </div>
                    <div class="rounded-xl bg-muted px-3 py-2 text-center">
                        <div class="text-lg font-bold">{{ counts.applicants ?? 0 }}</div>
                        <div class="text-xs text-muted-foreground">Applicants</div>
                    </div>
                    <div class="rounded-xl bg-muted px-3 py-2 text-center">
                        <div class="text-lg font-bold">{{ counts.calls ?? 0 }}</div>
                        <div class="text-xs text-muted-foreground">AI calls made</div>
                    </div>
                </template>
            </div>
        </div>

        <div class="grid gap-6 xl:grid-cols-3">
            <!-- Profile -->
            <section :class="card" class="p-5 xl:col-span-2">
                <h2 class="mb-4 flex items-center gap-2 font-semibold"><UserRound class="size-4" /> Profile</h2>
                <p v-if="!profile" class="text-sm text-muted-foreground">This account has not filled in its profile yet.</p>
                <dl v-else class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <template v-for="[key, value] in isKarigar ? karigarFacts : employerFacts" :key="key">
                        <div class="min-w-0">
                            <dt class="text-xs text-muted-foreground">{{ key }}</dt>
                            <dd class="break-words">{{ value }}</dd>
                        </div>
                    </template>
                </dl>
                <div v-if="isKarigar && profile?.bio" class="mt-4 rounded-xl bg-muted/60 p-3 text-sm">
                    <div class="mb-1 text-xs text-muted-foreground">About</div>
                    {{ profile.bio }}
                </div>
            </section>

            <!-- KYC -->
            <section :class="card" class="p-5">
                <h2 class="mb-4 flex items-center gap-2 font-semibold"><ShieldCheck class="size-4" /> KYC</h2>
                <div v-if="kyc_call" class="mb-4 rounded-xl border p-3 text-sm">
                    <div class="flex items-center gap-2 font-medium"><PhoneCall class="size-3.5 text-primary" /> {{ kyc_call.label }}</div>
                    <p class="mt-1 text-xs text-muted-foreground">The rule: {{ kyc_call.rule }}</p>
                    <Link v-if="canOpen('verification_calls')" :href="`/admin/verification-calls?q=${encodeURIComponent(person.phone ?? person.name)}`" class="mt-1 inline-block text-xs font-medium text-primary hover:underline">Call now or change timing</Link>
                </div>
                <p v-if="!kyc" class="text-sm text-muted-foreground">No KYC sent yet.</p>
                <template v-else>
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <span class="rounded-full px-2 py-0.5 text-xs ring-1" :class="kycTone(kyc.status)">{{ label(kyc.status) }}</span>
                        <span v-if="kyc.auto_verified" class="text-xs text-muted-foreground">verified automatically</span>
                        <span v-if="kyc.aadhaar_last4" class="text-xs text-muted-foreground">Aadhaar ending {{ kyc.aadhaar_last4 }}</span>
                    </div>
                    <p v-if="kyc.reviewed_at" class="mt-2 text-xs text-muted-foreground">
                        Reviewed {{ fmt(kyc.reviewed_at) }}<template v-if="kyc.reviewed_by"> by {{ kyc.reviewed_by }}</template>
                    </p>
                    <p v-if="kyc.remarks" class="mt-2 rounded-lg bg-muted/60 p-2 text-sm">Remarks: {{ kyc.remarks }}</p>

                    <div class="mt-4">
                        <div class="mb-1.5 text-xs font-medium text-muted-foreground">Documents</div>
                        <ul v-if="kyc.documents.length" class="space-y-1.5 text-sm">
                            <li v-for="doc in kyc.documents" :key="doc.label" class="flex items-center gap-2">
                                <FileText class="size-3.5 text-muted-foreground" />
                                <a v-if="doc.url" :href="doc.url" target="_blank" rel="noopener" class="font-medium text-primary hover:underline">{{ doc.label }}</a>
                                <span v-else>{{ doc.label }}</span>
                            </li>
                        </ul>
                        <p v-else class="text-sm text-muted-foreground">No documents uploaded.</p>
                        <p v-if="!kyc.can_see_documents" class="mt-2 text-xs text-muted-foreground">Ask someone with KYC access to open the documents.</p>
                    </div>

                    <div v-if="kyc.checks.length" class="mt-4">
                        <div class="mb-1.5 text-xs font-medium text-muted-foreground">Automatic checks</div>
                        <ul class="space-y-2 text-sm">
                            <li v-for="(check, i) in kyc.checks" :key="i" class="rounded-lg border p-2.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <BadgeCheck class="size-3.5 text-muted-foreground" />
                                    <span class="font-medium">{{ label(check.document) }}</span>
                                    <span class="text-xs text-muted-foreground">{{ label(check.method) }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-xs ring-1" :class="statusTone(check.status)">{{ label(check.status) }}</span>
                                </div>
                                <div v-if="check.name" class="mt-0.5 text-xs text-muted-foreground">Name on record: {{ check.name }}</div>
                                <div v-if="check.message" class="mt-0.5 text-xs text-muted-foreground">{{ check.message }}</div>
                                <div class="mt-0.5 text-xs text-muted-foreground">{{ fmt(check.at) }}</div>
                            </li>
                        </ul>
                    </div>
                </template>
            </section>
        </div>

        <!-- Karigar: applications, calls, contact unlocks, reviews -->
        <template v-if="isKarigar">
            <section :class="card" class="overflow-hidden">
                <h2 class="flex items-center gap-2 px-5 pt-5 pb-3 font-semibold"><BriefcaseBusiness class="size-4" /> Applications</h2>
                <p v-if="!applications?.length" class="px-5 pb-5 text-sm text-muted-foreground">No applications yet.</p>
                <div v-else class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-sm">
                        <thead class="border-t bg-muted/40"><tr><th :class="th">Job</th><th :class="th">Company</th><th :class="th">Status</th><th :class="th">AI score</th><th :class="th">Applied</th></tr></thead>
                        <tbody class="divide-y">
                            <tr v-for="a in applications" :key="a.id">
                                <td :class="td">
                                    <div class="font-medium">{{ a.job ?? 'Job removed' }}</div>
                                    <div v-if="a.city" class="text-xs text-muted-foreground">{{ a.city }}</div>
                                </td>
                                <td :class="td">{{ a.company ?? '—' }}</td>
                                <td :class="td">
                                    <span class="rounded-full px-2 py-0.5 text-xs ring-1" :class="statusTone(a.status)">{{ label(a.status) }}</span>
                                    <div v-if="a.rejection_reason" class="mt-1 text-xs text-muted-foreground">{{ label(a.rejection_reason) }}</div>
                                </td>
                                <td :class="td">{{ a.ai_score ?? '—' }}</td>
                                <td :class="td">{{ fmt(a.applied_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="grid gap-6 xl:grid-cols-2">
                <section :class="card" class="p-5">
                    <h2 class="mb-3 flex items-center gap-2 font-semibold"><PhoneCall class="size-4" /> AI calls</h2>
                    <p v-if="!calls?.length" class="text-sm text-muted-foreground">No AI calls yet.</p>
                    <ul v-else class="divide-y text-sm">
                        <li v-for="(c, i) in calls" :key="i" class="py-2.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-medium">{{ c.kind }}</span>
                                <span v-if="c.job" class="text-xs text-muted-foreground">for {{ c.job }}</span>
                                <span class="rounded-full px-2 py-0.5 text-xs ring-1" :class="statusTone(c.outcome ?? c.status)">{{ c.outcome ? label(c.outcome) : label(c.status) }}</span>
                                <span v-if="c.duration_seconds" class="text-xs text-muted-foreground">{{ seconds(c.duration_seconds) }}</span>
                            </div>
                            <div class="mt-0.5 text-xs text-muted-foreground">
                                {{ fmt(c.at) }}<template v-if="c.attempt && c.attempt > 1"> · try {{ c.attempt }}</template><template v-if="c.failure_reason"> · {{ label(c.failure_reason) }}</template>
                            </div>
                            <p v-if="c.summary" class="mt-1">{{ c.summary }}</p>
                        </li>
                    </ul>
                </section>

                <section :class="card" class="p-5">
                    <h2 class="mb-3 flex items-center gap-2 font-semibold"><ShieldCheck class="size-4" /> Employers who saw the contact</h2>
                    <p v-if="!unlocks?.length" class="text-sm text-muted-foreground">No employer has unlocked this karigar yet.</p>
                    <ul v-else class="divide-y text-sm">
                        <li v-for="(u, i) in unlocks" :key="i" class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <span class="font-medium">{{ u.company ?? '—' }}</span>
                            <span class="text-xs text-muted-foreground">{{ label(u.source) }} · {{ fmt(u.at) }}</span>
                        </li>
                    </ul>
                </section>
            </div>
        </template>

        <!-- Employer: plan, team, billing, jobs, credits, calls, reviews -->
        <template v-else>
            <div class="grid gap-6 xl:grid-cols-3">
                <section :class="card" class="p-5">
                    <h2 class="mb-3 font-semibold">Plan</h2>
                    <p v-if="!plans?.length" class="text-sm">No active plan</p>
                    <div v-for="p in plans" :key="p.kind" class="mb-2 text-sm last:mb-0">
                        {{ p.name }} <span class="text-xs text-muted-foreground">({{ p.kind }})</span>
                        <p v-if="p.ends_at" class="text-xs text-muted-foreground">Runs until {{ fmt(p.ends_at) }}</p>
                    </div>
                </section>
                <section :class="card" class="p-5">
                    <h2 class="mb-3 font-semibold">Team</h2>
                    <p v-if="!team?.length" class="text-sm text-muted-foreground">Only the owner.</p>
                    <ul v-else class="divide-y text-sm">
                        <li v-for="(m, i) in team" :key="i" class="flex items-center justify-between py-1.5">
                            <span>{{ m.name }} <span class="text-xs text-muted-foreground">{{ m.phone }}</span></span>
                            <span class="text-xs text-muted-foreground">{{ label(m.role) }}</span>
                        </li>
                    </ul>
                </section>
                <section :class="card" class="p-5">
                    <h2 class="mb-3 font-semibold">AI credits</h2>
                    <p v-if="!ai_credits?.length" class="text-sm text-muted-foreground">No AI credit activity.</p>
                    <ul v-else class="divide-y text-xs">
                        <li v-for="(e, i) in ai_credits" :key="i" class="flex items-center justify-between gap-2 py-1.5">
                            <span class="min-w-0 truncate">{{ e.description ?? label(e.type) }}</span>
                            <span class="shrink-0" :class="e.credits < 0 ? 'text-rose-600' : 'text-emerald-700'">{{ e.credits > 0 ? '+' : '' }}{{ e.credits }}</span>
                        </li>
                    </ul>
                </section>
            </div>

            <div class="grid gap-6 xl:grid-cols-2">
                <section :class="card" class="overflow-hidden">
                    <h2 class="px-5 pt-5 pb-3 font-semibold">Subscriptions</h2>
                    <p v-if="!subscriptions?.length" class="px-5 pb-5 text-sm text-muted-foreground">No plan bought yet.</p>
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="border-t bg-muted/40"><tr><th :class="th">Plan</th><th :class="th">Status</th><th :class="th">Runs</th><th :class="th">Paid</th></tr></thead>
                            <tbody class="divide-y">
                                <tr v-for="(s, i) in subscriptions" :key="i">
                                    <td :class="td">{{ s.plan ?? '—' }}</td>
                                    <td :class="td"><span class="rounded-full px-2 py-0.5 text-xs ring-1" :class="statusTone(s.status)">{{ s.status_label }}</span></td>
                                    <td :class="td" class="text-xs"><span class="block whitespace-nowrap">{{ day(s.starts_at) }} →</span><span class="block whitespace-nowrap">{{ day(s.ends_at) }}</span></td>
                                    <td :class="td">{{ money(s.paid) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
                <section :class="card" class="overflow-hidden">
                    <h2 class="px-5 pt-5 pb-3 font-semibold">Invoices</h2>
                    <p v-if="!invoices?.length" class="px-5 pb-5 text-sm text-muted-foreground">No invoices yet.</p>
                    <div v-else class="overflow-x-auto">
                        <table class="w-full min-w-[420px] text-sm">
                            <thead class="border-t bg-muted/40"><tr><th :class="th">Number</th><th :class="th">Plan</th><th :class="th">Issued</th><th :class="th">Total</th></tr></thead>
                            <tbody class="divide-y">
                                <tr v-for="(inv, i) in invoices" :key="i">
                                    <td :class="td" class="font-mono text-xs">{{ inv.number ?? '—' }}</td>
                                    <td :class="td">{{ inv.plan ?? '—' }}</td>
                                    <td :class="td"><DateCell :value="fmt(inv.issued_at)" /></td>
                                    <td :class="td">{{ money(inv.total_amount) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <section :class="card" class="overflow-hidden">
                <h2 class="flex items-center gap-2 px-5 pt-5 pb-3 font-semibold"><BriefcaseBusiness class="size-4" /> Jobs posted</h2>
                <p v-if="!jobs?.length" class="px-5 pb-5 text-sm text-muted-foreground">No jobs posted yet.</p>
                <div v-else class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-sm">
                        <thead class="border-t bg-muted/40"><tr><th :class="th">Job</th><th :class="th">Status</th><th :class="th">Applicants</th><th :class="th">Posted</th><th :class="th">Expires</th></tr></thead>
                        <tbody class="divide-y">
                            <tr v-for="job in jobs" :key="job.id">
                                <td :class="td"><div class="font-medium">{{ job.title }}</div><div class="text-xs text-muted-foreground">{{ job.city }}</div></td>
                                <td :class="td"><span class="rounded-full px-2 py-0.5 text-xs ring-1" :class="statusTone(job.status)">{{ label(job.status) }}</span></td>
                                <td :class="td">{{ job.applications }}</td>
                                <td :class="td" class="text-xs">{{ fmt(job.created_at) }}</td>
                                <td :class="td" class="text-xs">{{ fmt(job.expires_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section :class="card" class="p-5">
                <h2 class="mb-3 flex items-center gap-2 font-semibold"><PhoneCall class="size-4" /> AI calls made to karigars</h2>
                <p v-if="!calls_made?.length" class="text-sm text-muted-foreground">No AI calls made yet.</p>
                <ul v-else class="divide-y text-sm">
                    <li v-for="(c, i) in calls_made" :key="i" class="py-2.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium">{{ c.karigar ?? 'Karigar' }}</span>
                            <span v-if="c.job" class="text-xs text-muted-foreground">for {{ c.job }}</span>
                            <span class="rounded-full px-2 py-0.5 text-xs ring-1" :class="statusTone(c.outcome ?? c.status)">{{ c.outcome ? label(c.outcome) : label(c.status) }}</span>
                            <span v-if="c.duration_seconds" class="text-xs text-muted-foreground">{{ seconds(c.duration_seconds) }}</span>
                            <span class="text-xs text-muted-foreground">{{ fmt(c.at) }}</span>
                        </div>
                        <p v-if="c.summary" class="mt-1">{{ c.summary }}</p>
                    </li>
                </ul>
            </section>
        </template>

        <!-- Reviews, both kinds -->
        <section v-if="reviews?.length" :class="card" class="p-5">
            <h2 class="mb-3 flex items-center gap-2 font-semibold"><Star class="size-4" /> Reviews received</h2>
            <ul class="divide-y text-sm">
                <li v-for="(r, i) in reviews" :key="i" class="py-2.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-medium">{{ '★'.repeat(r.rating) }}</span>
                        <span class="text-xs text-muted-foreground">by {{ r.by ?? 'someone' }} · {{ fmt(r.at) }}</span>
                    </div>
                    <p v-if="r.comment" class="mt-1">{{ r.comment }}</p>
                </li>
            </ul>
        </section>

        <p class="text-xs text-muted-foreground">
            <HardHat v-if="isKarigar" class="mr-1 inline size-3" />
            Read-only view. Phone numbers and documents are shown for admins with access to this section; identity numbers are masked.
        </p>
    </div>
</template>
