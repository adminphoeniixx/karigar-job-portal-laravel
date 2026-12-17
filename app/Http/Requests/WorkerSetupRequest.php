<?php

namespace App\Http\Requests;

use App\Support\EmployerSetup;
use App\Support\ReferenceData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The karigar's web sign-up wizard: what the app's registration requires
 * (name, gender, state, city, a language, a craft) and its optional answers.
 */
class WorkerSetupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isWorker() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->id)],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'state' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'area' => ['nullable', 'string', 'max:120'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'location_source' => ['nullable', 'string', 'in:gps,area,city'],
            'travel_radius_km' => ['nullable', 'integer', 'min:1', 'max:500'],
            'spoken_languages' => ['required', 'array', 'min:1', 'max:15'],
            'spoken_languages.*' => ['string', 'max:40'],
            'education' => ['required', Rule::in(ReferenceData::EDUCATION_LEVELS)],
            'category' => ['required', 'string', 'max:100'],
            'skills' => ['nullable', 'array', 'max:30'],
            'skills.*' => ['string', 'max:50'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:70'],
            'expected_wage' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            // "Verify now" on the last step: on to /kyc after saving.
            'verify' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => __('Enter your name.'),
            'gender.required' => __('Choose your gender.'),
            'state.required' => __('Choose your state.'),
            'city.required' => __('Choose your city.'),
            'spoken_languages.required' => __('Pick at least one language you speak.'),
            'spoken_languages.min' => __('Pick at least one language you speak.'),
            'education.required' => __('Choose how much you have studied.'),
            'category.required' => __('Choose your main work.'),
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (EmployerSetup::isPlaceholderName($this->input('name'))) {
                    $validator->errors()->add('name', __('Enter your name.'));
                }
            },
        ];
    }
}
