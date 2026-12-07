<?php

namespace App\Http\Requests;

use App\Rules\SafeUpload;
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
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->id)],
            'phone' => ['nullable', 'string', 'max:20'],
            'skills' => ['nullable', 'array', 'max:30'],
            'skills.*' => ['string', 'max:50'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:70'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'expected_wage' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            // The locality ("Sanganer"); employers see it with the distance.
            'area' => ['nullable', 'string', 'max:120'],
            // Where a new latitude/longitude came from: gps | area | city.
            'location_source' => ['nullable', 'string', 'in:gps,area,city'],
            'available' => ['boolean'],
            'screening_calls_opted_out' => ['boolean'],
            ...WorkerProfileFields::rules(),
            'payout_upi' => ['nullable', 'string', 'max:100', 'regex:/^[\w.\-]{2,}@[a-zA-Z]{2,}$/'],
            'avatar' => ['nullable', 'image', 'max:2048', new SafeUpload],
        ];
    }
}
