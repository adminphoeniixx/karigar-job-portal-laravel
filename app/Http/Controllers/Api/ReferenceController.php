<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\IndiaAreas;
use App\Support\IndianCities;
use App\Support\KycRequirements;
use App\Support\ReferenceData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Static/reference data the mobile app needs to build its dropdowns, chips
 * and filters during registration and job browsing.
 */
class ReferenceController extends Controller
{
    /**
     * Everything in one call so the app can cache it on first launch.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'states' => ReferenceData::states(),
            // What a karigar picks at sign-up is what jobs are posted under,
            // so the two match: all active craft categories.
            'skills' => $this->categories(),
            'spoken_languages' => ReferenceData::SPOKEN_LANGUAGES,
            'education_levels' => ReferenceData::EDUCATION_LEVELS,
            'wage_types' => ReferenceData::WAGE_TYPES,
            'app_languages' => ReferenceData::APP_LANGUAGES,
            'job_categories' => $this->categories(),
            // Skills to suggest once a category is picked on the job form.
            'category_skills' => Category::cachedSkillsMap(),
            // Job titles ("job profiles") for the job form's title dropdown,
            // each with the category it belongs to.
            'job_profiles' => Category::cachedJobProfiles(),
            // Employer-app dropdowns.
            'shifts' => ReferenceData::SHIFTS,
            // Hours to pre-fill for a day / night shift, how many shifts a
            // rotational job may list, and a flexible job's hour periods.
            'shift_defaults' => ReferenceData::SHIFT_DEFAULTS,
            'max_shift_timings' => ReferenceData::MAX_SHIFT_TIMINGS,
            'work_hours_periods' => ReferenceData::WORK_HOURS_PERIODS,
            'genders' => ReferenceData::GENDERS,
            'perks' => ReferenceData::PERKS,
            'contact_modes' => ReferenceData::CONTACT_MODES,
            // Suggestions for the job post; an employer may add their own.
            'qualifications' => ReferenceData::QUALIFICATIONS,
            'certifications' => ReferenceData::CERTIFICATIONS,
            'industries' => ReferenceData::INDUSTRIES,
            'company_sizes' => ReferenceData::COMPANY_SIZES,
            'hiring_as' => ReferenceData::HIRING_AS,
            // Sign-up step 2 for someone hiring for their own home: the type of
            // work (each with the skills it covers, shown in brackets) and how
            // often they hire.
            'individual_work_types' => collect(ReferenceData::INDIVIDUAL_WORK_TYPES)
                ->map(fn (string $type) => ['name' => $type, 'skills' => $type === 'Other' ? [] : ReferenceData::hiringSkills($this->categories())[$type]])
                ->values(),
            'hiring_frequencies' => collect(ReferenceData::HIRING_FREQUENCIES)
                ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])
                ->values(),
            // Sign-up step 4: the skills to offer for the industry or type of
            // work picked on step 2 ("Other" = all of them), then "+ Other".
            'hiring_skills' => ReferenceData::hiringSkills($this->categories()),
            'interview_modes' => ReferenceData::INTERVIEW_MODES,
            'worker_sorts' => ReferenceData::WORKER_SORTS,
            // QA 7 Dec 2026: the karigar profile's new questions and the
            // employer's Karigar Database filters, each as {key, label}.
            'shift_options' => ReferenceData::options(ReferenceData::SHIFT_LABELS),
            'worker_wage_types' => ReferenceData::options(ReferenceData::WORKER_WAGE_TYPES),
            'worker_english_levels' => ReferenceData::options(ReferenceData::WORKER_ENGLISH_LEVELS),
            'worker_resources' => ReferenceData::options(ReferenceData::WORKER_RESOURCES),
            'worker_sort_options' => ReferenceData::options(ReferenceData::WORKER_SORT_LABELS),
            'worker_age' => ['min' => ReferenceData::WORKER_AGE_MIN, 'max' => ReferenceData::WORKER_AGE_MAX],
            // Verification screens: business types, the documents each needs,
            // number formats and what can stand in for a missing document.
            'verification' => KycRequirements::reference(),
        ]);
    }

    /**
     * Cities for a given state (dependent dropdown).
     */
    public function cities(Request $request): JsonResponse
    {
        $data = $request->validate(['state' => ['required', 'string', 'max:100']]);

        return response()->json([
            'cities' => ReferenceData::citiesFor($data['state']),
        ]);
    }

    /**
     * Cities of every state matching the typed text, each with its state:
     * the job post's "Get karigars from → From a city" box. Up to 8, best
     * match first (bigger places first among equals).
     */
    public function citySearch(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:50']]);

        return response()->json([
            'cities' => IndianCities::search($data['q']),
        ]);
    }

    /**
     * The areas of one city (India Post's post-office localities), each with
     * its pincode and, when mapped, its point for the job's map pin. An area
     * not listed is typed by the employer.
     */
    public function areas(Request $request): JsonResponse
    {
        $data = $request->validate([
            'state' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
        ]);

        return response()->json([
            'areas' => IndiaAreas::for($data['state'], $data['city']),
        ]);
    }

    /**
     * Active job categories (admin-managed).
     */
    public function jobCategories(): JsonResponse
    {
        return response()->json(['job_categories' => $this->categories()]);
    }

    /**
     * @return list<string>
     */
    private function categories(): array
    {
        return array_values(Category::cachedActiveNames());
    }
}
