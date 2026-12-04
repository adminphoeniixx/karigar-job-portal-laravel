<?php

namespace App\Support;

use App\Models\JobListing;
use App\Models\User;
use App\Services\SimilarJobApplicants;
use Illuminate\Support\Collection;

/**
 * Karigar Database "Matching skills", for the app API and the web panel:
 * karigars whose craft is that of one of the employer's live jobs (or of all
 * of them), plus those who applied to another employer's job of that craft.
 * A karigar profile lists crafts only, so "matching" means the same craft.
 */
final class MatchingSkills
{
    /**
     * The employer's live jobs that have a craft, newest first: the choices.
     *
     * @return Collection<int, JobListing>
     */
    public static function jobs(User $employer): Collection
    {
        return JobListing::query()
            ->where('employer_id', $employer->employerAccount()->id)
            // Live = not expired either (QA 4 Dec 2026).
            ->active()
            ->whereNotNull('category')->where('category', '!=', '')
            ->latest('published_at')->latest('id')
            ->get(['id', 'title', 'category', 'city', 'area']);
    }

    /**
     * @param  Collection<int, JobListing>  $jobs
     * @return list<array{id: int, title: string, category: string}>
     */
    public static function choices(Collection $jobs): array
    {
        // Two jobs called "Tailor" read as one choice twice (QA 4 Dec 2026):
        // a repeated title carries its place, or its number.
        $repeated = $jobs->countBy(fn (JobListing $j) => mb_strtolower(trim($j->title)))->filter(fn ($n) => $n > 1);
        $places = $jobs->filter(fn (JobListing $j) => isset($repeated[mb_strtolower(trim($j->title))]))
            ->countBy(fn (JobListing $j) => mb_strtolower(trim($j->title)).'|'.mb_strtolower(trim((string) ($j->area ?: $j->city))));

        return $jobs->map(function (JobListing $j) use ($repeated, $places) {
            $title = $j->title;
            $key = mb_strtolower(trim($j->title));
            if (isset($repeated[$key])) {
                $place = trim((string) ($j->area ?: $j->city));
                $title .= $place !== '' && ($places[$key.'|'.mb_strtolower($place)] ?? 0) === 1
                    ? ' — '.$place
                    : ' — #'.$j->id;
            }

            return ['id' => $j->id, 'title' => $title, 'category' => $j->category];
        })->values()->all();
    }

    /**
     * The crafts for a match_job value ("all" or a job id), or null when the
     * filter is off.
     *
     * @param  Collection<int, JobListing>  $jobs
     * @return list<string>|null
     */
    public static function crafts(Collection $jobs, ?string $matchJob): ?array
    {
        if ($matchJob === null || $matchJob === '') {
            return null;
        }

        return $matchJob === 'all'
            ? $jobs->pluck('category')->unique(fn ($c) => mb_strtolower($c))->values()->all()
            : $jobs->where('id', (int) $matchJob)->pluck('category')->values()->all();
    }

    /**
     * The Typesense filter for those crafts. A job of another employer (or one
     * without a craft) matches nobody rather than everybody.
     *
     * @param  list<string>  $crafts
     */
    public static function filter(array $crafts, ?SimilarJobApplicants $similar = null): string
    {
        if ($crafts === []) {
            return 'user_id:=[`0`]';
        }

        $quote = fn (string $v) => '`'.str_replace('`', '', $v).'`';
        $applied = $similar === null ? [] : collect($crafts)
            ->flatMap(fn (string $craft) => $similar->userIds($craft))
            ->unique()->take(2000)->values()->all();
        $match = 'skills:=['.collect($crafts)->map($quote)->join(',').']';

        return $applied === []
            ? $match
            : '('.$match.' || user_id:=['.implode(',', array_map(fn (int $id) => '`'.$id.'`', $applied)).'])';
    }

    /** The validation rule for match_job. */
    public const RULE = ['nullable', 'string', 'regex:/^(all|\d+)$/'];
}
