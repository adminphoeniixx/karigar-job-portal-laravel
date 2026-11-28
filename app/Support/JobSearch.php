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
        $search = JobListing::search(trim((string) ($filters['q'] ?? '')) ?: '*')
            ->query(fn ($query) => $query->with('employer:id,name', 'employer.kyc', 'employer.employerProfile:id,user_id,company_name')->hiring());

        if ($filterBy !== '') {
            $search->options(['filter_by' => $filterBy]);
        }

        $page = $search->paginate($perPage)->withQueryString();

        // The feed sorts by distance and sends "2.5 km away"; search results
        // came without it. Give each job its distance from the karigar: from
        // $origin (the feed's point: picked place, phone, then profile pin),
        // else from the request's lat/lng.
        $origin ??= isset($filters['lat'], $filters['lng']) ? [(float) $filters['lat'], (float) $filters['lng']] : null;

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

        return implode(' && ', $parts);
    }

    private static function quote(string $value): string
    {
        return '`'.str_replace('`', '', $value).'`';
    }
}
