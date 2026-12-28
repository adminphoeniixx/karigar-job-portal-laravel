<?php

namespace App\Support;

use App\Models\User;
use App\Models\WorkerProfile;
use App\Rules\PersonName;
use Illuminate\Database\Eloquent\Builder;

/**
 * A karigar's state and city are compulsory (27 Dec 2026). 45 of 102 karigars
 * had neither: the app saved nothing until the last sign-up step, and let
 * whoever stopped halfway straight in the next time.
 */
class RequiredLocation
{
    public static function missing(?WorkerProfile $profile): bool
    {
        return $profile === null || blank($profile->state) || blank($profile->city);
    }

    /** Sign-up was left unfinished (no name, place or work): the app opens its sign-up form again. */
    public static function signUpUnfinished(User $user): bool
    {
        return $user->isWorker() && (! PersonName::isReal($user->name) || self::missing($user->workerProfile) || empty($user->workerProfile->skills));
    }

    /**
     * The karigars {@see signUpUnfinished()} is true for, as a query.
     *
     * @param  Builder<User>  $karigars
     */
    public static function whereSignUpUnfinished(Builder $karigars): void
    {
        $karigars->whereDoesntHave('workerProfile', fn (Builder $done) => $done
            ->where('state', '!=', '')
            ->where('city', '!=', '')
            ->whereRaw("cast(skills as text) not in ('', '[]', 'null')"));
    }

    /**
     * State and city on the profile form: never emptied once saved, and asked
     * for with the skills until then. The name (first sign-up step), a single
     * switch or a pay change still saves without them.
     *
     * @return array<string, list<string>>
     */
    public static function rules(User $user): array
    {
        $need = self::missing($user->workerProfile) ? ['required_with:skills'] : ['sometimes', 'required'];

        return [
            'state' => [...$need, 'nullable', 'string', 'max:100'],
            'city' => [...$need, 'nullable', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'state.required' => __('Choose your state.'),
            'state.required_with' => __('Choose your state.'),
            'city.required' => __('Choose your city.'),
            'city.required_with' => __('Choose your city.'),
        ];
    }

    public static function askMessage(): string
    {
        return __('Add your state and city to your profile first, then apply.');
    }
}
