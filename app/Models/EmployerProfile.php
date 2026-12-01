<?php

namespace App\Models;

use App\Services\BunnyCdn;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $company_name
 * @property string|null $business_type
 * @property string|null $legal_name
 * @property string|null $registered_address
 * @property string|null $gstin
 * @property string|null $pan_number the business PAN from sign-up step 5, encrypted
 * @property string|null $phone
 * @property string|null $address
 * @property string|null $area
 * @property string|null $city
 * @property string|null $state
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $logo_path
 * @property string|null $about
 * @property int $contact_quota_bonus
 * @property Carbon|null $free_post_used_at
 * @property string|null $hiring_as
 * @property string|null $industry
 * @property string|null $industry_other
 * @property string|null $hiring_frequency
 * @property string|null $company_size
 * @property array<int, string>|null $hiring_categories
 * @property int $credit_balance
 */
class EmployerProfile extends Model
{
    protected $fillable = [
        'company_name', 'gstin', 'pan_number', 'phone', 'address', 'area', 'city', 'state',
        'latitude', 'longitude', 'logo_path', 'about', 'contact_quota_bonus',
        'free_post_used_at', 'hiring_as', 'industry', 'industry_other', 'hiring_frequency', 'company_size',
        'hiring_categories', 'credit_balance', 'business_type', 'legal_name',
        'registered_address', 'ai_call_settings',
    ];

    /**
     * A proprietor's PAN is their own: it only leaves through the employer's
     * own profile answer, never with a profile sent to a page.
     *
     * @var list<string>
     */
    protected $hidden = ['pan_number'];

    protected function casts(): array
    {
        return [
            'pan_number' => 'encrypted',
            'free_post_used_at' => 'datetime',
            'hiring_categories' => 'array',
            'credit_balance' => 'integer',
            'ai_call_settings' => 'array',
        ];
    }

    /** @var list<string> */
    protected $appends = ['logo_url'];

    /**
     * Public URL for the uploaded company logo, or null when none is set.
     *
     * @return Attribute<string|null, never>
     */
    protected function logoUrl(): Attribute
    {
        return Attribute::get(
            fn (): ?string => BunnyCdn::url($this->logo_path),
        );
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
