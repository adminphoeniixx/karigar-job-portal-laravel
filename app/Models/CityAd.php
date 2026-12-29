<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the admins did about a city on Admin → City Growth.
 *
 * @property int $id
 * @property string $state
 * @property string $city
 * @property Carbon|null $alerted_at
 * @property int|null $alerted_count
 * @property Carbon|null $ad_started_at
 * @property int|null $started_by
 */
class CityAd extends Model
{
    protected $fillable = ['state', 'city', 'alerted_at', 'alerted_count', 'ad_started_at', 'started_by'];

    protected function casts(): array
    {
        return ['alerted_at' => 'datetime', 'ad_started_at' => 'datetime', 'alerted_count' => 'integer'];
    }
}
