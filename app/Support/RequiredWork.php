<?php

namespace App\Support;

use App\Models\Category;
use App\Models\User;
use Closure;

/**
 * A karigar's skills and experience are compulsory (29 Dec 2026): at least one
 * skill besides the category itself, and the years of work, 0 for someone new.
 * Accounts from before are asked the next time they save these fields; nobody
 * is locked out for them.
 */
class RequiredWork
{
    /**
     * For the profile forms. A single switch or the first sign-up steps still
     * save without these two fields.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(User $user): array
    {
        $years = $user->workerProfile?->experience_years === null ? ['required_with:skills'] : ['sometimes', 'required'];

        return [
            'skills' => ['sometimes', 'required', 'array', 'max:30', self::beyondCategory(...)],
            'skills.*' => ['string', 'max:50'],
            'experience_years' => [...$years, 'nullable', 'integer', 'min:0', 'max:70'],
        ];
    }

    /**
     * The category is kept among the skills, so it alone is not a skill.
     *
     * @param  mixed  $skills
     */
    public static function hasSkill($skills, ?string $category = null): bool
    {
        $lower = fn ($value) => is_string($value) ? mb_strtolower(trim($value)) : '';
        $map = Category::cachedSkillsMap();
        // A name that is both a category and a listed skill counts as a skill.
        $categories = collect(array_keys($map))->map($lower)
            ->diff(collect($map)->flatten()->map($lower))
            ->push($lower($category));

        return collect(is_array($skills) ? $skills : [])->map($lower)->filter()->diff($categories)->isNotEmpty();
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'email.required' => __('Enter your email address.'),
            'email.email' => __('Enter your email address.'),
            'email.unique' => __('This email is already used by another account.'),
            'gender.required' => __('Choose your gender.'),
            'area.required' => __('Choose your area.'),
            'spoken_languages.required' => __('Pick at least one language you speak.'),
            'education.required' => __('Choose how much you have studied.'),
            'expected_wage.required' => __('Enter the salary you expect.'),
            'expected_wage.min' => __('Enter the salary you expect.'),
            'skills.required' => self::skillMessage(),
            'experience_years.required' => self::experienceMessage(),
            'experience_years.required_with' => self::experienceMessage(),
        ];
    }

    public static function skillMessage(): string
    {
        return __('Choose at least one skill of your work.');
    }

    private static function experienceMessage(): string
    {
        return __('Enter your experience in years. Enter 0 if you are new.');
    }

    private static function beyondCategory(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::hasSkill($value)) {
            $fail(self::skillMessage());
        }
    }
}
