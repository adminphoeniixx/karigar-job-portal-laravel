<?php

namespace App\Http\Requests;

use App\Rules\ValidGstin;
use App\Services\Kyc\KycAutoVerifier;
use App\Support\Gstin;
use App\Support\KycRequirements;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An employer fetching their GST record through DigiLocker: the GSTIN, and
 * their consent to the fetch, which DigiLocker's rules make us ask for.
 */
class StartGstDigilockerRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(KycAutoVerifier::gstEnabled(), 404);

        return $this->user()?->isEmployer() ?? false;
    }

    public function prepareForValidation(): void
    {
        if (is_string($this->input('gstin')) && $this->filled('gstin')) {
            $this->merge(['gstin' => Gstin::normalize($this->input('gstin'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'gstin' => ['required', 'string', new ValidGstin],
            'consent' => ['accepted'],
            'business_type' => ['nullable', 'string', Rule::in(array_keys(KycRequirements::BUSINESS_TYPES))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'gstin.required' => 'Enter your GSTIN first.',
            'consent.accepted' => 'Tick the consent box to fetch your GST record.',
        ];
    }
}
