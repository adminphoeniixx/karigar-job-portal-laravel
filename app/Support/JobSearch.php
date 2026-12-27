<?php

namespace App\Support;

use App\Models\JobListing;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Shared Typesense-backed job search used by both the public browse page
 * and the in-app worker jobs page, so the filter logic lives in one place.
 */
class JobSearch
{
    /**
     * @param  array<string, mixed>  $filters
     * @param  array{0: float, 1: float}|null  $origin
     * @return LengthAwarePaginator<int, JobListing>
     */
    public static function paginate(array $filters, int $perPage = 15, ?array $origin = null): LengthAwarePaginator
    {
        $filterBy = self::buildFilterBy($filters);

        // hiring(): a job whose employer's plan ran out can still be in the
        // index until `jobs:sync-hiring` runs; it must not show meanwhile.
        // Typed in Hindi or Marathi: the English the index knows.
        $search = JobListing::search(DevanagariQuery::toLatin(trim((string) ($filters['q'] ?? ''))) ?: '*')
            ->query(fn ($query) => $query->with('employer:id,name', 'employer.kyc', 'employer.employerProfile:id,user_id,company_name,logo_path')->hiring());

        // The karigar's point: $origin (the feed's point: picked place, phone,
        // then profile pin), else the request's lat/lng.
        $origin ??= isset($filters['lat'], $filters['lng']) ? [(float) $filters['lat'], (float) $filters['lng']] : null;

        $options = $filterBy !== '' ? ['filter_by' => $filterBy] : [];

        // Nearest first, like the feed (QA 3 Dec 2026: "welder" listed
        // Chandigarh 1,165 km above Bhopal 353 km). Every hit still matches
        // the words; jobs without a pin go last.
        if ($origin !== null) {
            $options['sort_by'] = sprintf('location(%F, %F):asc,_text_match:desc', $origin[0], $origin[1]);
        }

        if ($options !== []) {
            $search->options($options);
        }

        $page = $search->paginate($perPage)->withQueryString();

        // Each job's distance, for "2.5 km away".
        if ($origin !== null) {
            [$lat, $lng] = $origin;
            $page->getCollection()->each(function (JobListing $job) use ($lat, $lng) {
                if ($job->latitude !== null && $job->longitude !== null) {
                    $job->setAttribute('distance_km', self::kmBetween($lat, $lng, (float) $job->latitude, (float) $job->longitude));
                }
            });
        }

        return $page;
    }

    /**
     * km from the karigar's point to the job's pin, or null when either is
     * missing. For the job page, which the card's "79 km away" must match.
     *
     * @param  array{0: float, 1: float}|null  $origin
     */
    public static function distanceTo(?array $origin, JobListing $job): ?float
    {
        if ($origin === null || $job->latitude === null || $job->longitude === null) {
            return null;
        }

        return round(self::kmBetween($origin[0], $origin[1], (float) $job->latitude, (float) $job->longitude), 1);
    }

    /** Great-circle distance in km. */
    private static function kmBetween(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Build a Typesense `filter_by` expression from the request filters.
     *
     * @param  array<string, mixed>  $filters
     */
    private static function buildFilterBy(array $filters): string
    {
        $parts = [];

        foreach (['state', 'city', 'category'] as $field) {
            if (! empty($filters[$field])) {
                $parts[] = "{$field}:=".self::quote($filters[$field]);
            }
        }

        if (! empty($filters['skill'])) {
            $parts[] = 'skills:='.self::quote($filters['skill']);
        }

        if (isset($filters['lat'], $filters['lng'], $filters['radius'])) {
            $parts[] = sprintf('location:(%F, %F, %F km)', $filters['lat'], $filters['lng'], $filters['radius']);
        }

        if (filled($filters['wage_min'] ?? null) || filled($filters['wage_max'] ?? null)) {
            // The index only holds the top of a job's salary, so the database
            // picks the jobs. Capped to fit the search's length limit.
            $ids = JobListing::query()->active()->hiring()
                ->paying($filters['wage_min'] ?? null, $filters['wage_max'] ?? null)
                ->latest()->limit(400)->pluck('id');
            $parts[] = 'id:['.($ids->isEmpty() ? '0' : $ids->implode(',')).']';
        }

        return implode(' && ', $parts);
    }

    private static function quote(string $value): string
    {
        return '`'.str_replace('`', '', $value).'`';
    }
}
