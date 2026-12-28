<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Building2, Check, Layers, Receipt, Settings as SettingsIcon, Smartphone } from '@lucide/vue';
import { computed, reactive } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { useAdminAccess } from '@/composables/useAdminAccess';

type AppName = 'worker' | 'employer';
type Platform = 'android' | 'ios';
type AppVersion = { latest: string | null; min: string | null; store_url: string | null };
type AppSettings = { update_message: string; maintenance: boolean; maintenance_message: string; maintenance_until: string };

type WebsiteKey =
    | 'legal_name'
    | 'address'
    | 'gstin'
    | 'email'
    | 'phone'
    | 'support_email'
    | 'support_phone'
    | 'support_whatsapp'
    | 'support_hours'
    | 'grievance_email'
    | 'jurisdiction';

type SettingKey =
    | 'first_post_free_enabled'
    | 'kyc_verification_enabled'
    | 'worker_verification_enabled'
    | 'employer_verification_required'
    | 'employer_unlock_verification_required'
    | 'worker_verification_required'
    | 'kyc_auto_verify_enabled'
    | 'worker_kyc_photo_required'
    | 'kyc_photo_auto_approve_enabled'
    | 'kyc_photo_send_back_enabled'
    | 'ai_job_check_enabled'
    | 'ai_auto_shortlist_enabled'
    | 'ai_auto_reject_enabled'
    | 'ai_screening_call_enabled';

const props = defineProps<{
    settings: Record<SettingKey, boolean> & {
        ai_auto_shortlist_threshold: number;
        ai_auto_reject_below: number;
        applicant_first_batch: number;
        applicant_next_batch: number;
        auto_verify_configured: boolean;
    };
    website: Record<WebsiteKey, string>;
    billing: {
        gst_enabled: boolean;
        gst_percent: number;
        seller_name: string;
        seller_address: string;
        seller_gstin: string;
        seller_state: string | null;
        sac_code: string;
        invoice_prefix: string;
        invoice_copy_email: string;
        plans: { name: string; price: number; interval: string; interval_label?: string }[];
    };
    apps: {
        versions: Record<AppName, Record<Platform, AppVersion>>;
        settings: Record<AppName, AppSettings>;
    };
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Settings', href: '/admin/settings' }] } });

const form = reactive({
    first_post_free_enabled: props.settings.first_post_free_enabled,
    kyc_verification_enabled: props.settings.kyc_verification_enabled,
    worker_verification_enabled: props.settings.worker_verification_enabled,
    employer_verification_required: props.settings.employer_verification_required,
    employer_unlock_verification_required: props.settings.employer_unlock_verification_required,
    worker_verification_required: props.settings.worker_verification_required,
    kyc_auto_verify_enabled: props.settings.kyc_auto_verify_enabled,
    worker_kyc_photo_required: props.settings.worker_kyc_photo_required,
    kyc_photo_auto_approve_enabled: props.settings.kyc_photo_auto_approve_enabled,
    kyc_photo_send_back_enabled: props.settings.kyc_photo_send_back_enabled,
    ai_job_check_enabled: props.settings.ai_job_check_enabled,
    ai_auto_shortlist_enabled: props.settings.ai_auto_shortlist_enabled,
    ai_auto_shortlist_threshold: props.settings.ai_auto_shortlist_threshold,
    ai_auto_reject_enabled: props.settings.ai_auto_reject_enabled,
    ai_auto_reject_below: props.settings.ai_auto_reject_below,
    ai_screening_call_enabled: props.settings.ai_screening_call_enabled,
    applicant_first_batch: props.settings.applicant_first_batch,
    applicant_next_batch: props.settings.applicant_next_batch,
});

const inputClass =
    'mt-1.5 w-full rounded-xl border bg-background px-3 py-2 text-sm outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20';

const toggles: { key: SettingKey; title: string; description: string }[] = [
    {
        key: 'first_post_free_enabled',
        title: 'First job post free',
        description:
            'When on, every employer can post their first job for free — even without a ' +
            'subscription. After that, an active plan is required to post more jobs. ' +
            'When off, posting jobs always requires an active plan.',
    },
    {
        key: 'kyc_verification_enabled',
        title: 'KYC verification',
        description:
            'When on, karigars and employers can submit PAN/Aadhaar/GST for verification and ' +
            'approved ones show a verified badge. When off, the feature disappears everywhere — ' +
            'the apps hide their KYC screens, the badge stops showing, and the KYC endpoints ' +
            'return 404. Submitted documents are kept, so turning it back on restores them.',
    },
    {
        key: 'worker_verification_enabled',
        title: 'Karigar verification',
        description:
            'When off, karigars alone are never asked to verify: their KYC screens disappear from ' +
            'the website and the karigar app, the KYC endpoints return 404 for them, and the verified ' +
            'badge and "Only KYC-verified" filter stop counting karigars. Employers keep verifying ' +
            'as before. Submitted documents are kept. Has no effect while KYC verification is off.',
    },
    {
        key: 'employer_verification_required',
        title: 'Employers must be verified to post jobs',
        description:
            'When on, an employer\'s job only goes live once their business verification (PAN / GST ' +
            'or an alternate document) is approved, automatically or by you in KYC Review. They can still ' +
            'save drafts meanwhile. Jobs already live are not touched. Has no effect while KYC ' +
            'verification is off.',
    },
    {
        key: 'employer_unlock_verification_required',
        title: 'Employers must be verified to open karigar numbers',
        description:
            'When on, an employer can open a karigar\'s number in the Karigar Database only once their business ' +
            'verification is approved, even with a paid plan, and cannot buy a database plan before that. Numbers ' +
            'already opened, and karigars who applied to their jobs, stay visible. When off, a plan is enough. Has ' +
            'no effect while KYC verification is off.',
    },
    {
        key: 'worker_verification_required',
        title: 'Karigars must be verified to apply',
        description:
            'When on, a karigar can only apply to a job once their KYC (Aadhaar) is verified. ' +
            'They can still browse, save jobs and call employers who list a number. Applications ' +
            'already sent are not touched. Has no effect while karigar verification is off.',
    },
    {
        key: 'kyc_auto_verify_enabled',
        title: 'Auto-verify with DigiLocker',
        description:
            'When on, Aadhaar can be verified through DigiLocker (API Setu): that alone verifies a karigar. ' +
            'For employers, a PAN that matches the one in the same DigiLocker is verified with it. If every document checks out and the names ' +
            'match, the user is verified instantly; anything else (other PANs, GSTINs, alternate IDs, ' +
            'Aadhaar typed by hand) still comes to KYC Review. When off, everything waits for you as before.',
    },
    {
        key: 'worker_kyc_photo_required',
        title: 'Karigars must send an Aadhaar photo',
        description:
            'When on, a karigar who types their Aadhaar number must also upload a photo or PDF of the card; without one ' +
            'there is nothing to check the number against. Verifying with DigiLocker never needs a photo. When off, the ' +
            'photo is optional. KYC already sent is not touched. Karigar app builds before 1.0.3 still show the photo ' +
            'as optional and ask for it only after Submit.',
    },
    {
        key: 'kyc_photo_auto_approve_enabled',
        title: 'Approve clear Aadhaar photos',
        description:
            'When on, a karigar’s Aadhaar photo is read on our own server (it never goes to an outside company) and approved ' +
            'by itself when all of it is clear: it is an Aadhaar card, the full number is the one typed, the name is the ' +
            'account’s name, the card is on no other account, and the age is 18 or more. Anything in doubt waits for you in ' +
            'KYC Review with the reason. It cannot tell an edited photo from a real one; only DigiLocker can.',
    },
    {
        key: 'kyc_photo_send_back_enabled',
        title: 'Send wrong document photos back',
        description:
            'Every document photo is read on our own server; it never goes to an outside company. KYC Review always shows ' +
            'what was found. When this is on, a photo that is not the document asked for, carries another number, or cannot ' +
            'be read is turned down by itself, and the person is asked to upload it again. When off, you decide.',
    },
    {
        key: 'ai_job_check_enabled',
        title: 'AI checks new jobs',
        description:
            'When on, every job going live (and every edit to a live job) is checked for being harmful: asking ' +
            'karigars for money, illegal or adult work, child labour, passports, fake work-from-home, hate. One ' +
            'that looks wrong stays a draft and waits for you under Job Moderation → "Waiting for review"; the ' +
            'employer is told and nothing from their plan is used. If the AI is down, only the built-in phrase ' +
            'list checks, so honest jobs are never stuck.',
    },
    {
        key: 'ai_auto_shortlist_enabled',
        title: 'AI auto-shortlist',
        description:
            'Every applicant is always scored by the AI and ranked best-match-first — that never ' +
            'changes. This only controls whether a high scorer is shortlisted automatically. ' +
            'When off, shortlisting stays a manual employer action. When on, any applicant ' +
            'scoring at or above the threshold below is shortlisted and the karigar is notified. ' +
            'Employers can still switch it off on any of their jobs.',
    },
    {
        key: 'ai_auto_reject_enabled',
        title: 'AI auto-reject',
        description:
            'When on, an applicant scoring below the floor below is rejected automatically and told so. ' +
            'Only untouched applications are affected — never one the employer has already shortlisted, ' +
            'interviewed or decided. Leave this off unless you trust the scores: a wrong auto-reject ' +
            'costs a real karigar a real job.',
    },
    {
        key: 'ai_screening_call_enabled',
        title: 'AI screening calls',
        description:
            'When on, an auto-shortlisted applicant is rung on their phone by an AI agent that checks ' +
            'they are still interested and asks a few first-round screening questions. The employer gets ' +
            'the answers as a summary and decides; nothing is booked on the call. Needs auto-shortlist on and a ' +
            'configured voice provider; without both, nothing is dialled. Karigars who opted out are ' +
            'never called, and employers can switch the call off on any of their jobs.',
    },
];

// Mirrors AiMatcher's recommendation buckets, so the admin can see how wide a
// net the chosen threshold casts before saving it.
const thresholdHint = computed(() => {
    const n = form.ai_auto_shortlist_threshold;
    const bucket = n >= 80 ? 'only "strong match" applicants' : n >= 60 ? '"good match" and above' : '"maybe" and above — a wide net';

    return `Shortlists ${bucket}. Each auto-shortlist notifies the karigar, so a lower number means more notifications.`;
});

// Warn when the two bands are set close together — the gap between them is the
// range the employer still decides for themselves.
const rejectHint = computed(() => {
    const floor = form.ai_auto_reject_below;
    const top = form.ai_auto_shortlist_enabled ? form.ai_auto_shortlist_threshold : 100;
    const band = `Applicants scoring under ${floor}% are rejected and notified.`;

    return floor >= top
        ? `${band} This overlaps your shortlist threshold — widen the gap.`
        : `${band} ${floor}–${top}% is left for the employer to decide.`;
});

const save = () => {
    router.patch('/admin/settings', form, { preserveScroll: true });
};

// ── Website: company + contact details ──────────────────────────────
const website = useForm({ ...props.website });

const websiteFields: { group: string; hint: string; fields: { key: WebsiteKey; label: string; type?: string; long?: boolean; placeholder?: string; help?: string }[] }[] = [
    {
        group: 'Company',
        hint: 'The registered company behind Super Karigar. Shown in every website footer, on the privacy page and at the bottom of every email.',
        fields: [
            { key: 'legal_name', label: 'Legal name', placeholder: 'Phoeniixx Designs Private Limited' },
            { key: 'gstin', label: 'GSTIN', placeholder: '06AAFCP6967R1ZF', help: 'Leave empty to hide it.' },
            { key: 'address', label: 'Registered address', long: true },
            { key: 'email', label: 'Email', type: 'email' },
            { key: 'phone', label: 'Phone', type: 'tel', help: 'Leave empty to hide it.' },
        ],
    },
    {
        group: 'Help & support',
        hint: 'The contact options on the Help & Support screen of both apps. An empty one is not shown.',
        fields: [
            { key: 'support_email', label: 'Support email', type: 'email' },
            { key: 'support_phone', label: 'Support phone', type: 'tel' },
            { key: 'support_whatsapp', label: 'WhatsApp number', placeholder: '919876543210', help: 'Digits only, with the country code.' },
            { key: 'support_hours', label: 'Support hours', placeholder: 'Monday to Saturday, 10 AM to 7 PM IST' },
        ],
    },
    {
        group: 'Legal',
        hint: 'Written into the privacy policy and the terms of use.',
        fields: [
            { key: 'grievance_email', label: 'Grievance Officer email', type: 'email' },
            { key: 'jurisdiction', label: 'Courts of', placeholder: 'Jaipur, Rajasthan' },
        ],
    },
];

const saveWebsite = () => {
    website.patch('/admin/settings/website', { preserveScroll: true });
};

// ── Billing & GST ───────────────────────────────────────────────────
const billing = useForm({
    gst_enabled: props.billing.gst_enabled,
    gst_percent: props.billing.gst_percent,
    seller_name: props.billing.seller_name,
    seller_address: props.billing.seller_address,
    seller_gstin: props.billing.seller_gstin,
    sac_code: props.billing.sac_code,
    invoice_copy_email: props.billing.invoice_copy_email,
});

const saveBilling = () => {
    billing.patch('/admin/settings/billing', { preserveScroll: true });
};

// ── Mobile apps: update check + maintenance ─────────────────────────
const appNames: AppName[] = ['worker', 'employer'];
const platforms: Platform[] = ['android', 'ios'];
const { canManage } = useAdminAccess();

const appLabel = (app: AppName) => (app === 'worker' ? 'Karigar app' : 'Employer app');
const apps = useForm({
    versions: JSON.parse(JSON.stringify(props.apps.versions)) as Record<AppName, Record<Platform, AppVersion>>,
    settings: JSON.parse(JSON.stringify(props.apps.settings)) as Record<AppName, AppSettings>,
});
const appErrors = computed(() => apps.errors as Record<string, string | undefined>);

const saveApps = () => {
    apps.patch('/admin/settings/apps', { preserveScroll: true });
};

const rate = computed(() => (billing.gst_enabled ? Number(billing.gst_percent) || 0 : 0));
const round2 = (n: number) => Math.round(n * 100) / 100;
const inr = (n: number) => '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

// What each plan will actually charge, worked out the way Gst::quote() does.
const planPreview = computed(() =>
    props.billing.plans.map((plan) => {
        const gst = round2((plan.price * rate.value) / 100);
        const cgst = round2(gst / 2);

        return { ...plan, gst, cgst, sgst: round2(gst - cgst), total: round2(plan.price + gst) };
    }),
);

// The seller's state, read live off the GSTIN being typed.
const STATE_CODES: Record<string, string> = {
    '01': 'Jammu and Kashmir', '02': 'Himachal Pradesh', '03': 'Punjab', '04': 'Chandigarh', '05': 'Uttarakhand',
    '06': 'Haryana', '07': 'Delhi', '08': 'Rajasthan', '09': 'Uttar Pradesh', '10': 'Bihar', '11': 'Sikkim',
    '12': 'Arunachal Pradesh', '13': 'Nagaland', '14': 'Manipur', '15': 'Mizoram', '16': 'Tripura', '17': 'Meghalaya',
    '18': 'Assam', '19': 'West Bengal', '20': 'Jharkhand', '21': 'Odisha', '22': 'Chhattisgarh', '23': 'Madhya Pradesh',
    '24': 'Gujarat', '26': 'Dadra and Nagar Haveli and Daman and Diu', '27': 'Maharashtra', '29': 'Karnataka', '30': 'Goa',
    '31': 'Lakshadweep', '32': 'Kerala', '33': 'Tamil Nadu', '34': 'Puducherry', '35': 'Andaman and Nicobar Islands',
    '36': 'Telangana', '37': 'Andhra Pradesh', '38': 'Ladakh',
};
const sellerState = computed(() => STATE_CODES[billing.seller_gstin.trim().slice(0, 2)] ?? null);
</script>

<template>
    <Head title="Settings" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader
            :icon="SettingsIcon"
            title="Settings"
            description="App-wide feature toggles, and GST on what we sell."
        />

        <!-- Every field and Save button below is off for a role that may only view this page. -->
        <fieldset :disabled="!canManage" class="contents">

        <section class="flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold">Features</h2>
                <button
                    class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95"
                    @click="save"
                >
                    <Check class="size-4" /> Save
                </button>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
            <div
                v-for="toggle in toggles"
                :key="toggle.key"
                class="rounded-2xl border bg-card p-5 shadow-sm md:p-6"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h3 class="text-base font-semibold">{{ toggle.title }}</h3>
                        <p class="mt-1.5 text-sm leading-relaxed text-muted-foreground">{{ toggle.description }}</p>
                    </div>

                    <button
                        type="button"
                        role="switch"
                        :aria-checked="form[toggle.key]"
                        :aria-label="toggle.title"
                        class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition"
                        :class="form[toggle.key] ? 'bg-emerald-500' : 'bg-muted'"
                        @click="form[toggle.key] = !form[toggle.key]"
                    >
                        <span
                            class="inline-block size-5 transform rounded-full bg-white shadow transition"
                            :class="form[toggle.key] ? 'translate-x-5' : 'translate-x-0.5'"
                        />
                    </button>
                </div>

                <p
                    v-if="toggle.key === 'kyc_auto_verify_enabled' && !settings.auto_verify_configured"
                    class="mt-4 rounded-xl bg-amber-500/10 p-3 text-xs text-amber-700 dark:text-amber-300"
                >
                    DigiLocker keys are not set on this server (DIGILOCKER_CLIENT_ID / DIGILOCKER_CLIENT_SECRET), so nothing is checked automatically yet.
                </p>

                <!-- Threshold only matters while auto-shortlisting is on. -->
                <div
                    v-if="toggle.key === 'ai_auto_shortlist_enabled' && form.ai_auto_shortlist_enabled"
                    class="mt-4 rounded-xl bg-muted/50 p-4"
                >
                    <label class="font-medium text-sm" for="ai-threshold">
                        Auto-shortlist at score
                    </label>
                    <div class="mt-2 flex items-center gap-3">
                        <input
                            id="ai-threshold"
                            v-model.number="form.ai_auto_shortlist_threshold"
                            type="range"
                            min="40"
                            max="100"
                            step="5"
                            class="h-2 w-full max-w-xs accent-orange-500"
                        />
                        <span class="w-14 shrink-0 text-right font-semibold tabular-nums">
                            {{ form.ai_auto_shortlist_threshold }}%
                        </span>
                    </div>
                    <p class="mt-2 text-xs text-muted-foreground">
                        {{ thresholdHint }}
                    </p>
                </div>

                <!-- Reject floor only matters while auto-reject is on. -->
                <div
                    v-if="toggle.key === 'ai_auto_reject_enabled' && form.ai_auto_reject_enabled"
                    class="mt-4 rounded-xl border border-rose-200 bg-rose-50/60 p-4 dark:border-rose-900 dark:bg-rose-950/30"
                >
                    <label class="font-medium text-sm" for="ai-reject-below">
                        Auto-reject below score
                    </label>
                    <div class="mt-2 flex items-center gap-3">
                        <input
                            id="ai-reject-below"
                            v-model.number="form.ai_auto_reject_below"
                            type="range"
                            min="5"
                            max="40"
                            step="5"
                            class="h-2 w-full max-w-xs accent-rose-500"
                        />
                        <span class="w-14 shrink-0 text-right font-semibold tabular-nums">
                            {{ form.ai_auto_reject_below }}%
                        </span>
                    </div>
                    <p class="mt-2 text-xs text-muted-foreground">{{ rejectHint }}</p>
                </div>
            </div>

            <!-- Applicants arrive in batches (ApplicantAccess). -->
            <div class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                <h3 class="flex items-center gap-2 text-base font-semibold"><Layers class="size-4 text-primary" /> Applicants in batches</h3>
                <p class="mt-1 text-sm text-muted-foreground">
                    An employer sees a job's applicants a batch at a time, oldest first. The next batch opens once every
                    applicant shown so far is shortlisted, hired or rejected. Shortlisted and hired applicants always stay
                    visible, even after the employer's plan ends.
                </p>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <label class="text-sm font-medium">
                        First batch
                        <input v-model.number="form.applicant_first_batch" type="number" min="1" max="500" :class="inputClass" />
                    </label>
                    <label class="text-sm font-medium">
                        Each batch after that
                        <input v-model.number="form.applicant_next_batch" type="number" min="1" max="500" :class="inputClass" />
                    </label>
                </div>
            </div>

            </div>

            <div class="flex justify-end">
                <button
                    class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95"
                    @click="save"
                >
                    <Check class="size-4" /> Save
                </button>
            </div>
        </section>

        <div class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
            <h2 class="flex items-center gap-2 text-lg font-semibold"><Building2 class="size-4 text-primary" /> Website</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Company and contact details printed across the website, the emails and both apps. Tax invoices use
                the company here too, unless a seller is set under Billing &amp; GST below.
            </p>

            <div v-for="group in websiteFields" :key="group.group" class="mt-5 border-t pt-4">
                <h3 class="text-base font-semibold">{{ group.group }}</h3>
                <p class="mt-0.5 text-xs text-muted-foreground">{{ group.hint }}</p>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <label v-for="field in group.fields" :key="field.key" class="text-sm font-medium" :class="field.long ? 'sm:col-span-2' : ''">
                        {{ field.label }}
                        <textarea v-if="field.long" v-model="website[field.key]" rows="2" :class="inputClass" />
                        <input
                            v-else
                            v-model="website[field.key]"
                            :type="field.type ?? 'text'"
                            :placeholder="field.placeholder"
                            :class="[inputClass, field.key === 'gstin' ? 'uppercase tracking-wider' : '']"
                        />
                        <span v-if="website.errors[field.key]" class="mt-1 block text-xs text-rose-600">{{ website.errors[field.key] }}</span>
                        <span v-else-if="field.help" class="mt-1 block text-xs font-normal text-muted-foreground">{{ field.help }}</span>
                    </label>
                </div>
            </div>

            <div class="mt-5 flex justify-end border-t pt-4">
                <button
                    class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95 disabled:opacity-50"
                    :disabled="website.processing"
                    @click="saveWebsite"
                >
                    <Check class="size-4" /> Save website
                </button>
            </div>
        </div>

        <div class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="flex items-center gap-2 text-lg font-semibold"><Receipt class="size-4 text-primary" /> Billing &amp; GST</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        GST is added on top of every plan price and collected in the same Razorpay payment. A buyer in
                        the seller's state pays CGST + SGST (half each); any other state pays IGST. The buyer's state is
                        read from their GSTIN, else from their profile. Changing the rate only affects new purchases —
                        issued invoices keep theirs.
                    </p>
                </div>
                <button
                    type="button"
                    role="switch"
                    :aria-checked="billing.gst_enabled"
                    aria-label="Charge GST"
                    class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition"
                    :class="billing.gst_enabled ? 'bg-emerald-500' : 'bg-muted'"
                    @click="billing.gst_enabled = !billing.gst_enabled"
                >
                    <span
                        class="inline-block size-5 transform rounded-full bg-white shadow transition"
                        :class="billing.gst_enabled ? 'translate-x-5' : 'translate-x-0.5'"
                    />
                </button>
            </div>

            <div class="mt-5 grid items-start gap-6 border-t pt-5 xl:grid-cols-2">
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="text-sm font-medium">
                    GST rate (%)
                    <input v-model.number="billing.gst_percent" type="number" min="0" max="28" step="0.01" :class="inputClass" :disabled="!billing.gst_enabled" />
                    <span v-if="billing.errors.gst_percent" class="mt-1 block text-xs text-rose-600">{{ billing.errors.gst_percent }}</span>
                </label>
                <label class="text-sm font-medium">
                    SAC code
                    <input v-model="billing.sac_code" type="text" inputmode="numeric" maxlength="8" :class="inputClass" />
                    <span v-if="billing.errors.sac_code" class="mt-1 block text-xs text-rose-600">{{ billing.errors.sac_code }}</span>
                    <span v-else class="mt-1 block text-xs font-normal text-muted-foreground">Printed on every invoice. Confirm the right code with your CA.</span>
                </label>
                <label class="text-sm font-medium sm:col-span-2">
                    Seller legal name
                    <input v-model="billing.seller_name" type="text" :class="inputClass" />
                    <span v-if="billing.errors.seller_name" class="mt-1 block text-xs text-rose-600">{{ billing.errors.seller_name }}</span>
                </label>
                <label class="text-sm font-medium sm:col-span-2">
                    Seller address (with city and PIN)
                    <textarea v-model="billing.seller_address" rows="2" :class="inputClass" />
                    <span v-if="billing.errors.seller_address" class="mt-1 block text-xs text-rose-600">{{ billing.errors.seller_address }}</span>
                </label>
                <label class="text-sm font-medium sm:col-span-2">
                    Seller GSTIN
                    <input v-model="billing.seller_gstin" type="text" maxlength="15" :class="[inputClass, 'uppercase tracking-wider']" />
                    <span v-if="billing.errors.seller_gstin" class="mt-1 block text-xs text-rose-600">{{ billing.errors.seller_gstin }}</span>
                    <span v-else class="mt-1 block text-xs font-normal text-muted-foreground">
                        Registered in <strong class="text-foreground">{{ sellerState ?? 'unknown state' }}</strong> —
                        buyers there pay CGST + SGST, everyone else IGST.
                    </span>
                </label>
                <label class="text-sm font-medium sm:col-span-2">
                    Send a copy of every invoice to
                    <input v-model="billing.invoice_copy_email" type="email" placeholder="accounts@example.com" :class="inputClass" />
                    <span v-if="billing.errors.invoice_copy_email" class="mt-1 block text-xs text-rose-600">{{ billing.errors.invoice_copy_email }}</span>
                    <span v-else class="mt-1 block text-xs font-normal text-muted-foreground">Optional. Gets the same email and PDF the employer gets, for your own records.</span>
                </label>
            </div>

            <div>
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-xs uppercase tracking-wide text-muted-foreground">
                        <tr>
                            <th class="px-3 py-2 font-medium">Plan</th>
                            <th class="px-3 py-2 text-right font-medium">Price</th>
                            <th class="px-3 py-2 text-right font-medium">GST {{ rate }}%</th>
                            <th class="px-3 py-2 text-right font-medium">Customer pays</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="plan in planPreview" :key="plan.name">
                            <td class="px-3 py-2 font-medium">{{ plan.name }} <span class="text-xs font-normal capitalize text-muted-foreground">/ {{ plan.interval_label ?? plan.interval }}</span></td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ inr(plan.price) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ inr(plan.gst) }}
                                <div v-if="plan.gst" class="text-[11px] text-muted-foreground">
                                    {{ sellerState ?? 'Same state' }}: CGST {{ inr(plan.cgst) }} + SGST {{ inr(plan.sgst) }} · other states: IGST {{ inr(plan.gst) }}
                                </div>
                            </td>
                            <td class="px-3 py-2 text-right font-semibold tabular-nums">{{ inr(plan.total) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-xs text-muted-foreground">
                Every payment, renewals included, gets its own invoice, numbered {{ props.billing.invoice_prefix }}/YY-YY/00001 onwards in each financial year and emailed to the employer. Plan prices and limits are edited under Plans.
            </p>
            </div>
            </div>

            <div class="mt-5 flex justify-end border-t pt-4">
                <button
                    class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95 disabled:opacity-50"
                    :disabled="billing.processing"
                    @click="saveBilling"
                >
                    <Check class="size-4" /> Save billing
                </button>
            </div>
        </div>

        <div class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
            <h2 class="flex items-center gap-2 text-lg font-semibold"><Smartphone class="size-4 text-primary" /> Mobile apps</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                The apps check these on launch. Below the minimum version an app must update before it can be used;
                below the latest it only offers the update. Blank means no check.
            </p>

            <div class="mt-4 overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-xs uppercase tracking-wide text-muted-foreground">
                        <tr>
                            <th class="px-3 py-2 font-medium">App</th>
                            <th class="w-44 px-3 py-2 font-medium">Latest</th>
                            <th class="w-44 px-3 py-2 font-medium">Minimum</th>
                            <th class="px-3 py-2 font-medium">Store link</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <template v-for="app in appNames" :key="app">
                            <tr v-for="platform in platforms" :key="`${app}-${platform}`">
                                <td class="whitespace-nowrap px-3 py-2 font-medium">{{ app === 'worker' ? 'Karigar' : 'Employer' }} · {{ platform === 'ios' ? 'iOS' : 'Android' }}</td>
                                <td class="px-3 py-2">
                                    <input v-model="apps.versions[app][platform].latest" placeholder="1.4.2" :class="[inputClass, 'mt-0 w-full min-w-24']" />
                                    <span v-if="appErrors[`versions.${app}.${platform}.latest`]" class="mt-1 block text-xs text-rose-600">{{ appErrors[`versions.${app}.${platform}.latest`] }}</span>
                                </td>
                                <td class="px-3 py-2">
                                    <input v-model="apps.versions[app][platform].min" placeholder="1.2.0" :class="[inputClass, 'mt-0 w-full min-w-24']" />
                                    <span v-if="appErrors[`versions.${app}.${platform}.min`]" class="mt-1 block text-xs text-rose-600">{{ appErrors[`versions.${app}.${platform}.min`] }}</span>
                                </td>
                                <td class="px-3 py-2">
                                    <input
                                        v-model="apps.versions[app][platform].store_url"
                                        :placeholder="platform === 'ios' ? 'https://apps.apple.com/…' : 'https://play.google.com/store/apps/details?id=…'"
                                        :class="[inputClass, 'mt-0 w-full min-w-56']"
                                    />
                                    <span v-if="appErrors[`versions.${app}.${platform}.store_url`]" class="mt-1 block text-xs text-rose-600">{{ appErrors[`versions.${app}.${platform}.store_url`] }}</span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <!-- Each app has its own update message and maintenance switch. -->
            <div class="mt-5 grid items-start gap-5 lg:grid-cols-2">
                <div
                    v-for="app in appNames"
                    :key="app"
                    class="rounded-xl border p-4"
                    :class="apps.settings[app].maintenance ? 'border-rose-500/40 bg-rose-500/5' : ''"
                >
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-base font-semibold">{{ appLabel(app) }}</h3>
                        <span
                            class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                            :class="apps.settings[app].maintenance ? 'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'"
                        >
                            {{ apps.settings[app].maintenance ? 'In maintenance' : 'Live' }}
                        </span>
                    </div>

                    <label class="mt-3 block text-sm font-medium">
                        Update message (optional)
                        <input v-model="apps.settings[app].update_message" placeholder="New: apply with one tap, faster job feed." :class="inputClass" />
                        <span v-if="appErrors[`settings.${app}.update_message`]" class="mt-1 block text-xs text-rose-600">{{ appErrors[`settings.${app}.update_message`] }}</span>
                        <span v-else class="mt-1 block text-xs font-normal text-muted-foreground">Shown with the update prompt in the {{ appLabel(app) }}.</span>
                    </label>

                    <div class="mt-4 border-t pt-4">
                        <label class="flex items-center gap-2 text-sm font-semibold">
                            <input v-model="apps.settings[app].maintenance" type="checkbox" class="size-4 accent-rose-600" />
                            Maintenance mode
                        </label>
                        <p class="mt-1 text-xs text-muted-foreground">
                            While on, the {{ appLabel(app) }} shows a maintenance screen and its requests are refused. The
                            {{ appLabel(app === 'worker' ? 'employer' : 'worker') }}, this website and the admin panel keep working.
                        </p>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            <label class="text-sm font-medium sm:col-span-2">
                                Message for users
                                <input v-model="apps.settings[app].maintenance_message" placeholder="We are improving Super Karigar. Back soon." :class="inputClass" />
                            </label>
                            <label class="text-sm font-medium">
                                Back by (optional, India time)
                                <input v-model="apps.settings[app].maintenance_until" type="datetime-local" :class="inputClass" />
                                <span v-if="appErrors[`settings.${app}.maintenance_until`]" class="mt-1 block text-xs text-rose-600">{{ appErrors[`settings.${app}.maintenance_until`] }}</span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-5 flex justify-end border-t pt-4">
                <button
                    class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95 disabled:opacity-50"
                    :disabled="apps.processing"
                    @click="saveApps"
                >
                    <Check class="size-4" /> Save app settings
                </button>
            </div>
        </div>
        </fieldset>
    </div>
</template>
