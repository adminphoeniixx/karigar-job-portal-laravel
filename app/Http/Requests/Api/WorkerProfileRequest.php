<?php

namespace App\Http\Requests\Api;

use App\Rules\PersonName;
use App\Support\ReferenceData;
use App\Support\RequiredLocation;
use App\Support\RequiredWork;
use App\Support\WorkerProfileFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the worker profile / registration payload sent as JSON from the
 * mobile app. The avatar is uploaded separately (multipart) to keep this
 * endpoint JSON-only.
 */
class WorkerProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isWorker() ?? false;
    }

    /**
     * Expected pay keeps its mode (monthly, daily or per piece); an hourly
     * figure from an old build is stored as its monthly amount.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(WorkerProfileFields::normaliseWage($this->all()));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100', new PersonName],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->id)],
            'phone' => ['nullable', 'string', 'max:20'],
            'gender' => ['sometimes', 'required', Rule::in(['male', 'female', 'other'])],
            // At least one skill and the experience are compulsory.
            ...RequiredWork::rules($this->user()),
            'education' => ['sometimes', 'required', Rule::in(ReferenceData::EDUCATION_LEVELS)],
            'spoken_languages' => ['sometimes', 'required', 'array', 'max:15'],
            'spoken_languages.*' => ['string', 'max:40'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'expected_wage' => ['sometimes', 'required', 'numeric', 'min:1', 'max:10000000'],
            // State and city are compulsory.
            ...RequiredLocation::rules($this->user()),
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            // The locality ("Sanganer"); employers see it with the distance.
            'area' => ['sometimes', 'required', 'string', 'max:120'],
            // Where a new latitude/longitude came from: gps | area | city.
            'location_source' => ['nullable', 'string', 'in:gps,area,city'],
            'travel_radius_km' => ['nullable', 'integer', 'min:1', 'max:500'],
            'available' => ['boolean'],
            // Opt out of automated screening calls. Never inferred — only the
            // worker sets it.
            'screening_calls_opted_out' => ['boolean'],
            ...WorkerProfileFields::rules(),
            'payout_upi' => ['nullable', 'string', 'max:100', 'regex:/^[\w.\-]{2,}@[a-zA-Z]{2,}$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.required' => __('Enter your full name.'), ...RequiredLocation::messages(), ...RequiredWork::messages()];
    }
}
