<?php

namespace App\Support;

/**
 * The parts of the admin panel, and how much of each a role may use (26 Dec 2026).
 *
 * A section is a group of admin pages. Each one is either hidden, viewable, or
 * fully managed: viewing is any GET (a CSV export included), managing is any other
 * request (save, approve, suspend, reset, delete).
 *
 * Every admin URL maps to exactly one section through {@see sectionFor()}. A URL
 * that maps to none is refused for everyone except the super admin, so a new
 * admin page is closed until it is added here. The test suite checks that every
 * admin route is mapped.
 */
final class AdminAccess
{
    public const NONE = 'none';

    public const VIEW = 'view';

    public const MANAGE = 'manage';

    /**
     * section key => [label, what it covers]
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const SECTIONS = [
        'overview' => ['Overview', 'The dashboard numbers and charts.'],
        'reports' => ['Reports & city growth', 'Filtered reports, CSV exports, and which cities are ready for job post ads.'],
        'directory' => ['Employers & Karigars', 'The two directories. Managing lets the admin edit an employer’s company profile.'],
        'users' => ['Users', 'Suspend or reinstate accounts, add bonus contacts, delete accounts.'],
        'jobs' => ['Job moderation', 'Approve, reject, pause or reopen jobs held for the safety check.'],
        'escrows' => ['Escrows', 'Escrow oversight, releases and refunds.'],
        'kyc' => ['KYC review', 'Approve or reject identity and business documents.'],
        'verification_calls' => ['AI verification calls', 'See and start the AI calls that explain KYC.'],
        'categories' => ['Categories & job titles', 'The craft categories and the job titles employers typed.'],
        'plans' => ['Plans & limits', 'Subscription plans, prices and posting limits.'],
        'billing' => ['Billing', 'Every subscription and payment, the invoices, and the GST list for the accountant.'],
        'ai_credits' => ['AI credits', 'Credit packs, rates, the ledger and manual adjustments.'],
        'coupons' => ['Coupons', 'Discount coupons for subscriptions.'],
        'email_templates' => ['Email templates', 'The wording of automatic emails.'],
        'push' => ['Push notifications', 'Broadcasts to karigars and the AI draft helper.'],
        'api_hits' => ['API hits', 'How often each API is called and loop alerts.'],
        'security' => ['Security', 'Unsafe uploads, OTP blocks and rate limits.'],
        'settings' => ['Settings', 'App-wide switches, website details, billing and mobile app settings.'],
        'admins' => ['Admin team & roles', 'Add admins, change their roles, reset their passwords, and edit the roles themselves.'],
    ];

    /**
     * The URL segment after /admin => section. Keep in step with routes/web.php.
     *
     * @var array<string, string>
     */
    private const PATHS = [
        'overview' => 'overview',
        'reports' => 'reports',
        'city-growth' => 'reports',
        'employers' => 'directory',
        'karigars' => 'directory',
        'users' => 'users',
        'jobs' => 'jobs',
        'escrows' => 'escrows',
        'kyc' => 'kyc',
        'verification-calls' => 'verification_calls',
        'categories' => 'categories',
        'plans' => 'plans',
        'subscriptions' => 'billing',
        'transactions' => 'billing',
        'tax' => 'billing',
        'ai-credits' => 'ai_credits',
        'coupons' => 'coupons',
        'email-templates' => 'email_templates',
        'push-notifications' => 'push',
        'api-hits' => 'api_hits',
        'security' => 'security',
        'settings' => 'settings',
        'team' => 'admins',
        'roles' => 'admins',
    ];

    /**
     * The section a request path belongs to ("admin/users/5" → "users"), or null.
     */
    public static function sectionFor(string $path): ?string
    {
        $segment = explode('/', trim($path, '/'))[1] ?? null;

        return $segment === null ? null : (self::PATHS[$segment] ?? null);
    }

    /**
     * The level a request needs: any read is "view", anything else is "manage".
     */
    public static function levelFor(string $method): string
    {
        return in_array(strtoupper($method), ['GET', 'HEAD'], true) ? self::VIEW : self::MANAGE;
    }

    public static function rank(string $level): int
    {
        return match ($level) {
            self::MANAGE => 2,
            self::VIEW => 1,
            default => 0,
        };
    }

    public static function isLevel(mixed $level): bool
    {
        return in_array($level, [self::VIEW, self::MANAGE], true);
    }

    /**
     * Keep only known sections with a real level. "none" and anything unknown
     * are dropped, so a stored map never carries empty or made-up keys.
     *
     * @param  array<string, mixed>  $map
     * @return array<string, string>
     */
    public static function clean(array $map): array
    {
        $clean = [];

        foreach ($map as $section => $level) {
            if (array_key_exists($section, self::SECTIONS) && self::isLevel($level)) {
                $clean[$section] = $level;
            }
        }

        return $clean;
    }

    /**
     * Every section set to one level, for the super admin and for display.
     *
     * @return array<string, string>
     */
    public static function everything(string $level = self::MANAGE): array
    {
        return array_fill_keys(array_keys(self::SECTIONS), $level);
    }
}
