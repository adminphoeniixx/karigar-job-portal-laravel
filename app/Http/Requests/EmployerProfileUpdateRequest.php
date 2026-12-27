<?php

namespace App\Http\Requests;

use App\Models\EmployerProfile;
use App\Rules\BusinessName;
use App\Rules\SafeUpload;
use App\Rules\ValidGstin;
use App\Support\Gstin;
use App\Support\ReferenceData;
use App\Support\Verification;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The business profile, saved a step at a time during sign-up and from Edit
 * profile, so every field is optional. Except on "Finish setup": the app sends
 * `finish: true` and then the profile must be whole — contact name, hiring as,
 * business name (not for an individual), industry, at least one kind of
 * karigar, city and state, counting what is already saved. "Skip for now"
 * simply does not send `finish`.
 *
 * Step 5 "Verify your business" ("Verify & Finish") asks a business or a
 * contractor for a GST number or, failing that, the business PAN; "Skip for
 * now" asks for neither. A GST number that is given must be a real-looking
 * GSTIN ({@see ValidGstin}), a PAN must look like one, and the two must
 * agree. The legal name (as on the GST certificate or PAN) is asked by the
 * website; the app builds out there have no box for it, so `finish` does not
 * insist on it here, and it is fixed once verification has passed. GST and PAN lose spaces and dashes and are saved in capitals; the PAN is
 * kept encrypted.
 */
class EmployerProfileUpdateRequest extends FormRequest
{
    /** Fields "Finish setup" needs, each either sent now or already saved. */
    public const FINISH_REQUIRED = ['name', 'hiring_as', 'company_name', 'industry', 'hiring_categories', 'city', 'state'];

    /** The saved profile, loaded once: false when there is none. */
    private EmployerProfile|false|null $saved = null;

    public function authorize(): bool
    {
        return $this->user()?->isEmployer() ?? false;
    }

    /**
     * Skills lose blanks and repeats (step 4's "+ Other" adds typed ones),
     * and the words after "Other" go when another industry is picked.
     */
    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_array($this->input('hiring_categories'))) {
            $seen = [];
            $merge['hiring_categories'] = collect($this->input('hiring_categories'))
                ->map(fn ($skill) => is_string($skill) ? trim(preg_replace('/\s+/u', ' ', $skill) ?? '') : $skill)
                ->filter(function ($skill) use (&$seen) {
                    // A blank chip ("" arrives as null) is simply dropped.
                    if ($skill === null) {
                        return false;
                    }
                    if (! is_string($skill)) {
                        return true;
                    }
                    $key = mb_strtolower($skill);
                    if ($skill === '' || isset($seen[$key])) {
                        return false;
                    }

                    return $seen[$key] = true;
                })
                ->values()
                ->all();
        }

        if (is_string($this->input('industry_other'))) {
            $merge['industry_other'] = trim($this->input('industry_other')) ?: null;
        }

        if ($this->exists('industry') && $this->input('industry') !== 'Other') {
            $merge['industry_other'] = null;
        }

        if (is_string($this->input('gstin'))) {
            $merge['gstin'] = Gstin::normalize($this->input('gstin')) ?: null;
        }

        if (is_string($this->input('area'))) {
            $merge['area'] = trim(preg_replace('/\s+/u', ' ', $this->input('area')) ?? '') ?: null;
        }

        // A new city without an area drops the old city's area (the website
        // and older app builds do not send one).
        if (! $this->exists('area') && $this->filled('city')) {
            $saved = $this->savedProfile();

            if ($saved?->area !== null && mb_strtolower(trim((string) $this->input('city'))) !== mb_strtolower((string) $saved->city)) {
                $merge['area'] = null;
            }
        }

        if (is_string($this->input('pan_number'))) {
            $merge['pan_number'] = strtoupper(preg_replace('/[\s.\-]+/u', '', $this->input('pan_number')) ?? '') ?: null;
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Contact-person name and email live on the user record, handled by the controller.
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->id)],
            'company_name' => ['nullable', 'string', 'max:255', new BusinessName],
            'legal_name' => ['nullable', 'string', 'min:2', 'max:150', new BusinessName],
            'hiring_as' => ['nullable', 'string', Rule::in(ReferenceData::HIRING_AS)],
            // A business's industry or an individual's type of work (either list,
            // free text kept for older builds).
            'industry' => ['nullable', 'string', 'max:120'],
            'industry_other' => ['nullable', 'string', 'max:100'],
            // Asked of individuals on step 2; the app makes it required there.
            'hiring_frequency' => ['nullable', 'string', Rule::in(array_keys(ReferenceData::HIRING_FREQUENCIES))],
            'company_size' => ['nullable', 'string', Rule::in(ReferenceData::COMPANY_SIZES)],
            'hiring_categories' => ['nullable', 'array', 'max:20'],
            'hiring_categories.*' => ['string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:500'],
            // The locality under the city, picked or typed.
            'area' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'about' => ['nullable', 'string', 'max:2000'],
            'logo' => ['nullable', 'image', 'max:2048', new SafeUpload],
            'gstin' => ['nullable', 'string', new ValidGstin],
            // The business PAN, needed on "Verify & Finish" when there is no GST number.
            'pan_number' => ['nullable', 'string', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'finish' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pan_number.regex' => 'PAN must be in the format ABCDE1234F.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->checkGstinMatchesPan($validator);
            $this->checkLegalNameNotVerified($validator);

            if (! $this->boolean('finish')) {
                return;
            }

            foreach ($this->missingForFinish() as $field) {
                if (! $validator->errors()->has($field)) {
                    $validator->errors()->add($field, self::finishMessage($field));
                }
            }

            if ($this->needsGstinOrPan() && ! $validator->errors()->has('pan_number')) {
                $validator->errors()->add('pan_number', __('Enter your business PAN, or a GST number.'));
            }
        });
    }

    /**
     * "Verify & Finish" by a business or a contractor with neither a GST
     * number nor a business PAN, sent now or saved. Only while verification is
     * on: with it off, the app hides step 5 and there is nowhere to type them.
     */
    public function needsGstinOrPan(): bool
    {
        if (! Verification::enabled()) {
            return false;
        }

        $hiringAs = $this->input('hiring_as', $this->savedProfile()?->hiring_as);

        if (! in_array($hiringAs, ['business', 'contractor'], true)) {
            return false;
        }

        return blank($this->afterSave('gstin')) && blank($this->afterSave('pan_number'));
    }

    /**
     * Characters 3–12 of a GSTIN are the holder's PAN, so the GST number and
     * the business PAN must agree. Checked when either is sent, against the
     * other as it will be after this save.
     */
    private function checkGstinMatchesPan(Validator $validator): void
    {
        if ((! $this->filled('gstin') && ! $this->filled('pan_number')) || $validator->errors()->hasAny(['gstin', 'pan_number'])) {
            return;
        }

        $gstin = (string) $this->afterSave('gstin');
        $pan = (string) $this->afterSave('pan_number');

        if ($gstin !== '' && $pan !== '' && substr($gstin, 2, 10) !== $pan) {
            $validator->errors()->add($this->filled('gstin') ? 'gstin' : 'pan_number', __('This GST number does not match the business PAN.'));
        }
    }

    /** The legal name was checked against the documents: once verified it stays. */
    private function checkLegalNameNotVerified(Validator $validator): void
    {
        $saved = $this->savedProfile()?->legal_name;

        if (! $this->exists('legal_name') || blank($saved) || trim((string) $this->input('legal_name')) === $saved) {
            return;
        }

        if ($this->user()->employerAccount()->isKycVerified()) {
            $validator->errors()->add('legal_name', __('The legal name is verified and cannot be changed here. Contact support.'));
        }
    }

    /** A profile field as it will be after this save: sent now, else what is saved. */
    private function afterSave(string $field): mixed
    {
        return $this->exists($field) ? $this->input($field) : $this->savedProfile()?->{$field};
    }

    private function savedProfile(): ?EmployerProfile
    {
        if ($this->saved === null) {
            $this->saved = $this->user()->employerAccount()->employerProfile()->first() ?? false;
        }

        return $this->saved ?: null;
    }

    /**
     * Required fields neither sent in this request nor already saved.
     *
     * @return list<string>
     */
    public function missingForFinish(): array
    {
        $account = $this->user()->employerAccount();
        $profile = $this->savedProfile();
        $hiringAs = $this->input('hiring_as', $profile?->hiring_as);

        $saved = [
            'name' => $account->name,
            'hiring_as' => $profile?->hiring_as,
            'company_name' => $profile?->company_name,
            'industry' => $profile?->industry,
            'hiring_categories' => $profile?->hiring_categories,
            'city' => $profile?->city,
            'state' => $profile?->state,
        ];

        return array_values(array_filter(self::FINISH_REQUIRED, function (string $field) use ($saved, $hiringAs): bool {
            // Someone hiring for their own home has no business name.
            if ($field === 'company_name' && $hiringAs === 'individual') {
                return false;
            }

            $value = $this->exists($field) ? $this->input($field) : $saved[$field];

            return is_array($value) ? array_filter($value, 'filled') === [] : blank($value);
        }));
    }

    private static function finishMessage(string $field): string
    {
        return match ($field) {
            'name' => __('Enter your name.'),
            'hiring_as' => __('Choose who you are hiring as.'),
            'company_name' => __('Enter your business name.'),
            'industry' => __('Choose your industry.'),
            'hiring_categories' => __('Pick at least one kind of karigar you hire.'),
            'city' => __('Choose your city.'),
            'state' => __('Choose your state.'),
            default => __('This field is required.'),
        };
    }
}
