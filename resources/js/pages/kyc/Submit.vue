<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, BadgeCheck, Building2, CircleCheck, Clock, FileQuestion, Fingerprint, ShieldCheck, Upload } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type DocKey = 'aadhaar' | 'pan' | 'gst' | 'address_proof';

interface DocCheck {
    status: 'passed' | 'invalid' | 'error';
    via: 'registry' | 'digilocker';
    verified: boolean;
    name_matches: boolean | null;
    message: string | null;
}

interface DocSummary {
    type: DocKey;
    label: string;
    missing: boolean;
    // An optional document (GST) that was left out.
    not_given?: boolean;
    number: string | null;
    has_file: boolean;
    alternate: { type: string; label: string; number: string | null; has_file: boolean; reason: string | null } | null;
    check: DocCheck | null;
    // A residence proof: which kind was sent.
    proof_type?: string | null;
    proof_type_label?: string | null;
}

interface Kyc {
    status: 'pending' | 'verified' | 'rejected';
    remarks: string | null;
    business_type: string | null;
    auto_verified: boolean;
    documents: DocSummary[];
}

interface DocSpec {
    key: DocKey;
    label: string;
    // Null for the residence proof, which is a kind of proof and its file.
    number_field: string | null;
    hint: string;
    // GST: may be left empty.
    optional: boolean;
    alternates: { key: string; label: string }[];
    proof_types: { key: string; label: string }[] | null;
}

const props = defineProps<{
    role: 'worker' | 'employer';
    kyc: Kyc | null;
    business: { business_type: string | null; legal_name: string | null; registered_address: string | null; gstin?: string | null; pan_number?: string | null } | null;
    verification: { required: boolean; can_post_jobs: boolean; message: string | null } | null;
    applyVerification: { required: boolean; can_apply: boolean; message: string | null } | null;
    digilocker: { available: boolean; verified: boolean; name: string | null; masked_aadhaar: string | null };
    digilockerGst: {
        available: boolean;
        consent_text: string;
        verified: boolean;
        gstin: string | null;
        legal_name: string | null;
        trade_name: string | null;
        address: string | null;
        business_type: string | null;
    } | null;
    autoVerify: boolean;
    signingUp: boolean;
    reference: {
        business_types: { key: string; label: string; documents: DocKey[] }[];
        worker_documents: DocKey[];
        photo_required: Record<'employer' | 'worker', boolean>;
        documents: DocSpec[];
    };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Verification', href: '/kyc' }] },
});

const isEmployer = props.role === 'employer';
// Always of an employer; of a karigar when the admin says so.
const photoRequired = props.reference.photo_required[isEmployer ? 'employer' : 'worker'];
const editing = ref(false);

// A GST record DigiLocker just fetched fills in what the trip there lost.
const gst = props.digilockerGst?.verified ? props.digilockerGst : null;

const form = useForm<Record<string, string | boolean | File | null>>({
    business_type: props.business?.business_type ?? gst?.business_type ?? '',
    legal_name: gst?.legal_name ?? props.business?.legal_name ?? '',
    registered_address: props.business?.registered_address ?? gst?.address ?? '',
    aadhaar_number: '',
    pan_number: props.business?.pan_number ?? '',
    gstin: gst?.gstin ?? props.business?.gstin ?? '',
    address_proof_type: props.kyc?.documents.find((d) => d.type === 'address_proof')?.proof_type ?? '',
    address_proof_doc: null,
    ...Object.fromEntries(
        (['aadhaar', 'pan', 'gst'] as DocKey[]).flatMap((d) => {
            const previous = props.kyc?.documents.find((x) => x.type === d);

            return [
                [`${d}_doc`, null],
                // "I don't have a GST" stays ticked when it was left out.
                [`${d}_missing`, (previous?.missing || previous?.not_given) ?? false],
                [`${d}_alt_type`, previous?.alternate?.type ?? ''],
                [`${d}_alt_number`, ''],
                [`${d}_alt_doc`, null],
            ];
        }),
    ),
});

const specs = computed(() => {
    const keys = isEmployer
        ? (props.reference.business_types.find((b) => b.key === form.business_type)?.documents ?? [])
        : props.reference.worker_documents;

    return keys.map((k) => props.reference.documents.find((d) => d.key === k)!);
});

const showForm = computed(() => !props.kyc || props.kyc.status === 'rejected' || editing.value);

const statusPill: Record<string, string> = {
    verified: 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-300',
    rejected: 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300',
    pending: 'bg-amber-500/10 text-amber-600 ring-amber-500/20 dark:text-amber-300',
};

const onFile = (field: string, e: Event) => {
    form[field] = (e.target as HTMLInputElement).files?.[0] ?? null;
};

const fileName = (field: string) => (form[field] instanceof File ? (form[field] as File).name : null);

const hasStoredFile = (doc: DocKey, alt: boolean) => {
    const prev = props.kyc?.documents.find((d) => d.type === doc);

    return alt ? !!prev?.alternate?.has_file : !!prev?.has_file;
};

const err = (field: string) => (form.errors as Record<string, string | undefined>)[field];

// Every document but the residence proof has a number field.
const numberField = (spec: DocSpec) => spec.number_field ?? '';

// DigiLocker: the server answers with a redirect to DigiLocker's sign-in.
const openingDigilocker = ref(false);
const startDigilocker = () => {
    openingDigilocker.value = true;
    router.post('/kyc/digilocker', {}, { onFinish: () => (openingDigilocker.value = false) });
};

// GST through DigiLocker: the typed GSTIN is fetched from GSTN after the same sign-in.
const gstForm = useForm({ gstin: '', consent: false, business_type: '' });
const startGst = () =>
    gstForm
        .transform((data) => ({ ...data, gstin: form.gstin, business_type: form.business_type }))
        .post('/kyc/digilocker/gst', { preserveScroll: true });
const gstVerified = computed(
    () => !!gst && String(form.gstin).replace(/\s+/g, '').toUpperCase() === gst.gstin,
);

// A pending submission whose Aadhaar was typed in can still be sped up through DigiLocker.
const aadhaarAsked = computed(() => !!props.kyc?.documents.some((d) => d.type === 'aadhaar' && !d.missing));
const offerDigilockerWhilePending = computed(
    () => props.digilocker.available && !props.digilocker.verified && props.kyc?.status === 'pending' && aadhaarAsked.value,
);

// A number typed without its photo: there is nothing to check it against.
const photoMissing = (d: DocSummary) =>
    props.kyc?.status === 'pending' && !d.missing && !d.not_given && !d.has_file && d.type !== 'address_proof' && d.check?.via !== 'digilocker';
const lacksPhoto = computed(() => !!props.kyc?.documents.some(photoMissing));

// The Aadhaar number on file stays when only the photo is sent.
const aadhaarOnFile = computed(() => props.kyc?.documents.find((d) => d.type === 'aadhaar' && !d.missing)?.number ?? null);

const checkLine = (d: DocSummary): { tone: 'ok' | 'warn'; text: string } | null => {
    if (!d.check) {
        return null;
    }

    if (d.check.verified) {
        return { tone: 'ok', text: d.check.via === 'digilocker' ? 'Verified through DigiLocker' : 'Checked with government records' };
    }

    if (d.check.status === 'passed' && d.check.name_matches === false) {
        return { tone: 'warn', text: 'Name does not match your other documents — our team will check' };
    }

    return { tone: 'warn', text: d.check.message ?? 'Could not be checked automatically — our team will check' };
};

const submit = () =>
    form.post('/kyc', {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => (editing.value = false),
    });
</script>

<template>
    <Head title="Verification" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader
            :icon="ShieldCheck"
            :title="isEmployer ? 'Business verification' : 'KYC Verification'"
            :description="isEmployer
                ? (props.verification?.required ? 'Verify your business to post jobs' : 'Verify your business to get the verified badge')
                : (props.applyVerification?.required ? 'Verify your Aadhaar to apply to jobs' : 'Verify your Aadhaar to get the verified badge')"
        />

        <div
            v-if="!signingUp && verification && !verification.can_post_jobs && verification.message"
            class="rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-800 dark:text-amber-300"
        >
            {{ verification.message }}
        </div>

        <div v-if="signingUp" class="rounded-2xl border border-orange-500/30 bg-orange-500/10 px-4 py-3 text-sm text-orange-800 dark:text-orange-200">
            <p class="font-semibold">{{ $t(isEmployer ? 'setup.kycLastTitle' : 'workerSetup.kycLastTitle') }}</p>
            <p class="mt-0.5">{{ $t(isEmployer ? 'setup.kycLastText' : 'workerSetup.kycLastText') }}</p>
        </div>

        <div
            v-else-if="applyVerification && !applyVerification.can_apply && applyVerification.message"
            class="rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-800 dark:text-amber-300"
        >
            {{ applyVerification.message }}
        </div>

        <!-- Status card -->
        <div v-if="kyc" class="rounded-2xl border bg-card p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <span class="text-sm font-medium text-muted-foreground">Current status</span>
                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ring-1 ring-inset" :class="statusPill[kyc.status]">
                    {{ kyc.status }}
                </span>
            </div>
            <ul class="mt-3 space-y-1.5 text-sm text-muted-foreground">
                <li v-for="d in kyc.documents" :key="d.type">
                    <span class="font-medium text-foreground">{{ d.label }}:</span>{{ ' ' }}
                    <template v-if="d.missing && d.alternate">
                        not available — sent {{ d.alternate.label }}<span v-if="d.alternate.number" class="font-mono"> ({{ d.alternate.number }})</span>
                    </template>
                    <template v-else-if="d.not_given">not given (optional)</template>
                    <template v-else-if="d.type === 'address_proof'">{{ d.proof_type_label ?? '—' }}</template>
                    <span v-else class="font-mono">{{ d.number ?? '—' }}</span>
                    <span
                        v-if="checkLine(d)"
                        class="mt-0.5 flex items-center gap-1 text-xs"
                        :class="checkLine(d)!.tone === 'ok' ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-400'"
                    >
                        <CircleCheck v-if="checkLine(d)!.tone === 'ok'" class="size-3.5" />
                        <AlertTriangle v-else class="size-3.5" />
                        {{ checkLine(d)!.text }}
                    </span>
                    <span v-if="photoMissing(d)" class="mt-0.5 flex items-center gap-1 text-xs text-amber-700 dark:text-amber-400">
                        <AlertTriangle class="size-3.5" />
                        Photo not sent yet. Upload it so that we can verify you.
                    </span>
                </li>
                <li v-if="kyc.status === 'rejected' && kyc.remarks" class="text-rose-600 dark:text-rose-400">Reason: {{ kyc.remarks }}</li>
            </ul>
            <button
                v-if="kyc.status === 'pending' && !editing"
                type="button"
                class="mt-3 text-sm font-semibold text-primary underline-offset-2 hover:underline"
                @click="editing = true"
            >
                {{ lacksPhoto ? 'Upload the photo' : 'Edit and resubmit' }}
            </button>
        </div>

        <div v-if="kyc && kyc.status === 'verified' && !editing" class="flex items-center gap-3 rounded-2xl border border-emerald-500/30 bg-emerald-500/5 p-5">
            <span class="flex size-10 items-center justify-center rounded-full bg-emerald-500/15 text-emerald-700 dark:text-emerald-300"><BadgeCheck class="size-6" /></span>
            <div>
                <p class="font-semibold">You're verified</p>
                <p class="text-sm text-muted-foreground">
                    {{ kyc.auto_verified ? 'Your documents matched government records.' : 'Your documents have been approved.' }}
                    <template v-if="applyVerification?.required">You can apply to jobs.</template>
                </p>
            </div>
        </div>

        <div v-else-if="kyc && kyc.status === 'pending' && !editing" class="flex items-center gap-3 rounded-2xl border border-amber-500/30 bg-amber-500/5 p-5">
            <span class="flex size-10 items-center justify-center rounded-full bg-amber-500/15 text-amber-600 dark:text-amber-300"><Clock class="size-6" /></span>
            <div>
                <p class="font-semibold">Under review</p>
                <p class="text-sm text-muted-foreground">Our team checks submissions by hand, usually within a working day.</p>
            </div>
        </div>

        <div v-if="offerDigilockerWhilePending && !editing" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-5 shadow-sm">
            <div>
                <p class="font-semibold">Skip the wait</p>
                <p class="text-sm text-muted-foreground">Verify your Aadhaar through DigiLocker and get verified in a minute.</p>
            </div>
            <button
                type="button"
                :disabled="openingDigilocker"
                class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 disabled:opacity-60"
                @click="startDigilocker"
            >
                <Fingerprint class="size-4" /> Verify with DigiLocker
            </button>
        </div>

        <form v-if="showForm" class="grid items-start gap-5 lg:grid-cols-2" @submit.prevent="submit">
            <!-- Business details (employers) -->
            <section v-if="isEmployer" class="rounded-2xl border bg-card p-5 shadow-sm md:p-6 lg:col-span-2">
                <h2 class="mb-4 flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                    <Building2 class="size-4 text-orange-500" /> Business details
                </h2>
                <div class="grid gap-4">
                    <div class="grid gap-2">
                        <Label for="business_type">Business type</Label>
                        <select id="business_type" v-model="form.business_type" class="h-10 rounded-md border bg-background px-3 text-sm">
                            <option value="" disabled>Select…</option>
                            <option v-for="b in reference.business_types" :key="b.key" :value="b.key">{{ b.label }}</option>
                        </select>
                        <InputError :message="err('business_type')" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="legal_name">{{ form.business_type === 'individual' ? 'Full name (as on Aadhaar)' : 'Legal business name' }}</Label>
                        <Input id="legal_name" v-model="form.legal_name as string" />
                        <InputError :message="err('legal_name')" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="registered_address">{{ form.business_type === 'individual' ? 'Address' : 'Registered address' }}</Label>
                        <textarea id="registered_address" v-model="form.registered_address as string" rows="2" class="rounded-md border bg-background px-3 py-2 text-sm" />
                        <InputError :message="err('registered_address')" />
                    </div>
                </div>
            </section>

            <!-- One card per document -->
            <section v-for="spec in specs" :key="spec.key" class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                <!-- Residence proof: pick which proof, then its photo. No number, nothing in its place. -->
                <template v-if="spec.key === 'address_proof'">
                    <h2 class="mb-1 text-sm font-semibold">{{ spec.label }}</h2>
                    <p class="mb-4 text-xs text-muted-foreground">{{ spec.hint }}</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="address_proof_type">Proof you are sending</Label>
                            <select id="address_proof_type" v-model="form.address_proof_type" class="h-10 rounded-md border bg-background px-3 text-sm">
                                <option value="" disabled>Select…</option>
                                <option v-for="p in spec.proof_types ?? []" :key="p.key" :value="p.key">{{ p.label }}</option>
                            </select>
                            <InputError :message="err('address_proof_type')" />
                        </div>
                        <div class="grid gap-2">
                            <Label>Photo / PDF</Label>
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-dashed bg-muted/30 px-4 py-2.5 text-xs transition hover:border-orange-500/50">
                                <Upload class="size-4 text-orange-500" />
                                <span class="truncate">{{ fileName('address_proof_doc') ?? (hasStoredFile('address_proof', false) ? 'On file — upload to replace' : 'Upload image / PDF') }}</span>
                                <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="hidden" @change="onFile('address_proof_doc', $event)" />
                            </label>
                            <InputError :message="err('address_proof_doc')" />
                        </div>
                    </div>
                </template>

                <template v-else>
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h2 class="text-sm font-semibold">{{ spec.label }} <span v-if="spec.optional" class="font-normal text-muted-foreground">(optional)</span></h2>
                    <label class="flex cursor-pointer items-center gap-2 text-xs text-muted-foreground">
                        <input v-model="form[`${spec.key}_missing`]" type="checkbox" class="size-4 accent-orange-600" />
                        {{ spec.key === 'gst' ? "I don't have a GST" : "I don't have this" }}
                    </label>
                </div>

                <!-- Aadhaar already verified through DigiLocker: nothing to type. -->
                <div
                    v-if="spec.key === 'aadhaar' && !form.aadhaar_missing && digilocker.verified"
                    class="flex items-center gap-3 rounded-xl bg-emerald-500/10 px-4 py-3 text-sm text-emerald-800 dark:text-emerald-300"
                >
                    <CircleCheck class="size-5 shrink-0" />
                    <div>
                        <p class="font-semibold">Verified through DigiLocker</p>
                        <p class="text-xs opacity-80">{{ digilocker.name }} · <span class="font-mono">{{ digilocker.masked_aadhaar }}</span></p>
                    </div>
                </div>

                <template v-else-if="!form[`${spec.key}_missing`]">
                <p v-if="spec.optional" class="mb-4 text-xs text-muted-foreground">If you enter a GST number, add its certificate too.</p>
                <div v-if="spec.key === 'aadhaar' && digilocker.available" class="mb-4 grid gap-2">
                    <button
                        type="button"
                        :disabled="openingDigilocker"
                        class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 disabled:opacity-60"
                        @click="startDigilocker"
                    >
                        <Fingerprint class="size-4" /> Verify with DigiLocker
                    </button>
                    <p class="text-center text-xs text-muted-foreground">Instant. Or type your Aadhaar number below and our team will check it.</p>
                </div>
                <div
                    v-if="spec.key === 'gst' && gstVerified"
                    class="mb-4 flex items-center gap-3 rounded-xl bg-emerald-500/10 px-4 py-3 text-sm text-emerald-800 dark:text-emerald-300"
                >
                    <CircleCheck class="size-5 shrink-0" />
                    <div>
                        <p class="font-semibold">GST verified through DigiLocker</p>
                        <p class="text-xs opacity-80">{{ gst?.legal_name }}<template v-if="gst?.trade_name"> · {{ gst.trade_name }}</template></p>
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label :for="numberField(spec)">Number</Label>
                        <Input :id="numberField(spec)" v-model="form[numberField(spec)] as string" :placeholder="(spec.key === 'aadhaar' && aadhaarOnFile) || spec.hint" class="uppercase" />
                        <p v-if="spec.key === 'aadhaar' && aadhaarOnFile" class="text-xs text-muted-foreground">Leave it empty to keep this number and send only the photo.</p>
                        <InputError :message="err(numberField(spec))" />
                    </div>
                    <div class="grid gap-2">
                        <Label>Photo / PDF <span v-if="(!photoRequired && !lacksPhoto) || (spec.key === 'gst' && gstVerified)" class="font-normal text-muted-foreground">(optional)</span></Label>
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-dashed bg-muted/30 px-4 py-2.5 text-xs transition hover:border-orange-500/50">
                            <Upload class="size-4 text-orange-500" />
                            <span class="truncate">{{ fileName(`${spec.key}_doc`) ?? (hasStoredFile(spec.key, false) ? 'On file — upload to replace' : 'Upload image / PDF') }}</span>
                            <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="hidden" @change="onFile(`${spec.key}_doc`, $event)" />
                        </label>
                        <InputError :message="err(`${spec.key}_doc`)" />
                    </div>
                </div>
                <div v-if="spec.key === 'gst' && digilockerGst?.available && !gstVerified" class="mt-4 grid gap-2">
                    <label class="flex cursor-pointer items-start gap-2 text-xs text-muted-foreground">
                        <input v-model="gstForm.consent" type="checkbox" class="mt-0.5 size-4 shrink-0 accent-orange-600" />
                        {{ digilockerGst.consent_text }}
                    </label>
                    <InputError :message="gstForm.errors.consent" />
                    <button
                        type="button"
                        :disabled="gstForm.processing || !form.gstin || !gstForm.consent"
                        class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 disabled:opacity-60"
                        @click="startGst"
                    >
                        <Fingerprint class="size-4" /> Verify GST with DigiLocker
                    </button>
                    <InputError :message="gstForm.errors.gstin" />
                    <p class="text-center text-xs text-muted-foreground">Type your GSTIN above first. No photo is needed after this. Photos you already picked on this page have to be picked again.</p>
                </div>
                </template>

                <div v-else class="grid gap-4">
                    <p class="flex items-start gap-2 rounded-xl bg-muted/50 px-3 py-2 text-xs text-muted-foreground">
                        <FileQuestion class="mt-0.5 size-4 shrink-0" />
                        {{ spec.optional
                            ? 'That is fine, you can submit without it. If you have another business proof, you can add it here.'
                            : 'Send another document instead. Our team will check it by hand.' }}
                    </p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label>Document you have <span v-if="spec.optional" class="font-normal text-muted-foreground">(optional)</span></Label>
                            <select v-model="form[`${spec.key}_alt_type`]" class="h-10 rounded-md border bg-background px-3 text-sm">
                                <option value="" :disabled="!spec.optional">{{ spec.optional ? 'None' : 'Select…' }}</option>
                                <option v-for="a in spec.alternates" :key="a.key" :value="a.key">{{ a.label }}</option>
                            </select>
                            <InputError :message="err(`${spec.key}_alt_type`)" />
                        </div>
                        <div class="grid gap-2">
                            <Label>Its number <span v-if="!isEmployer" class="font-normal text-muted-foreground">(optional)</span></Label>
                            <Input v-model="form[`${spec.key}_alt_number`] as string" />
                            <InputError :message="err(`${spec.key}_alt_number`)" />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label>Photo / PDF</Label>
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-dashed bg-muted/30 px-4 py-2.5 text-xs transition hover:border-orange-500/50">
                            <Upload class="size-4 text-orange-500" />
                            <span class="truncate">{{ fileName(`${spec.key}_alt_doc`) ?? (hasStoredFile(spec.key, true) ? 'On file — upload to replace' : 'Upload image / PDF') }}</span>
                            <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="hidden" @change="onFile(`${spec.key}_alt_doc`, $event)" />
                        </label>
                        <InputError :message="err(`${spec.key}_alt_doc`)" />
                    </div>
                </div>
                </template>
            </section>

            <div class="lg:col-span-2">
            <button
                type="submit"
                :disabled="form.processing || (isEmployer && !form.business_type)"
                class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-6 py-2.5 text-sm font-semibold text-white shadow-lg shadow-orange-600/25 transition hover:opacity-90 active:scale-95 disabled:opacity-50"
            >
                Submit for verification
            </button>
            <p v-if="autoVerify && specs.some((s) => s.key === 'pan') && specs.some((s) => s.key === 'aadhaar')" class="mt-2 text-xs text-muted-foreground">
                Verify Aadhaar with DigiLocker first: a PAN that matches your DigiLocker is approved the moment you submit.
            </p>
            </div>
        </form>
    </div>
</template>
