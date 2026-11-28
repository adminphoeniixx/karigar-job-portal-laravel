<?php

namespace App\Http\Resources\Api;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'role' => $this->role->value,
            'locale' => $this->locale,
            'avatar_url' => $this->workerProfile?->avatar_url ?? $this->employerProfile?->logo_url,
            'company_name' => $this->employerProfile?->company_name,
            // Set once the employer finishes (or skips) sign-up step 5. Null
            // means sign-up is not done: the app sends them back to it. An
            // individual has no company name, so that could not tell.
            'hiring_as' => $this->employerProfile?->hiring_as,
            'rating' => [
                'average' => $this->averageRating(),
                'count' => $this->reviewsReceived()->count(),
            ],
        ];
    }
}
