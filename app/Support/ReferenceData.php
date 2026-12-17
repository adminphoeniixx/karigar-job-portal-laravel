<?php

namespace App\Support;

/**
 * Static reference lists the mobile app needs to populate dropdowns / chips
 * during registration and job filtering. Mirrors the frontend TS data files
 * (resources/js/data/*) so web and app stay in sync.
 */
class ReferenceData
{
    /**
     * Languages a worker may speak — used for job matching (not the app UI locale).
     *
     * @var list<string>
     */
    public const SPOKEN_LANGUAGES = [
        'Hindi', 'English', 'Tamil', 'Telugu', 'Kannada', 'Malayalam',
        'Marathi', 'Bengali', 'Gujarati', 'Punjabi', 'Odia', 'Urdu',
    ];

    /**
     * Highest-education options, low → high.
     *
     * @var list<string>
     */
    public const EDUCATION_LEVELS = [
        'Below 10th', '10th Pass', '12th Pass', 'ITI / Diploma', 'Graduate', 'Post Graduate',
    ];

    /**
     * Wage periods on offer. Only monthly now: a daily or hourly figure from
     * an older app build is converted on the way in (App\Support\Wage).
     *
     * @var list<string>
     */
    public const WAGE_TYPES = [Wage::MONTHLY];

    /**
     * Work-shift options for a job post (must match JobListingRequest shift rule).
     *
     * @var list<string>
     */
    public const SHIFTS = ['day', 'night', 'part_time', 'overtime', 'rotational', 'flexible'];

    /**
     * What each shift is called, on jobs and in a karigar's shift preference
     * (QA 7 Dec 2026 added Part-time and Overtime ready).
     *
     * @var array<string, string>
     */
    public const SHIFT_LABELS = [
        'day' => 'Day shift',
        'night' => 'Night shift',
        'part_time' => 'Part-time',
        'overtime' => 'Overtime ready',
        'rotational' => 'Rotational',
        'flexible' => 'Flexible',
    ];

    /**
     * Of the shifts a job lists, the one its hours belong to, first match
     * wins: a "Day shift + Overtime ready" job keeps the day hours.
     *
     * @var list<string>
     */
    public const SHIFT_PRIORITY = ['rotational', 'day', 'night', 'flexible', 'part_time', 'overtime'];

    /**
     * How a karigar may ask to be paid. Jobs stay monthly ({@see WAGE_TYPES});
     * a karigar's expected pay may be a month's salary, a day's wage (dihadi)
     * or a per-piece rate (QA 7 Dec 2026).
     *
     * @var array<string, string>
     */
    public const WORKER_WAGE_TYPES = [
        'monthly' => 'Monthly salary',
        'daily' => 'Daily wage (Dihadi)',
        'piece' => 'Per-piece rate',
    ];

    /**
     * How comfortable a karigar is with English, low → high. (A job's own
     * English requirement is {@see ENGLISH_LEVELS}.)
     *
     * @var array<string, string>
     */
    public const WORKER_ENGLISH_LEVELS = [
        'none' => 'No English',
        'basic' => 'Basic reading & billing',
        'conversational' => 'Conversational',
        'fluent' => 'Fluent',
    ];

    /**
     * Documents and things a karigar has, for the employer's
     * "Documents & resources" filter.
     *
     * @var array<string, string>
     */
    public const WORKER_RESOURCES = [
        'aadhaar' => 'Aadhaar card',
        'pan' => 'PAN card',
        'bank_account' => 'Bank account',
        'driving_licence' => 'Driving licence',
        'smartphone' => 'Smartphone',
        'bike' => 'Bike',
        'bicycle' => 'Cycle',
        'laptop' => 'Laptop',
        'own_tools' => 'Own tools',
    ];

    /**
     * A key => label list as the apps take it: [{key, label}], in order.
     *
     * @param  array<string, string>  $labels
     * @return list<array{key: string, label: string}>
     */
    public static function options(array $labels): array
    {
        return collect($labels)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values()->all();
    }

    /** The age a karigar may give. */
    public const WORKER_AGE_MIN = 14;

    public const WORKER_AGE_MAX = 80;

    /**
     * Hours the job form fills in when a day or night shift is picked; the
     * employer can change them.
     *
     * @var array<string, array{start: string, end: string}>
     */
    public const SHIFT_DEFAULTS = [
        'day' => ['start' => '09:00', 'end' => '18:00'],
        'night' => ['start' => '21:00', 'end' => '06:00'],
    ];

    /** Most shifts a rotational job may list ("+ Add Shift Timing"). */
    public const MAX_SHIFT_TIMINGS = 6;

    /**
     * A flexible job's working hours are counted per day or per week.
     *
     * @var list<string>
     */
    public const WORK_HOURS_PERIODS = ['day', 'week'];

    /**
     * Working days in a week, to turn a weekly figure into a daily one when
     * checking a flexible job's core hours fit (40 hrs/week ≈ 6.7 hrs/day).
     * Six: the usual working week for karigars.
     */
    public const WORK_DAYS_PER_WEEK = 6;

    /**
     * Who a job is for. "both" = male or female.
     *
     * @var list<string>
     */
    public const GENDERS = ['male', 'female', 'both'];

    /**
     * Perks suggested on the job form. Only suggestions: an employer can add
     * any perk of its own, and its past ones are offered back to it.
     *
     * @var list<string>
     */
    public const PERKS = [
        'ESI', 'PF', 'Food', 'Accommodation', 'Travel allowance', 'Bonus', 'Overtime pay',
        'Weekly off', 'Paid leave', 'Medical insurance', 'Uniform', 'Tools provided',
    ];

    /**
     * How a worker may reach the employer (must match JobListingRequest contact_mode rule).
     *
     * @var list<string>
     */
    public const CONTACT_MODES = ['apply', 'call', 'both'];

    /**
     * Industry options for the employer registration/profile dropdown.
     *
     * @var list<string>
     */
    public const INDUSTRIES = [
        'Construction & Real Estate', 'Interiors & Furnishing', 'Facility & Maintenance',
        'Manufacturing', 'Home Services', 'Hospitality', 'Logistics & Transport', 'Other',
    ];

    /**
     * Company-size buckets for the employer registration dropdown.
     *
     * @var list<string>
     */
    public const COMPANY_SIZES = ['1–10', '11–50', '51–200', '200+'];

    /**
     * "You are hiring as" options on the employer registration wizard.
     *
     * @var list<string>
     */
    public const HIRING_AS = ['business', 'contractor', 'individual'];

    /**
     * "Type of work" for someone hiring for their own home (sign-up step 2
     * when hiring as an individual), in place of the business industries.
     * Saved in `industry`, like an industry; "Other" may come with the
     * person's own words in `industry_other`. Each is a group of the
     * platform's crafts ({@see CRAFT_GROUPS}); it offered Plumber, Driver and
     * Cook before (3 Dec QA), none of them a craft here.
     *
     * @var list<string>
     */
    public const INDIVIDUAL_WORK_TYPES = [
        'Clothes & stitching', 'Home decor & handicrafts', 'Jewellery, bags & accessories', 'Electrical & appliance repair', 'Other',
    ];

    /**
     * The crafts (category names) of each individual type of work. Only the
     * active ones are offered.
     *
     * @var array<string, list<string>>
     */
    public const CRAFT_GROUPS = [
        'Clothes & stitching' => ['Tailoring', 'Kadhai / Embroidery', 'Bunai / Knitting', 'Crochet'],
        'Home decor & handicrafts' => [
            'Weaving', 'Painting & Coloring', 'Pottery / Handmade Pots', 'Wood Carving', 'Basket / Cane Work',
            'Decorative Handicrafts', 'Clay Work', 'Traditional / Artisan Crafts',
        ],
        'Jewellery, bags & accessories' => ['Handmade Jewellery', 'Handmade Bags / Accessories'],
        'Electrical & appliance repair' => ['Electrician', 'AC & Appliance Repair'],
    ];

    /**
     * Types of work saved before 3 Dec 2026, so an account that has one
     * still gets crafts on step 4.
     *
     * @var list<string>
     */
    public const OLD_WORK_TYPES = [
        'Home Repair & Maintenance', 'Construction & Renovation', 'Household & Domestic Help', 'Event & Personal Work',
    ];

    /**
     * "How often do you hire?" for someone hiring for their own home.
     *
     * @var array<string, string>
     */
    public const HIRING_FREQUENCIES = [
        'one_time' => 'One-time work',
        'occasional' => 'Occasional',
        'regular' => 'Regular / Monthly',
    ];

    /**
     * The crafts a business in each industry usually hires for (17 Dec QA:
     * step 4 offered every craft whatever step 2 said). Names not active on
     * the platform are dropped; an industry left with none offers them all.
     *
     * @var array<string, list<string>>
     */
    public const INDUSTRY_CRAFTS = [
        'Construction & Real Estate' => [
            'Electrician', 'AC & Appliance Repair', 'Painting & Coloring', 'Wood Carving', 'Decorative Handicrafts',
        ],
        'Interiors & Furnishing' => [
            'Wood Carving', 'Painting & Coloring', 'Weaving', 'Basket / Cane Work', 'Decorative Handicrafts',
            'Clay Work', 'Pottery / Handmade Pots', 'Traditional / Artisan Crafts', 'Tailoring', 'Kadhai / Embroidery',
        ],
        'Facility & Maintenance' => ['Electrician', 'AC & Appliance Repair', 'Painting & Coloring'],
        'Manufacturing' => [
            'Tailoring', 'Kadhai / Embroidery', 'Bunai / Knitting', 'Crochet', 'Weaving',
            'Handmade Jewellery', 'Handmade Bags / Accessories', 'Pottery / Handmade Pots', 'Clay Work',
            'Wood Carving', 'Basket / Cane Work', 'Decorative Handicrafts', 'Traditional / Artisan Crafts',
        ],
        'Home Services' => ['Electrician', 'AC & Appliance Repair', 'Tailoring', 'Painting & Coloring'],
        'Hospitality' => [
            'Decorative Handicrafts', 'Painting & Coloring', 'Traditional / Artisan Crafts', 'Tailoring',
            'Electrician', 'AC & Appliance Repair',
        ],
        'Logistics & Transport' => ['Electrician', 'AC & Appliance Repair'],
    ];

    /**
     * What sign-up step 4 offers for each industry or type of work: the
     * platform's active crafts. A type of work offers its own group, a
     * business industry its INDUSTRY_CRAFTS; "Other" and the old types
     * offer every craft.
     *
     * @param  list<string>  $crafts  the active category names
     * @return array<string, list<string>>
     */
    public static function hiringSkills(array $crafts): array
    {
        $crafts = array_values($crafts);
        $skills = [];

        foreach (self::CRAFT_GROUPS as $type => $group) {
            $own = array_values(array_filter($crafts, fn (string $c) => in_array($c, $group, true)));
            $skills[$type] = $own === [] ? $crafts : $own;
        }

        foreach (self::INDUSTRY_CRAFTS as $industry => $usual) {
            $own = array_values(array_filter($crafts, fn (string $c) => in_array($c, $usual, true)));
            $skills[$industry] = $own === [] ? $crafts : $own;
        }

        foreach ([...self::INDUSTRIES, ...self::OLD_WORK_TYPES, 'Other'] as $key) {
            $skills[$key] ??= $crafts;
        }

        return $skills;
    }

    /**
     * How an interview can be held (Schedule interview sheet).
     *
     * @var list<string>
     */
    public const INTERVIEW_MODES = ['site', 'phone', 'video'];

    /**
     * Why an applicant was rejected, shown to the employer only. The first
     * group is what the employer picks; the ai_* ones are written by the AI
     * (low match score, or the karigar ruled themselves out on its call).
     */
    public const EMPLOYER_REJECTION_REASONS = [
        'skills_mismatch' => 'Skills don’t match',
        'less_experience' => 'Not enough experience',
        'wage_too_high' => 'Asks for more pay',
        'too_far' => 'Lives too far',
        'not_reachable' => 'Didn’t answer the phone',
        'position_filled' => 'Position already filled',
        'other' => 'Other',
    ];

    public const REJECTION_REASONS = self::EMPLOYER_REJECTION_REASONS + [
        'ai_low_match' => 'Low AI match',
        'ai_not_interested' => 'Not interested (said on the AI call)',
        'ai_already_placed' => 'Already has a job (said on the AI call)',
    ];

    /**
     * Where a job's work is done: at the employer's place, from the karigar's
     * home, or either.
     */
    public const WORK_MODES = ['on_site', 'remote', 'both'];

    /**
     * How a job's interview is held, as the employer says on the listing. Not
     * the same list as INTERVIEW_MODES, which is the mode of one booked
     * interview: a remote job interview becomes a phone or video one.
     */
    public const JOB_INTERVIEW_MODES = ['on_site', 'remote', 'both'];

    /**
     * How much English a job needs: Basic, Good or Fluent (2026-11-22; the
     * old "none" is taken as basic).
     *
     * @var list<string>
     */
    public const ENGLISH_LEVELS = ['basic', 'good', 'fluent'];

    /**
     * Where the karigars a job wants live: within a range of the job's pin
     * (`reach_km`), or in a city the employer picks (`reach_city`).
     *
     * @var list<string>
     */
    public const JOB_REACH = ['nearby', 'city'];

    /** "Nearby" reach when the job gives no range, in km from the job's map pin. */
    public const NEARBY_KM = 10;

    /** The range a nearby job may give, in km. */
    public const REACH_KM_MIN = 1;

    public const REACH_KM_MAX = 50;

    /**
     * The ranges offered as one-tap chips under the slider.
     *
     * @var list<int>
     */
    public const REACH_KM_QUICK = [5, 10, 20, 30];

    /** How far a city job reaches from its pin when the city is its own, for karigars whose city is spelt differently. */
    public const CITY_KM = 30;

    /** Most languages, and most "must have" items, a job may list (the usual ones plus the employer's own). */
    public const MAX_JOB_LANGUAGES = 15;

    public const MAX_JOB_ASSETS = 15;

    /**
     * What a fee the karigar pays is for.
     *
     * @var list<string>
     */
    public const WORKER_FEE_PURPOSES = ['uniform', 'tools', 'security_deposit', 'training', 'exam', 'documentation', 'other'];

    /**
     * What a karigar may need to have for a job.
     *
     * @var list<string>
     */
    public const JOB_ASSETS = ['aadhaar', 'pan', 'bank_account', 'smartphone', 'bike', 'driving_licence', 'own_tools', 'certificate'];

    /**
     * Days of the week, Monday first, for working and interview days.
     *
     * @var list<string>
     */
    public const WEEKDAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /** Working and interview days a new job starts with: Monday to Saturday. */
    public const DEFAULT_WORK_DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    /**
     * How soon the employer must fill the job.
     *
     * @var list<string>
     */
    public const HIRING_URGENCIES = ['asap', 'soon', 'can_wait', 'immediate'];

    /**
     * What the job form offers since 2026-12-01. "immediate" (the old "Urgent")
     * is still accepted from older app builds and the website.
     *
     * @var list<string>
     */
    public const JOINING_CHOICES = ['asap', 'soon', 'can_wait'];

    /**
     * Who takes a fee the karigar pays.
     *
     * @var list<string>
     */
    public const WORKER_FEE_RECEIVERS = ['employer', 'contractor', 'consultancy', 'other'];

    /**
     * Suggested qualifications for a job; any other is typed.
     *
     * @var list<string>
     */
    public const QUALIFICATIONS = ['Not required', '5th pass', '8th pass', '10th pass', '12th pass', 'ITI', 'Diploma', 'Graduate'];

    /**
     * Suggested certificates and licences for a job; any other is typed.
     *
     * @var list<string>
     */
    public const CERTIFICATIONS = [
        'ITI trade certificate', 'Skill India (PMKVY) certificate', 'NSQF certificate',
        'Apprenticeship certificate', 'Wireman / electrician licence', 'Safety training certificate',
        'Driving licence', 'Police verification',
    ];

    /** Most qualifications, and most certifications, a job may list. */
    public const MAX_JOB_QUALIFICATIONS = 10;

    /** The age range a job may ask for. Never under 18. */
    public const JOB_AGE_MIN = 18;

    public const JOB_AGE_MAX = 70;

    /**
     * Sort options for the employer's Find Workers screen. The app offers
     * Most relevant, Recently active, Experience high → low, Salary low →
     * high and Nearest first; `rating` stays for older builds.
     *
     * @var list<string>
     */
    public const WORKER_SORTS = ['best_match', 'recent', 'experience', 'wage_low', 'nearest', 'rating'];

    /**
     * What each sort is called in the apps.
     *
     * @var array<string, string>
     */
    public const WORKER_SORT_LABELS = [
        'best_match' => 'Most relevant',
        'recent' => 'Recently active',
        'experience' => 'Experience: High to low',
        'wage_low' => 'Salary: Low to high',
        'nearest' => 'Nearest first',
    ];

    /**
     * App UI languages (mirrors the LANGS list in the frontend switcher).
     *
     * @var list<array{code: string, native: string, english: string}>
     */
    public const APP_LANGUAGES = [
        ['code' => 'hinglish', 'native' => 'Hindi + English', 'english' => 'Hinglish'],
        ['code' => 'en', 'native' => 'English', 'english' => 'English'],
        ['code' => 'hi', 'native' => 'हिन्दी', 'english' => 'Hindi'],
        ['code' => 'ta', 'native' => 'தமிழ்', 'english' => 'Tamil'],
        ['code' => 'te', 'native' => 'తెలుగు', 'english' => 'Telugu'],
        ['code' => 'bn', 'native' => 'বাংলা', 'english' => 'Bengali'],
        ['code' => 'mr', 'native' => 'मराठी', 'english' => 'Marathi'],
    ];

    /**
     * @return list<string>
     */
    public static function states(): array
    {
        return IndianCities::states();
    }

    /**
     * @return list<string>
     */
    public static function citiesFor(?string $state): array
    {
        return IndianCities::citiesFor($state);
    }
}
