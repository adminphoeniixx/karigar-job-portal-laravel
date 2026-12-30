<?php

namespace App\Http\Requests;

use App\Models\KycCheck;
use App\Models\KycDocument;
use App\Models\User;
use App\Rules\BusinessName;
use App\Rules\SafeUpload;
use App\Rules\ValidAadhaar;
use App\Rules\ValidGstin;
use App\Services\Kyc\KycAutoVerifier;
use App\Support\Gstin;
use App\Support\KycRequirements;
use App\Support\WorkerSetup;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Verification submission, worker or employer. Which documents are asked for
 * comes from {@see KycRequirements}; for each one the user either gives its
 * number, or sets `{doc}_missing` and offers an alternate ID and its photo
 * instead. An Aadhaar verified through DigiLocker needs no number at all.
 * A residence proof (individuals) is `address_proof_type` + `address_proof_doc`.
 *
 * GST is optional: left empty, or marked missing with nothing in its place, it
 * is not given. A given one (or an alternate) is checked like the others.
 *
 * An employer must send a photo / PDF of every document and the number of an
 * alternate ID; a karigar's photo and alternate number stay optional (the
 * worker app does not ask for them). No reason is asked for a missing document
 * any more: `{doc}_reason` is still accepted from older app builds.
 */
class KycSubmitRequest extends FormRequest
{
    private ?KycDocument $existing = null;

    private KycCheck|false|null $digilocker = null;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('pan_number')) && $this->filled('pan_number')) {
            $merge['pan_number'] = strtoupper(preg_replace('/\s+/', '', $this->input('pan_number')));
        }

        if (is_string($this->input('gstin')) && $this->filled('gstin')) {
            $merge['gstin'] = Gstin::normalize($this->input('gstin'));
        }

        if ($this->filled('aadhaar_number')) {
            $merge['aadhaar_number'] = preg_replace('/\D+/', '', (string) $this->input('aadhaar_number'));
        }

        // The box left empty while a GST is on file keeps that GST; only
        // "I don't have a GST" takes it off.
        if (blank($this->input('gstin')) && ! $this->isMissing('gst') && in_array('gst', $this->documents(), true)
            && $this->existing()?->gst_doc_path !== null && filled($onFile = $this->account()?->employerProfile?->gstin)) {
            $merge['gstin'] = $onFile;
        }

        $this->merge($merge);
    }

    /**
     * Documents this submission has to cover.
     *
     * @return list<string>
     */
    public function documents(): array
    {
        return KycRequirements::documentsFor($this->role(), $this->businessType());
    }

    public function role(): string
    {
        return $this->user()?->isEmployer() ? 'employer' : 'worker';
    }

    public function businessType(): ?string
    {
        if ($this->role() !== 'employer') {
            return null;
        }

        $type = $this->input('business_type');

        return is_string($type) && array_key_exists($type, KycRequirements::BUSINESS_TYPES) ? $type : null;
    }

    public function isMissing(string $doc): bool
    {
        return $this->boolean($doc.'_missing');
    }

    /**
     * An optional document (GST) the user left out: no number and no photo,
     * or "I don't have this" with nothing offered instead.
     */
    public function isLeftOut(string $doc): bool
    {
        if (! KycRequirements::optional($doc)) {
            return false;
        }

        return $this->isMissing($doc)
            ? blank($this->input($doc.'_alt_type')) && blank($this->input($doc.'_alt_number')) && ! $this->hasFile($doc.'_alt_doc')
            : blank($this->input(KycRequirements::DOCUMENTS[$doc]['number_field'])) && ! $this->hasFile($doc.'_doc');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $kyc = $this->existing();
        $rules = [];
        // Employers send proof of everything; karigars keep the lighter form.
        $strict = KycRequirements::proofRequired($this->role());
        // At sign-up a typed Aadhaar always comes with its photo.
        $photo = KycRequirements::photoRequired($this->role()) || WorkerSetup::kycNeeded($this->user());

        if ($this->role() === 'employer') {
            $rules['business_type'] = ['required', 'string', Rule::in(array_keys(KycRequirements::BUSINESS_TYPES))];
            $rules['legal_name'] = ['required', 'string', 'min:2', 'max:150', new BusinessName];
            $rules['registered_address'] = ['required', 'string', 'max:500'];
        }

        foreach ($this->documents() as $doc) {
            // The residence proof: which kind it is, and the file (not needed
            // again when one is on file). No number, nothing in its place.
            if ($doc === 'address_proof') {
                $hasDoc = $kyc?->address_proof_doc_path !== null;
                $rules['address_proof_type'] = ['required', 'string', Rule::in(array_keys(KycRequirements::ADDRESS_PROOF_TYPES))];
                $rules['address_proof_doc'] = [$hasDoc ? 'nullable' : 'required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120', new SafeUpload];

                continue;
            }

            $spec = KycRequirements::DOCUMENTS[$doc];
            $rules[$doc.'_missing'] = ['nullable', 'boolean'];

            if ($this->isLeftOut($doc)) {
                continue;
            }

            if ($this->isMissing($doc)) {
                $hasAltDoc = ($kyc?->missing_documents[$doc]['doc_path'] ?? null) !== null;

                $rules[$doc.'_alt_type'] = ['required', 'string', Rule::in(array_keys(KycRequirements::ALTERNATES[$doc]))];
                $rules[$doc.'_alt_number'] = [$strict ? 'required' : 'nullable', 'string', 'max:50'];
                $rules[$doc.'_alt_doc'] = [$hasAltDoc ? 'nullable' : 'required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120', new SafeUpload];
                $rules[$doc.'_reason'] = ['nullable', 'string', 'max:500'];

                continue;
            }

            // An Aadhaar already verified through DigiLocker needs no number.
            $aadhaarViaDigilocker = $doc === 'aadhaar' && $this->digilockerAadhaar() !== null;
            // No photo either for what DigiLocker vouches for: that Aadhaar,
            // a PAN that is the one DigiLocker holds, or a GSTIN fetched through it.
            $vouched = $aadhaarViaDigilocker || ($doc === 'pan' && $this->panMatchesDigilocker())
                || ($doc === 'gst' && $this->gstFromDigilocker());
            // A photo already on file (a resubmission) need not be sent again.
            $hasDoc = $kyc?->{KycDocument::pathColumn($doc)} !== null;

            // The photo of a number already sent: it is not typed again.
            $numberOnFile = $doc === 'aadhaar' && $kyc?->aadhaar_number !== null && $this->hasFile('aadhaar_doc');

            $rules[$spec['number_field']] = [
                $aadhaarViaDigilocker || $numberOnFile ? 'nullable' : 'required', 'string',
                // A GSTIN and an Aadhaar number also have a check character to get right.
                match ($doc) {
                    'gst' => new ValidGstin,
                    'aadhaar' => new ValidAadhaar($this->user()?->locale),
                    default => 'regex:/'.$spec['pattern'].'/',
                },
            ];
            $rules[$doc.'_doc'] = [$photo && ! $vouched && ! $hasDoc ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120', new SafeUpload];
        }

        return $rules;
    }

    /**
     * A GSTIN carries the holder's PAN in characters 3–12, so the two must agree.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $docs = $this->documents();

            // A GSTIN already turned back has said what is wrong with it.
            if (! in_array('gst', $docs, true) || $this->isMissing('gst') || $this->isMissing('pan') || $validator->errors()->has('gstin')) {
                return;
            }

            $gstin = (string) $this->input('gstin');
            $pan = (string) $this->input('pan_number');

            if (strlen($gstin) === 15 && strlen($pan) === 10 && substr($gstin, 2, 10) !== $pan) {
                $validator->errors()->add('gstin', __('This GSTIN does not belong to the PAN given above.'));
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pan_number.regex' => 'PAN must be in the format ABCDE1234F.',
            'gstin.required' => 'Enter the GST number of this certificate, or remove the photo.',
            'aadhaar_number.required' => trans('kyc.aadhaar_number', [], $this->user()?->locale),
            'aadhaar_doc.required' => trans('kyc.aadhaar_photo', [], $this->user()?->locale),
            '*_alt_type.required' => 'Pick which document you are sending instead.',
            '*_alt_number.required' => 'Enter the number of the document you are sending instead.',
            '*_alt_doc.required' => 'Upload a photo of the document you are sending instead.',
            '*_doc.required' => 'Upload a photo or PDF of this document.',
            'address_proof_type.required' => 'Pick which residence proof you are sending.',
            'address_proof_type.in' => 'Pick a residence proof from the list.',
        ];
    }

    /**
     * The account being verified: an employer's team member verifies the owner's.
     */
    public function account(): ?User
    {
        $user = $this->user();

        return $user?->isEmployer() ? $user->employerAccount() : $user;
    }

    /**
     * The Aadhaar this account already verified through DigiLocker, if any.
     */
    public function digilockerAadhaar(): ?KycCheck
    {
        if ($this->digilocker !== null) {
            return $this->digilocker ?: null;
        }

        $account = $this->account();
        $check = $account ? KycAutoVerifier::digilockerAadhaar($account) : null;
        $this->digilocker = $check ?? false;

        return $check;
    }

    /**
     * Whether the PAN typed is the one this account's DigiLocker sign-in shared.
     */
    private function panMatchesDigilocker(): bool
    {
        $pan = $this->digilockerAadhaar()?->details['pan'] ?? null;

        return $pan !== null && $pan === $this->input('pan_number');
    }

    /**
     * Whether DigiLocker already fetched the GST record of the GSTIN typed.
     */
    private function gstFromDigilocker(): bool
    {
        $account = $this->account();
        $gstin = $this->input('gstin');

        return $account !== null && is_string($gstin) && $gstin !== '' && KycAutoVerifier::digilockerGst($account, $gstin) !== null;
    }

    private function existing(): ?KycDocument
    {
        return $this->existing ??= $this->account()?->kyc()->first();
    }
}
