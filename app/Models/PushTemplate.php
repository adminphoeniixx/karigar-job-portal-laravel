<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A push message kept for reuse (Admin → Push Notifications → Templates).
 *
 * There are two kinds. One an admin added has no key and is sent by hand. One with
 * a key from AUTOMATIC is sent by the system: its title and message stay null until
 * an admin writes their own, and until then everybody gets the built-in wording in
 * the language of their app.
 *
 * @property int $id
 * @property string|null $key
 * @property string $name
 * @property string|null $title
 * @property string|null $body
 * @property string|null $url
 * @property array<string, string>|null $audience
 */
class PushTemplate extends Model
{
    public const KYC_APPROVED_KARIGAR = 'kyc_approved_karigar';

    public const KYC_APPROVED_EMPLOYER = 'kyc_approved_employer';

    public const KYC_REJECTED = 'kyc_rejected';

    /**
     * The pushes the system sends by itself: when, the built-in wording, and the
     * placeholders that wording may use.
     *
     * @var array<string, array{when: string, title: string, body: string, placeholders: list<string>}>
     */
    public const AUTOMATIC = [
        self::KYC_APPROVED_KARIGAR => [
            'when' => 'Sent by itself when a karigar’s KYC is approved.',
            'title' => 'You are verified',
            'body' => 'Your documents are verified. You can apply to jobs, and your profile shows the verified badge.',
            'placeholders' => [],
        ],
        self::KYC_APPROVED_EMPLOYER => [
            'when' => 'Sent by itself when an employer’s KYC is approved.',
            'title' => 'You are verified',
            'body' => 'Your business is verified. You can post jobs now.',
            'placeholders' => [],
        ],
        self::KYC_REJECTED => [
            'when' => 'Sent by itself when a KYC is rejected, with the reason the admin wrote.',
            'title' => 'Verification not approved',
            'body' => 'Reason: {{ reason }}. Fix it and submit again.',
            'placeholders' => ['reason'],
        ],
    ];

    protected $fillable = ['name', 'title', 'body', 'url', 'audience', 'created_by'];

    protected function casts(): array
    {
        return ['audience' => 'array'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isAutomatic(): bool
    {
        return $this->key !== null;
    }

    /**
     * An automatic push as the admin worded it, or null while it is on the built-in
     * wording.
     *
     * @param  array<string, string|null>  $data  placeholder => value
     * @return array{title: string, body: string}|null
     */
    public static function wording(string $key, array $data = []): ?array
    {
        $template = self::query()->where('key', $key)->first();

        if ($template === null || blank($template->title) || blank($template->body)) {
            return null;
        }

        $fill = fn (string $text): string => (string) preg_replace_callback(
            '/\{\{\s*(\w+)\s*\}\}/',
            fn (array $m): string => (string) ($data[$m[1]] ?? ''),
            $text,
        );

        return ['title' => $fill($template->title), 'body' => $fill($template->body)];
    }
}
