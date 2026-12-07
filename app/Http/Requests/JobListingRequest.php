<?php

namespace App\Http\Requests;

use App\Models\JobListing;
use App\Services\ContactEmails;
use App\Services\Geocoder;
use App\Support\IndiaAreas;
use App\Support\JobDetailLabels;
use App\Support\ReferenceData;
use App\Support\Wage;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JobListingRequest extends FormRequest
{
    /**
     * An employer, and on an edit one who may change this job: someone else
     * gets 403 before any validation tells them about the job.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user?->isEmployer()) {
            return false;
        }

        $job = $this->route('job');

        return ! $job instanceof JobListing || $user->can('update', $job);
    }

    protected function prepareForValidation(): void
    {
        // Older clients (and existing drafts) may not send a contact mode.
        if (! $this->filled('contact_mode')) {
            $this->merge(['contact_mode' => 'apply']);
        }

        // Older app builds send neither: their jobs are on-site, as every job
        // was before, and an edit keeps what the job had.
        $workModeSent = $this->filled('work_mode');

        if (! $workModeSent) {
            $this->merge(['work_mode' => $this->route('job')?->work_mode ?? 'on_site']);
        }

        // The job post no longer asks how the interview is held (2026-11-22):
        // it follows where the work is done (in person, phone / video, or the
        // karigar's choice). An older app build that still sends it keeps its
        // answer, and an edit that sends neither keeps the job's.
        if (! $this->filled('interview_mode')) {
            $job = $this->route('job');

            $this->merge(['interview_mode' => ! $workModeSent && $job?->interview_mode
                ? $job->interview_mode
                : match ($this->input('work_mode')) {
                    'remote' => 'remote',
                    'both' => 'both',
                    default => 'on_site',
                }]);
        }

        if (! $this->has('requires_worker_fee')) {
            $this->merge(['requires_worker_fee' => false]);
        }

        // A draft is somewhere to leave a half-written job, so it needs only a
        // title. The columns behind these two are not nullable; they are
        // filled in properly when the job is published, which validates them.
        if ($this->input('status') === 'draft') {
            if (! $this->filled('description')) {
                $this->merge(['description' => '']);
            }
            if (! $this->filled('vacancies')) {
                $this->merge(['vacancies' => 1]);
            }
        }

        // Ignore any stale amount, what it was for and who took it, when no fee is charged.
        if (! $this->boolean('requires_worker_fee')) {
            $this->merge([
                'worker_fee_amount' => null, 'worker_fee_purpose' => null,
                'worker_fee_receiver' => null, 'worker_fee_note' => null,
            ]);
        } elseif ($this->has('worker_fee_purpose') && $this->input('worker_fee_purpose') !== 'other') {
            // The reason belongs to an "other" purpose only.
            $this->merge(['worker_fee_note' => null]);
        }

        $this->prepareDetails();
        $this->prepareReach();

        $this->prepareArea();

        foreach (['contact_name', 'contact_designation', 'contact_company', 'contact_email', 'contact_address', 'worker_fee_note'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field)) ?: null]);
            }
        }

        if (is_array($this->input('perks'))) {
            $this->merge(['perks' => collect($this->input('perks'))
                ->map(fn ($perk) => is_string($perk) ? trim($perk) : $perk)
                ->filter(fn ($perk) => $perk !== '' && $perk !== null)
                ->unique(fn ($perk) => is_string($perk) ? mb_strtolower($perk) : $perk)
                ->values()
                ->all()]);
        }

        $this->prepareShifts();
        $this->prepareSchedule();

        // Wages are monthly. One sent per day or per hour, as older app builds
        // do, is stored as its monthly amount.
        $period = $this->input('wage_type');

        foreach (['wage_min', 'wage_max'] as $field) {
            if ($this->has($field)) {
                $this->merge([$field => Wage::monthly($this->input($field), $period)]);
            }
        }

        if ($this->filled('wage_min') || $this->filled('wage_max') || $this->has('wage_type')) {
            $this->merge(['wage_type' => Wage::MONTHLY]);
        }

        // No map pin from the client (the employer app sends an address but no
        // coordinates): place it from the address, else on the city's centre.
        if (! $this->filled('latitude') && ! $this->filled('longitude') && ($this->filled('area') || $this->filled('address') || $this->filled('city'))) {
            // Runs before validation: anything but text counts as not given.
            $text = fn (string $key) => is_string($this->input($key)) ? $this->input($key) : null;
            // A listed area has its own point; a typed one is looked up with the address.
            $listed = IndiaAreas::find($text('area'), $text('city'), $text('state'));
            $pin = $listed !== null && $listed['latitude'] !== null
                ? $listed
                : app(Geocoder::class)->pin(
                    implode(', ', array_filter([$text('address'), $text('area')])) ?: null,
                    $text('city'),
                    $text('state'),
                );

            if ($pin !== null) {
                $this->merge(['latitude' => $pin['latitude'], 'longitude' => $pin['longitude']]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => $this->input('status') === 'draft'
                ? ['present', 'nullable', 'string', 'max:5000']
                : ['required', 'string', 'max:5000'],
            'category' => ['nullable', 'string', 'max:100'],
            'skills' => ['nullable', 'array', 'max:30'],
            'skills.*' => ['string', 'max:50'],
            // Monthly pay: ₹20,00,091 a month went through (QA 4 Dec 2026).
            'wage_min' => ['nullable', 'numeric', 'min:0', 'max:500000'],
            'wage_max' => ['nullable', 'numeric', 'min:0', 'max:500000', 'gte:wage_min'],
            'wage_type' => ['nullable', 'string', Rule::in(ReferenceData::WAGE_TYPES)],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            // Where the work is done, and how the interview is held.
            'work_mode' => ['required', 'string', Rule::in(ReferenceData::WORK_MODES)],
            'interview_mode' => ['required', 'string', Rule::in(ReferenceData::JOB_INTERVIEW_MODES)],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'vacancies' => ['required', 'integer', 'min:1', 'max:10000'],
            'experience_min' => ['nullable', 'integer', 'min:0', 'max:60'],
            'experience_max' => ['nullable', 'integer', 'min:0', 'max:60', 'gte:experience_min'],
            // male | female | both
            'gender' => ['nullable', 'string', Rule::in(ReferenceData::GENDERS)],
            'shift' => ['nullable', 'string', 'in:'.implode(',', ReferenceData::SHIFTS)],
            // Every shift the job offers ("Day shift" + "Overtime ready");
            // `shift` is the one its hours belong to.
            'shifts' => ['nullable', 'array', 'max:'.count(ReferenceData::SHIFTS)],
            'shifts.*' => ['string', 'distinct', 'in:'.implode(',', ReferenceData::SHIFTS)],
            // A day / night shift's hours, "HH:MM" 24-hour; a night shift may end before it starts.
            'shift_start' => ['nullable', 'date_format:H:i', 'required_with:shift_end'],
            'shift_end' => ['nullable', 'date_format:H:i', 'required_with:shift_start'],
            // Rotational: each shift's hours, 1st shift first.
            'shift_timings' => ['nullable', 'array', 'min:1', 'max:'.ReferenceData::MAX_SHIFT_TIMINGS],
            'shift_timings.*' => ['array:start,end'],
            'shift_timings.*.start' => ['required', 'date_format:H:i'],
            'shift_timings.*.end' => ['required', 'date_format:H:i', 'different:shift_timings.*.start'],
            // Flexible: total hours per day or per week, and an optional core
            // window when the karigar must be available, inside those hours.
            'work_hours' => ['nullable', 'integer', 'min:1', $this->input('work_hours_period') === 'week' ? 'max:168' : 'max:24', 'required_with:core_start,core_end'],
            'work_hours_period' => ['nullable', 'string', Rule::in(ReferenceData::WORK_HOURS_PERIODS), 'required_with:work_hours'],
            'core_start' => ['nullable', 'date_format:H:i', 'required_with:core_end'],
            'core_end' => ['nullable', 'date_format:H:i', 'required_with:core_start', 'different:core_start'],
            // Any perk: ReferenceData::PERKS are only suggestions.
            'perks' => ['nullable', 'array', 'max:15'],
            'perks.*' => ['string', 'max:40'],
            'requires_worker_fee' => ['required', 'boolean'],
            'worker_fee_amount' => ['nullable', 'numeric', 'min:1', 'max:1000000', 'required_if:requires_worker_fee,true'],
            // What the fee is for: uniform, tools, security_deposit…
            'worker_fee_purpose' => ['nullable', 'string', Rule::in(ReferenceData::WORKER_FEE_PURPOSES)],
            // Who takes the fee, and why when the purpose is "other"
            // (2026-12-01). Required from a client that asks them.
            'worker_fee_receiver' => [
                Rule::requiredIf(fn () => $this->asks('worker_fee_receiver') && $this->boolean('requires_worker_fee')),
                'nullable', 'string', Rule::in(ReferenceData::WORKER_FEE_RECEIVERS),
            ],
            'worker_fee_note' => [
                Rule::requiredIf(fn () => $this->asks('worker_fee_note') && $this->boolean('requires_worker_fee') && $this->input('worker_fee_purpose') === 'other'),
                'nullable', 'string', 'max:255',
            ],
            // The locality of the work, under the city.
            'area' => ['nullable', 'string', 'max:120'],
            'qualifications' => ['nullable', 'array', 'max:'.ReferenceData::MAX_JOB_QUALIFICATIONS],
            'qualifications.*' => ['string', 'max:60'],
            'certifications' => ['nullable', 'array', 'max:'.ReferenceData::MAX_JOB_QUALIFICATIONS],
            'certifications.*' => ['string', 'max:60'],
            // The job details (2026-11-19, redone 2026-11-22). All optional:
            // an older app build leaves them out, and an edit then keeps them.
            // Job type and minimum education are no longer asked; sent anyway,
            // they are ignored.
            'english' => ['nullable', 'string', Rule::in(ReferenceData::ENGLISH_LEVELS)],
            'age_min' => ['nullable', 'integer', 'min:'.ReferenceData::JOB_AGE_MIN, 'max:'.ReferenceData::JOB_AGE_MAX],
            'age_max' => ['nullable', 'integer', 'min:'.ReferenceData::JOB_AGE_MIN, 'max:'.ReferenceData::JOB_AGE_MAX, 'gte:age_min'],
            // The usual languages, and any the employer adds in their own words.
            'languages' => ['nullable', 'array', 'max:'.ReferenceData::MAX_JOB_LANGUAGES],
            'languages.*' => ['string', 'max:30'],
            // The usual items by key (ReferenceData::JOB_ASSETS), and any the employer adds.
            'assets' => ['nullable', 'array', 'max:'.ReferenceData::MAX_JOB_ASSETS],
            'assets.*' => ['string', 'max:40'],
            // Get karigars from: nearby (within reach_km of the pin) | city (reach_city).
            'reach' => ['nullable', 'string', Rule::in(ReferenceData::JOB_REACH)],
            'reach_km' => ['nullable', 'integer', 'min:'.ReferenceData::REACH_KM_MIN, 'max:'.ReferenceData::REACH_KM_MAX],
            'reach_city' => [
                Rule::requiredIf(fn () => $this->input('reach') === 'city' && $this->input('status') !== 'draft'),
                'nullable', 'string', 'max:100',
            ],
            'reach_state' => ['nullable', 'string', 'max:100'],
            'relocation_allowed' => ['sometimes', 'boolean'],
            // Pay on top of the salary: up to this much a month, and what it is.
            'incentive_min' => ['nullable', 'numeric', 'min:1', 'max:10000000', 'lte:incentive_max'],
            'incentive_max' => ['nullable', 'numeric', 'min:1', 'max:10000000', 'required_with:incentive_min'],
            'incentive_type' => ['nullable', 'string', 'max:100'],
            'work_days' => ['nullable', 'array', 'max:7'],
            'work_days.*' => ['string', Rule::in(ReferenceData::WEEKDAYS)],
            // When and where karigars can come for the interview.
            'interview_days' => ['nullable', 'array', 'max:7'],
            'interview_days.*' => ['string', Rule::in(ReferenceData::WEEKDAYS)],
            'interview_start' => ['nullable', 'date_format:H:i', 'required_with:interview_end'],
            'interview_end' => ['nullable', 'date_format:H:i', 'required_with:interview_start', 'after:interview_start'],
            'interview_address' => ['nullable', 'string', 'max:255'],
            'hiring_urgency' => ['nullable', 'string', Rule::in(ReferenceData::HIRING_URGENCIES)],
            'other_requirements' => ['nullable', 'string', 'max:500'],
            'contact_mode' => ['required', 'string', 'in:apply,call,both'],
            'contact_phone' => [
                Rule::requiredIf(fn () => in_array($this->input('contact_mode'), ['call', 'both'], true) || $this->needsFullContact()),
                'nullable', 'string', 'max:20',
            ],
            // The contact person: who the karigar meets, and who picks up a call.
            // A client that asks the company, email and address (2026-12-01)
            // must fill the whole contact on any job going live. Karigars see
            // it only on a job that takes calls.
            'contact_name' => [Rule::requiredIf(fn () => $this->needsFullContact()), 'nullable', 'string', 'max:100'],
            'contact_company' => [Rule::requiredIf(fn () => $this->needsFullContact()), 'nullable', 'string', 'max:150'],
            'contact_email' => [Rule::requiredIf(fn () => $this->needsFullContact()), 'nullable', 'email', 'max:255'],
            'contact_address' => [Rule::requiredIf(fn () => $this->needsFullContact()), 'nullable', 'string', 'max:500'],
            // Required on a job that takes calls (call / both) going live or
            // being saved live, from the website and the app alike
            // (2026-11-22). Optional on an apply-only job; a draft can wait.
            'contact_designation' => [
                Rule::requiredIf(fn () => $this->needsFullContact() || ($this->input('status') !== 'draft' && in_array($this->input('contact_mode'), ['call', 'both'], true))),
                'nullable', 'string', 'max:100',
            ],
            // The employer's AI switches for this job. Optional: left out, a
            // new job gets both on and an edit keeps what it had.
            'ai_shortlist_enabled' => ['sometimes', 'boolean'],
            'ai_call_enabled' => ['sometimes', 'boolean'],
            'status' => ['required', 'string', 'in:draft,active,closed'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ];
    }

    /** Whether this save, not a draft, comes from a client that asks the field. */
    private function asks(string $field): bool
    {
        return $this->input('status') !== 'draft' && $this->exists($field);
    }

    /**
     * A job going live from a client that asks for the whole contact, when
     * karigars may call: an apply-in-the-app job shows no contact, so it
     * asks for none and the sign-up details stand (tester, 2 Dec).
     */
    private function needsFullContact(): bool
    {
        return $this->input('status') === 'active'
            && $this->exists('contact_company')
            && $this->input('contact_mode') !== 'apply';
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'contact_designation.required' => __('Enter the contact person’s designation, e.g. Owner or Supervisor.'),
            'reach_city.required' => __('Pick the city the karigars should come from.'),
            'wage_min.max' => __('Monthly pay can be at most ₹5,00,000.'),
            'wage_max.max' => __('Monthly pay can be at most ₹5,00,000.'),
            'wage_max.gte' => __('Maximum wage cannot be lower than minimum wage.'),
            'incentive_min.lte' => __('The minimum bonus cannot be more than the maximum.'),
            'worker_fee_receiver.required' => __('Say who receives the fee or deposit.'),
            'worker_fee_note.required' => __('Explain why this fee or deposit is required.'),
            'contact_name.required' => __('Enter the contact person’s name.'),
            'contact_phone.required' => __('Enter the contact phone number.'),
            'contact_company.required' => __('Enter the company name.'),
            'contact_email.required' => __('Enter the contact email.'),
            'contact_address.required' => __('Enter the company’s complete address.'),
        ];
    }

    /**
     * A flexible job's core window must fit inside its working hours: 4 core
     * hours on an 8 hrs/day job, not 10.
     */
    public function withValidator(Validator $validator): void
    {
        // A job that has been live keeps its title, as on WorkIndia: a plan's
        // job post is for one role, and a new role is a new post. Case and
        // spacing may still be fixed.
        $validator->after(function (Validator $validator): void {
            $job = $this->route('job');

            if (! $job instanceof JobListing || $job->published_at === null || ! $this->filled('title')) {
                return;
            }

            if (self::sameTitle((string) $job->title, (string) $this->input('title'))) {
                return;
            }

            $validator->errors()->add('title', __('The job title cannot change once the job has been live. Post a new job for a different role.'));
        });

        // The contact email must be one the employer proved with a code.
        $validator->after(function (Validator $validator): void {
            $email = $this->input('contact_email');

            if (! $this->needsFullContact() || ! is_string($email) || $validator->errors()->has('contact_email')) {
                return;
            }

            if (! ContactEmails::isVerified($this->user(), $email)) {
                $validator->errors()->add('contact_email', __('Verify your email using the code we sent.'));
            }
        });

        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->hasAny(['work_hours', 'work_hours_period', 'core_start', 'core_end'])) {
                return;
            }

            $start = $this->input('core_start');
            $end = $this->input('core_end');
            $hours = $this->input('work_hours');

            if (! is_string($start) || ! is_string($end) || ! is_numeric($hours)) {
                return;
            }

            $perDay = $this->input('work_hours_period') === 'week'
                ? $hours / ReferenceData::WORK_DAYS_PER_WEEK
                : (float) $hours;
            $core = self::minutesBetween($start, $end) / 60;

            if ($core > $perDay + 1e-9) {
                $validator->errors()->add('core_end', __('Core hours (:core hrs) cannot be more than the working hours in a day (:hours hrs).', [
                    'core' => round($core, 1),
                    'hours' => round($perDay, 1),
                ]));
            }
        });
    }

    /**
     * Whether two titles are the same once case and spacing are set aside.
     */
    public static function sameTitle(string $a, string $b): bool
    {
        $normal = fn (string $t) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($t)));

        return $normal($a) === $normal($b);
    }

    /**
     * Tidies the job details: lists lose blanks and repeats (in any case), a
     * usual language or "must have" item is stored as the usual one even when
     * typed ("hindi", "Aadhaar card" → aadhaar), a remote interview has no
     * address, and no incentive amount means no incentive type. English "none",
     * from an older build, is Basic now.
     */
    private function prepareDetails(): void
    {
        foreach (['languages', 'assets', 'work_days', 'interview_days', 'qualifications', 'certifications'] as $field) {
            if (is_array($this->input($field))) {
                $list = collect($this->input($field))
                    ->map(fn ($v) => is_string($v) ? trim(preg_replace('/\s+/u', ' ', $v)) : $v)
                    ->filter(fn ($v) => $v !== '' && $v !== null)
                    ->map(fn ($v) => match (true) {
                        ! is_string($v) => $v,
                        $field === 'assets' => JobDetailLabels::assetValue($v),
                        $field === 'languages' => self::languageName($v),
                        default => $v,
                    })
                    ->unique(fn ($v) => is_string($v) ? mb_strtolower($v) : $v)
                    ->values()
                    ->all();

                $this->merge([$field => $list ?: null]);
            }
        }

        if ($this->input('english') === 'none') {
            $this->merge(['english' => 'basic']);
        }

        if ($this->has('incentive_max') && ! $this->filled('incentive_max')) {
            $this->merge(['incentive_type' => null, 'incentive_min' => null]);
        }

        // An older build or the website changes only the upper end: a saved
        // lower end now above it goes.
        $job = $this->route('job');

        if (! $this->has('incentive_min') && $this->filled('incentive_max') && $job instanceof JobListing
            && (float) $job->incentive_min > (float) $this->input('incentive_max')) {
            $this->merge(['incentive_min' => null]);
        }

        if ($this->input('interview_mode') === 'remote' && $this->has('interview_address')) {
            $this->merge(['interview_address' => null]);
        }

        foreach (['other_requirements', 'incentive_type', 'interview_address'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field)) ?: null]);
            }
        }
    }

    /**
     * The work area. A job moved to another city without naming one (the
     * website, older app builds) loses the old city's area.
     */
    private function prepareArea(): void
    {
        if (is_string($this->input('area'))) {
            $this->merge(['area' => trim(preg_replace('/\s+/u', ' ', $this->input('area'))) ?: null]);

            return;
        }

        $job = $this->route('job');

        if (! $this->has('area') && $job instanceof JobListing && $job->area !== null && $this->filled('city')
            && mb_strtolower(trim((string) $this->input('city'))) !== mb_strtolower((string) $job->city)) {
            $this->merge(['area' => null]);
        }
    }

    /**
     * "Get karigars from" (2026-11-22). Nearby takes a range, 10 km when none
     * is sent; a city job names the city, which the employer must pick. An
     * older app build sends neither: its nearby job keeps the range it had
     * (else 10 km) and its city job reaches the job's own city, as before.
     * The other reach's fields are cleared. Without `reach`, nothing changes.
     */
    private function prepareReach(): void
    {
        if (! $this->has('reach')) {
            return;
        }

        $job = $this->route('job');
        $reach = $this->input('reach');

        if ($reach === 'nearby') {
            if (! $this->filled('reach_km')) {
                $this->merge(['reach_km' => $job?->reach === 'nearby' && $job->reach_km ? $job->reach_km : ReferenceData::NEARBY_KM]);
            }
            $this->merge(['reach_city' => null, 'reach_state' => null]);

            return;
        }

        if ($reach === 'city') {
            if (! $this->has('reach_city')) {
                $kept = $job?->reach === 'city' && filled($job->reach_city);
                $this->merge([
                    'reach_city' => $kept ? $job->reach_city : $this->input('city', $job?->city),
                    'reach_state' => $kept ? $job->reach_state : $this->input('state', $job?->state),
                ]);
            }
            $this->merge(['reach_km' => null, ...self::placeNames($this->input('reach_city'), $this->input('reach_state'))]);

            return;
        }

        $this->merge(['reach_km' => null, 'reach_city' => null, 'reach_state' => null]);
    }

    /**
     * A city and state as the city list spells them ("jaipur" → Jaipur), so
     * karigars' cities match; anything not on the list stays as typed.
     *
     * @return array{reach_city: mixed, reach_state: mixed}
     */
    private static function placeNames(mixed $city, mixed $state): array
    {
        if (! is_string($city) || trim($city) === '') {
            return ['reach_city' => $city, 'reach_state' => is_string($state) ? (trim($state) ?: null) : $state];
        }

        $city = trim($city);
        $state = is_string($state) ? trim($state) : null;

        foreach (ReferenceData::states() as $known) {
            if ($state !== null && mb_strtolower($known) === mb_strtolower($state)) {
                $state = $known;
                break;
            }
        }

        foreach (ReferenceData::citiesFor($state) as $known) {
            if (mb_strtolower($known) === mb_strtolower($city)) {
                $city = $known;
                break;
            }
        }

        return ['reach_city' => $city, 'reach_state' => $state ?: null];
    }

    /** A usual language as the list spells it ("hindi" → Hindi); any other as typed. */
    private static function languageName(string $language): string
    {
        foreach (ReferenceData::SPOKEN_LANGUAGES as $known) {
            if (mb_strtolower($known) === mb_strtolower($language)) {
                return $known;
            }
        }

        return $language;
    }

    /**
     * Minutes from one "HH:MM" to the next, past midnight if the end is earlier.
     */
    public static function minutesBetween(string $start, string $end): int
    {
        [$sh, $sm] = array_map('intval', explode(':', $start));
        [$eh, $em] = array_map('intval', explode(':', $end));
        $minutes = ($eh * 60 + $em) - ($sh * 60 + $sm);

        return $minutes <= 0 ? $minutes + 24 * 60 : $minutes;
    }

    /**
     * A job may offer several shifts (QA 7 Dec 2026). A new build sends
     * `shifts`; `shift` becomes the one the hours belong to
     * ({@see ReferenceData::SHIFT_PRIORITY}). An older build sends one `shift`,
     * which becomes the list. Neither sent: left alone.
     */
    private function prepareShifts(): void
    {
        if (is_array($this->input('shifts'))) {
            $shifts = collect($this->input('shifts'))
                ->filter(fn ($shift) => is_string($shift) && $shift !== '')
                ->unique()
                ->sortBy(fn (string $shift) => array_search($shift, ReferenceData::SHIFTS, true))
                ->values()
                ->all();
            $primary = collect(ReferenceData::SHIFT_PRIORITY)->first(fn (string $shift) => in_array($shift, $shifts, true))
                ?? ($shifts[0] ?? null);

            $this->merge(['shifts' => $shifts ?: null, 'shift' => $primary]);

            return;
        }

        if ($this->has('shift')) {
            $this->merge(['shifts' => filled($this->input('shift')) ? [$this->input('shift')] : null]);
        }
    }

    /**
     * Keeps only the hours that belong to the shift picked: a day job loses
     * any rotational timings or flexible hours left over from an earlier
     * choice. Fields an older app build does not know about are left alone,
     * so its edit does not wipe what a newer build saved. A flexible job's
     * hours default to per day.
     */
    private function prepareSchedule(): void
    {
        if (! $this->has('shift')) {
            return;
        }

        $shift = $this->input('shift');
        $merge = [];

        if (is_array($this->input('shift_timings'))) {
            $merge['shift_timings'] = array_values(array_filter(
                $this->input('shift_timings'),
                fn ($timing) => ! is_array($timing) || filled($timing['start'] ?? null) || filled($timing['end'] ?? null),
            )) ?: null;
        }

        if ($shift !== 'rotational') {
            $merge['shift_timings'] = null;
        } elseif (filled($merge['shift_timings'] ?? null)) {
            // The list replaces the single pair of times.
            $merge['shift_start'] = null;
            $merge['shift_end'] = null;
        }

        // Part-time / overtime alone have no fixed hours (7 Dec 2026): drop
        // times an earlier day shift left behind.
        if (in_array($shift, ['part_time', 'overtime'], true)) {
            $merge['shift_start'] = null;
            $merge['shift_end'] = null;
        }

        if ($shift !== 'flexible') {
            $merge += ['work_hours' => null, 'work_hours_period' => null, 'core_start' => null, 'core_end' => null];
        } else {
            if ($this->filled('work_hours') && ! $this->filled('work_hours_period')) {
                $merge['work_hours_period'] = 'day';
            }

            if ($this->has('work_hours') || $this->has('core_start')) {
                // No fixed shift: the hours and the core window say it all.
                $merge['shift_start'] = null;
                $merge['shift_end'] = null;
            }
        }

        $this->merge($merge);
    }
}
