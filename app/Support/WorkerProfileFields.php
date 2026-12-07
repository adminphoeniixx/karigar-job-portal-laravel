<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * Rules shared by the karigar profile form on the web and in the app for the
 * expected pay and the questions the employer's Karigar Database filters
 * ask about (QA 7 Dec 2026). All optional.
 */
final class WorkerProfileFields
{
    /**
     * Expected pay keeps its mode: a month's salary, a day's wage or a
     * per-piece rate. Another period (hourly, from an old build) is stored as
     * its monthly amount; no mode sent leaves the saved one alone.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> what to merge into the request
     */
    public static function normaliseWage(array $input): array
    {
        $type = $input['wage_type'] ?? null;

        if ($type === null || $type === '' || array_key_exists($type, ReferenceData::WORKER_WAGE_TYPES)) {
            return [];
        }

        $merge = ['wage_type' => Wage::MONTHLY];
        if (array_key_exists('expected_wage', $input)) {
            $merge['expected_wage'] = Wage::monthly($input['expected_wage'], is_string($type) ? $type : null);
        }

        return $merge;
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'wage_type' => ['nullable', 'string', Rule::in(array_keys(ReferenceData::WORKER_WAGE_TYPES))],
            'birth_date' => [
                'nullable', 'date_format:Y-m-d',
                'before_or_equal:'.now()->subYears(ReferenceData::WORKER_AGE_MIN)->toDateString(),
                'after_or_equal:'.now()->subYears(ReferenceData::WORKER_AGE_MAX + 1)->toDateString(),
            ],
            'english_level' => ['nullable', 'string', Rule::in(array_keys(ReferenceData::WORKER_ENGLISH_LEVELS))],
            'skill_certificate' => ['nullable', 'string', 'max:150'],
            'resources' => ['nullable', 'array', 'max:'.count(ReferenceData::WORKER_RESOURCES)],
            'resources.*' => ['string', 'distinct', Rule::in(array_keys(ReferenceData::WORKER_RESOURCES))],
            'shift_preferences' => ['nullable', 'array', 'max:'.count(ReferenceData::SHIFTS)],
            'shift_preferences.*' => ['string', 'distinct', Rule::in(ReferenceData::SHIFTS)],
        ];
    }
}
