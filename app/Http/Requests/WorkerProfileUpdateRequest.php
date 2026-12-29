<?php

namespace App\Http\Requests;

use App\Rules\PersonName;
use App\Rules\SafeUpload;
use App\Support\ReferenceData;
use App\Support\RequiredLocation;
use App\Support\RequiredWork;
use App\Support\WorkerProfileFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WorkerProfileUpdateRequest extends FormRequest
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
            // Real email lives on the user record; handled by the controller.
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->id)],
            'phone' => ['nullable', 'string', 'max:20'],
            // As the app's Edit Profile has them (QA 17 Dec 2026).
            'name' => ['sometimes', 'required', 'string', 'max:100', new PersonName],
            'gender' => ['sometimes', 'required', Rule::in(['male', 'female', 'other'])],
            'education' => ['sometimes', 'required', Rule::in(ReferenceData::EDUCATION_LEVELS)],
            'spoken_languages' => ['sometimes', 'required', 'array', 'max:15'],
            'spoken_languages.*' => ['string', 'max:40'],
            'travel_radius_km' => ['nullable', 'integer', 'min:1', 'max:500'],
            // At least one skill and the experience are compulsory.
            ...RequiredWork::rules($this->user()),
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
            'available' => ['boolean'],
            'screening_calls_opted_out' => ['boolean'],
            ...WorkerProfileFields::rules(),
            'payout_upi' => ['nullable', 'string', 'max:100', 'regex:/^[\w.\-]{2,}@[a-zA-Z]{2,}$/'],
            'avatar' => ['nullable', 'image', 'max:2048', new SafeUpload],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.required' => __('Enter your full name.'), ...RequiredLocation::messages(), ...RequiredWork::messages()];
    }
}
