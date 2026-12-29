<?php

namespace App\Http\Requests;

use App\Rules\PersonName;
use App\Support\ReferenceData;
use App\Support\RequiredWork;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The karigar's web sign-up wizard: what the app's registration requires
 * (name, gender, state, city, a language, a craft, a skill, the experience) and
 * the area, education and expected salary and the email (29 Dec 2026).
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
            'name' => ['required', 'string', 'max:100', new PersonName],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->id)],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'state' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'area' => ['required', 'string', 'max:120'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'location_source' => ['nullable', 'string', 'in:gps,area,city'],
            'travel_radius_km' => ['nullable', 'integer', 'min:1', 'max:500'],
            'spoken_languages' => ['required', 'array', 'min:1', 'max:15'],
            'spoken_languages.*' => ['string', 'max:40'],
            'education' => ['required', Rule::in(ReferenceData::EDUCATION_LEVELS)],
            'category' => ['required', 'string', 'max:100'],
            'skills' => ['required', 'array', 'max:30', function (string $attribute, mixed $value, Closure $fail) {
                if (! RequiredWork::hasSkill($value, $this->string('category')->toString())) {
                    $fail(RequiredWork::skillMessage());
                }
            }],
            'skills.*' => ['string', 'max:50'],
            'experience_years' => ['required', 'integer', 'min:0', 'max:70'],
            'expected_wage' => ['required', 'numeric', 'min:1', 'max:10000000'],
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
            'state.required' => __('Choose your state.'),
            'city.required' => __('Choose your city.'),
            'spoken_languages.min' => __('Pick at least one language you speak.'),
            'category.required' => __('Choose your main work.'),
            ...RequiredWork::messages(),
        ];
    }
}
