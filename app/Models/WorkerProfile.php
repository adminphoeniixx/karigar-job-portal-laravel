<?php

namespace App\Models;

use App\Services\BunnyCdn;
use App\Services\ResumeParser;
use App\Support\ReferenceData;
use App\Support\Wage;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Laravel\Scout\Searchable;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $phone
 * @property string|null $gender
 * @property array<int, string>|null $skills
 * @property int|null $experience_years
 * @property string|null $education
 * @property array<int, string>|null $spoken_languages
 * @property string|null $bio
 * @property string|null $expected_wage
 * @property string|null $wage_type
 * @property string|null $avatar_path
 * @property string|null $city
 * @property string|null $state
 * @property string|null $latitude
 * @property string|null $longitude
 * @property int|null $travel_radius_km
 * @property bool $available
 * @property Carbon|null $birth_date
 * @property string|null $english_level
 * @property string|null $skill_certificate
 * @property list<string>|null $resources
 * @property list<string>|null $shift_preferences
 */
class WorkerProfile extends Model
{
    use Searchable;

    // The resume_* columns are deliberately absent here: they are only ever
    // written as a set by App\Services\ResumeStore, never mass-assigned.
    protected $fillable = [
        'phone', 'gender', 'skills', 'experience_years', 'education', 'spoken_languages',
        'bio', 'expected_wage', 'wage_type', 'avatar_path', 'city', 'area', 'state',
        'latitude', 'longitude', 'location_source', 'travel_radius_km', 'available',
        'feed_location_label', 'feed_latitude', 'feed_longitude',
        'screening_calls_opted_out',
        'payout_upi', 'razorpayx_fund_account_id',
        // QA 7 Dec 2026: what the Karigar Database filters ask about.
        'birth_date', 'english_level', 'skill_certificate', 'resources', 'shift_preferences',
    ];

    /** @var list<string> */
    protected $appends = ['avatar_url'];

    // The stored resume text runs to 8k characters and the path points at a
    // private disk — neither belongs in a serialized profile, and nor do the
    // resume builder's form answers. Use
    // {@see resumeSummary()} for the parts a UI may show.
    /** @var list<string> */
    protected $hidden = ['resume_path', 'resume_text', 'resume_builder'];

    protected function casts(): array
    {
        return [
            'skills' => 'array',
            'spoken_languages' => 'array',
            'available' => 'boolean',
            'feed_latitude' => 'float',
            'feed_longitude' => 'float',
            'screening_calls_opted_out' => 'boolean',
            'expected_wage' => 'decimal:2',
            'resume_uploaded_at' => 'datetime',
            'resume_builder' => 'array',
            'birth_date' => 'date',
            'resources' => 'array',
            'shift_preferences' => 'array',
        ];
    }

    /**
     * Public URL for the uploaded avatar, or null when none is set.
     *
     * @return Attribute<string|null, never>
     */
    protected function avatarUrl(): Attribute
    {
        return Attribute::get(
            fn (): ?string => BunnyCdn::url($this->avatar_path),
        );
    }

    /**
     * The uploaded resume as a UI can describe it — filename, when it landed,
     * and how much text the matcher actually read out of it. Null when the
     * worker has not uploaded one. Shared by the web page and the app API.
     *
     * @return array{name: string|null, source: string, uploaded_at: string|null, uploaded_ago: string|null, characters: int, max_characters: int}|null
     */
    public function resumeSummary(): ?array
    {
        if ($this->resume_path === null) {
            return null;
        }

        return [
            'name' => $this->resume_name,
            // 'ai' when made in the resume builder, 'upload' for a PDF.
            'source' => $this->resume_source ?? 'upload',
            'uploaded_at' => $this->resume_uploaded_at?->toIso8601String(),
            'uploaded_ago' => $this->resume_uploaded_at?->diffForHumans(),
            // Length of the text the matcher will actually read, so the worker
            // can be reassured their resume was parsed.
            'characters' => mb_strlen((string) $this->resume_text),
            'max_characters' => ResumeParser::MAX_CHARS,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function searchableAs(): string
    {
        return 'worker_profiles';
    }

    /**
     * Where the karigar chose to see jobs around, or null for "my current
     * location" (see App\Support\JobFeed).
     *
     * @return array{mode: string, label: string|null, latitude: float|null, longitude: float|null}
     */
    public function feedLocation(): array
    {
        $chosen = $this->feed_latitude !== null && $this->feed_longitude !== null;

        return [
            'mode' => $chosen ? 'chosen' : 'current',
            'label' => $chosen ? $this->feed_location_label : null,
            'latitude' => $chosen ? $this->feed_latitude : null,
            'longitude' => $chosen ? $this->feed_longitude : null,
        ];
    }

    /**
     * Only available workers who have filled in at least their skills are
     * exposed in the employer-facing directory.
     */
    public function shouldBeSearchable(): bool
    {
        return $this->available && ! empty($this->skills);
    }

    /**
     * Age in whole years from the birth date, or null without one.
     */
    public function age(): ?int
    {
        return $this->birth_date?->age;
    }

    /**
     * Expected pay as a month's amount, for "Salary: Low to high" across pay
     * modes: a day's wage × 26. A per-piece rate has no monthly figure.
     */
    public function wageMonthly(): ?float
    {
        if ($this->expected_wage === null) {
            return null;
        }

        return match ($this->wage_type ?: Wage::MONTHLY) {
            Wage::MONTHLY => (float) $this->expected_wage,
            'daily' => (float) Wage::monthly($this->expected_wage, 'daily'),
            default => null,
        };
    }

    /**
     * Position of the education level in {@see ReferenceData::EDUCATION_LEVELS}
     * (0 = Below 10th), for "at least 10th pass".
     */
    public function educationRank(): ?int
    {
        $rank = array_search($this->education, ReferenceData::EDUCATION_LEVELS, true);

        return $rank === false ? null : $rank;
    }

    /**
     * Position of the English level (0 = No English … 3 = Fluent).
     */
    public function englishRank(): ?int
    {
        $rank = array_search($this->english_level, array_keys(ReferenceData::WORKER_ENGLISH_LEVELS), true);

        return $rank === false ? null : $rank;
    }

    /**
     * When the karigar last used the app (their newest token use), else when
     * the profile last changed: "Recently active".
     */
    public function activeAt(): int
    {
        $used = $this->user_id
            ? PersonalAccessToken::where('tokenable_type', User::class)->where('tokenable_id', $this->user_id)->max('last_used_at')
            : null;

        return max(
            $used ? Carbon::parse($used)->timestamp : 0,
            $this->updated_at?->timestamp ?? 0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        $data = [
            'id' => (string) $this->id,
            'user_id' => (string) $this->user_id,
            'name' => (string) ($this->user?->name ?? ''),
            'bio' => (string) ($this->bio ?? ''),
            'skills' => $this->skills ?? [],
            'city' => $this->city,
            'state' => $this->state,
            'experience_years' => (int) ($this->experience_years ?? 0),
            'expected_wage' => $this->expected_wage !== null ? (float) $this->expected_wage : null,
            // Employer "Find Workers" filters & sorts.
            'spoken_languages' => $this->spoken_languages ?? [],
            'available' => (bool) $this->available,
            'verified' => (bool) $this->user?->isKycVerified(),
            'rating' => (float) ($this->user?->averageRating() ?? 0),
            'created_at' => $this->created_at?->timestamp ?? now()->timestamp,
            // Karigar Database filters and sorts (QA 7 Dec 2026).
            'gender' => $this->gender,
            'education_rank' => $this->educationRank(),
            'english_rank' => $this->englishRank(),
            'has_certificate' => filled($this->skill_certificate),
            'resources' => array_values($this->resources ?? []),
            'shift_preferences' => array_values($this->shift_preferences ?? []),
            'wage_type' => $this->expected_wage !== null ? ($this->wage_type ?: Wage::MONTHLY) : null,
            'wage_monthly' => $this->wageMonthly(),
            'birth_ts' => $this->birth_date?->startOfDay()->timestamp,
            'active_at' => $this->activeAt(),
        ];

        if ($this->latitude !== null && $this->longitude !== null) {
            $data['location'] = [(float) $this->latitude, (float) $this->longitude];
        }

        return $data;
    }
}
