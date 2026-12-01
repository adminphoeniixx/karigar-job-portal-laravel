<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An email an employer account asked to show on its jobs: the code sent to
 * it, then when it was proved.
 *
 * @property int $id
 * @property int $user_id
 * @property string $email
 * @property string|null $code_hash
 * @property Carbon|null $sent_at
 * @property Carbon|null $expires_at
 * @property int $attempts
 * @property Carbon|null $verified_at
 */
class ContactEmailVerification extends Model
{
    protected $fillable = ['user_id', 'email', 'code_hash', 'sent_at', 'expires_at', 'attempts', 'verified_at'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }
}
