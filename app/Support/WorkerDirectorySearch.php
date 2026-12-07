<?php

namespace App\Support;

use App\Services\SimilarJobApplicants;
use Illuminate\Validation\Rule;

/**
 * The Karigar Database filters and sorts, shared by the app API and the web
 * page so they never drift: validation rules, then the Typesense `filter_by`
 * and `sort_by` they turn into.
 *
 * Filters (QA 7 Dec 2026): skills (several), state, city, distance,
 * experience, expected pay with its mode, languages, English comfort, gender,
 * age, education, skill certificate, documents & resources, shift
 * preference. Sorts: most relevant, recently active, experience high → low,
 * salary low → high, nearest first.
 */
final class WorkerDirectorySearch
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            // One craft (the chips row, older builds) or several (the sheet).
            'skill' => ['nullable', 'string', 'max:50'],
            'skills' => ['nullable', 'array', 'max:20'],
            'skills.*' => ['string', 'max:50'],
            'experience_min' => ['nullable', 'integer', 'min:0', 'max:60'],
            'experience_max' => ['nullable', 'integer', 'min:0', 'max:60', 'gte:experience_min'],
            // Expected pay: its mode, then a range in that mode. A range with
            // no mode is a month's pay (a day's wage counts × 26).
            'wage_type' => ['nullable', 'string', Rule::in(array_keys(ReferenceData::WORKER_WAGE_TYPES))],
            'wage_min' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'wage_max' => ['nullable', 'numeric', 'min:0', 'max:10000000', 'gte:wage_min'],
            'languages' => ['nullable', 'array', 'max:15'],
            'languages.*' => ['string', 'max:40'],
            // At least this comfortable with English.
            'english_level' => ['nullable', 'string', Rule::in(array_keys(ReferenceData::WORKER_ENGLISH_LEVELS))],
            'gender' => ['nullable', 'string', Rule::in(['male', 'female', 'other'])],
            'age_min' => ['nullable', 'integer', 'min:'.ReferenceData::WORKER_AGE_MIN, 'max:'.ReferenceData::WORKER_AGE_MAX],
            'age_max' => ['nullable', 'integer', 'min:'.ReferenceData::WORKER_AGE_MIN, 'max:'.ReferenceData::WORKER_AGE_MAX, 'gte:age_min'],
            // At least this education.
            'education' => ['nullable', 'string', Rule::in(ReferenceData::EDUCATION_LEVELS)],
            'certificate' => ['nullable', 'boolean'],
            // Has every one picked.
            'resources' => ['nullable', 'array', 'max:'.count(ReferenceData::WORKER_RESOURCES)],
            'resources.*' => ['string', Rule::in(array_keys(ReferenceData::WORKER_RESOURCES))],
            // Wants any one picked.
            'shifts' => ['nullable', 'array', 'max:'.count(ReferenceData::SHIFTS)],
            'shifts.*' => ['string', Rule::in(ReferenceData::SHIFTS)],
            'verified' => ['nullable', 'boolean'],
            'available' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'string', Rule::in(ReferenceData::WORKER_SORTS)],
            // Distance filter/sort: the employer's (or a site's) position.
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'radius_km' => ['nullable', 'numeric', 'min:1', 'max:500'],
            // Measure distances from this job's site (default: the newest
            // live job with a pin).
            'job_id' => ['nullable', 'integer'],
            // "Matching skills": one live job's craft (its id) or any ("all").
            'match_job' => MatchingSkills::RULE,
            // The "Rejected" tab: only the karigars this employer turned down.
            'rejected' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Typesense `filter_by`. `latitude`/`longitude` are the point distances
     * are measured from; `match_crafts` the "Matching skills" crafts.
     *
     * @param  array<string, mixed>  $filters
     */
    public static function filterBy(array $filters, ?SimilarJobApplicants $similar = null): string
    {
        $parts = [];

        foreach (['state', 'city', 'gender'] as $field) {
            if (! empty($filters[$field])) {
                $parts[] = "{$field}:=".self::quote($filters[$field]);
            }
        }

        // Karigars who applied to another employer's job of a craft count as
        // looking for it too ({@see SimilarJobApplicants}).
        $skills = collect($filters['skills'] ?? [])->push($filters['skill'] ?? null)->filter()->unique()->values();
        if ($skills->isNotEmpty()) {
            $skill = 'skills:=['.$skills->map(fn ($s) => self::quote($s))->join(',').']';
            $applied = $similar === null ? [] : $skills->flatMap(fn ($s) => $similar->userIds($s))->unique()->values()->all();
            $parts[] = $applied === []
                ? $skill
                : '('.$skill.' || user_id:=['.implode(',', array_map(fn (int $id) => '`'.$id.'`', $applied)).'])';
        }

        if (array_key_exists('match_crafts', $filters)) {
            $parts[] = MatchingSkills::filter($filters['match_crafts'], $similar);
        }

        if (! empty($filters['languages'])) {
            $parts[] = 'spoken_languages:=['.collect($filters['languages'])->map(fn ($l) => self::quote($l))->join(',').']';
        }

        if (isset($filters['experience_min'])) {
            $parts[] = 'experience_years:>='.(int) $filters['experience_min'];
        }

        if (isset($filters['experience_max'])) {
            $parts[] = 'experience_years:<='.(int) $filters['experience_max'];
        }

        // Pay: in the mode picked, or as a month's amount.
        $wageField = 'wage_monthly';
        if (! empty($filters['wage_type'])) {
            $parts[] = 'wage_type:='.self::quote($filters['wage_type']);
            $wageField = 'expected_wage';
        }
        if (isset($filters['wage_min'])) {
            $parts[] = $wageField.':>='.(float) $filters['wage_min'];
        }
        if (isset($filters['wage_max'])) {
            $parts[] = $wageField.':<='.(float) $filters['wage_max'];
        }

        if (! empty($filters['english_level'])) {
            $rank = array_search($filters['english_level'], array_keys(ReferenceData::WORKER_ENGLISH_LEVELS), true);
            // "No English" or more is everyone who answered.
            $parts[] = 'english_rank:>='.(int) $rank;
        }

        if (! empty($filters['education'])) {
            $parts[] = 'education_rank:>='.(int) array_search($filters['education'], ReferenceData::EDUCATION_LEVELS, true);
        }

        // Age from the birth date: 25–35 = born between 36 years ago (+1
        // day) and 25 years ago.
        if (isset($filters['age_min'])) {
            $parts[] = 'birth_ts:<='.now()->subYears((int) $filters['age_min'])->startOfDay()->timestamp;
        }
        if (isset($filters['age_max'])) {
            $parts[] = 'birth_ts:>'.now()->subYears((int) $filters['age_max'] + 1)->startOfDay()->timestamp;
        }

        if (! empty($filters['certificate'])) {
            $parts[] = 'has_certificate:=true';
        }

        foreach ($filters['resources'] ?? [] as $resource) {
            $parts[] = 'resources:='.self::quote($resource);
        }

        if (! empty($filters['shifts'])) {
            $parts[] = 'shift_preferences:=['.collect($filters['shifts'])->map(fn ($s) => self::quote($s))->join(',').']';
        }

        // The index keeps the badge as it was at the last sync, so with
        // karigar verification off the filter would narrow by a badge nobody
        // sees: skip it.
        if (! empty($filters['verified']) && Verification::forWorkers()) {
            $parts[] = 'verified:=true';
        }

        if (! empty($filters['available'])) {
            $parts[] = 'available:=true';
        }

        if (isset($filters['latitude'], $filters['longitude']) && ! empty($filters['radius_km'])) {
            $parts[] = sprintf(
                'location:(%F, %F, %F km)',
                (float) $filters['latitude'],
                (float) $filters['longitude'],
                (float) $filters['radius_km'],
            );
        }

        return implode(' && ', $parts);
    }

    /**
     * Typesense `sort_by`. "Most relevant" with nothing typed has no
     * relevance to rank by, so it lists the nearest first.
     *
     * @param  array<string, mixed>  $filters
     */
    public static function sortBy(array $filters): string
    {
        $hasPoint = isset($filters['latitude'], $filters['longitude']);
        $sort = $filters['sort'] ?? 'best_match';

        if ($sort === 'best_match' && trim((string) ($filters['q'] ?? '')) === '') {
            $sort = 'nearest';
        }

        $nearest = $hasPoint
            ? sprintf('location(%F, %F):asc', (float) $filters['latitude'], (float) $filters['longitude'])
            : '';

        return match ($sort) {
            'nearest' => $nearest,
            'recent' => 'active_at(missing_values: last):desc',
            'rating' => 'rating:desc',
            'experience' => 'experience_years(missing_values: last):desc',
            // In the mode picked; otherwise as a month's amount (per-piece
            // rates, with none, go last).
            'wage_low' => empty($filters['wage_type'])
                ? 'wage_monthly(missing_values: last):asc'
                : 'expected_wage(missing_values: last):asc',
            default => '',
        };
    }

    /**
     * Backtick-quote a Typesense filter value.
     */
    private static function quote(string $value): string
    {
        return '`'.str_replace('`', '', $value).'`';
    }
}
