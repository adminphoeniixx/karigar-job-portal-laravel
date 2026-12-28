<?php

namespace App\Http\Requests;

use App\Rules\BusinessName;
use App\Support\EmployerSetup;
use Illuminate\Contracts\Validation\Validator;

/**
 * "Set up your profile" on the website: every step the app asks before its
 * Continue button, required here too. `finish` ("Verify & Finish") adds the
 * parent's GST-or-PAN rule; "Skip for now" leaves it out, as in the app.
 */
class EmployerSetupRequest extends EmployerProfileUpdateRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();

        $rules['name'] = ['required', 'string', 'min:2', 'max:255'];
        $rules['hiring_as'] = [...array_filter($rules['hiring_as'], fn ($rule) => $rule !== 'nullable'), 'required'];
        $rules['company_name'] = ['required_unless:hiring_as,individual', 'nullable', 'string', 'min:2', 'max:255', new BusinessName];
        $rules['legal_name'] = ['required_unless:hiring_as,individual', 'nullable', 'string', 'min:2', 'max:150', new BusinessName];
        $rules['industry'] = ['required', 'string', 'max:120'];
        $rules['hiring_frequency'] = [...array_filter($rules['hiring_frequency'], fn ($rule) => $rule !== 'nullable'), 'required_if:hiring_as,individual', 'nullable'];
        $rules['hiring_categories'] = ['required', 'array', 'min:1', 'max:20'];
        $rules['state'] = ['required', 'string', 'max:100'];
        $rules['city'] = ['required', 'string', 'max:100'];
        $rules['area'] = ['required', 'string', 'max:120'];

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'name.required' => __('Enter your full name.'),
            'hiring_as.required' => __('Choose who you are hiring as.'),
            'company_name.required_unless' => __('Enter your business or company name.'),
            'legal_name.required_unless' => __('Enter the legal name, as on your GST certificate or PAN card.'),
            'industry.required' => __('Select an industry.'),
            'hiring_frequency.required_if' => __('Choose how often you hire.'),
            'hiring_categories.required' => __('Select at least one skill you hire for.'),
            'hiring_categories.min' => __('Select at least one skill you hire for.'),
            'state.required' => __('Select your state.'),
            'city.required' => __('Select your city.'),
            'area.required' => __('Select your area or locality.'),
        ];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // Step 5 cannot be skipped by who still owes the KYC.
        $this->merge(['finish' => EmployerSetup::kycNeeded($this->user())]);
    }

    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);

        // "Employer 1720" is the name the OTP sign-up gave, not theirs.
        $validator->after(function (Validator $validator): void {
            if (! $validator->errors()->has('name') && EmployerSetup::isPlaceholderName((string) $this->input('name'))) {
                $validator->errors()->add('name', __('Enter your full name.'));
            }
        });
    }
}
