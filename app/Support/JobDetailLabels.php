<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Labels for the job details (English, reach, fee purpose, documents, days,
 * urgency), and the value + label lists the job form and the employer app
 * build their choices from. Job type and minimum education left the job post
 * on 2026-11-22.
 */
final class JobDetailLabels
{
    /** Basic / Good / Fluent; the old "none" reads as Basic. */
    public static function english(?string $level): ?string
    {
        return match ($level) {
            'basic', 'none' => __('Basic'),
            'good' => __('Good'),
            'fluent' => __('Fluent'),
            default => null,
        };
    }

    /**
     * "Karigars within 15 km", "Karigars from anywhere in Jaipur".
     */
    public static function reach(?string $reach, ?int $km = null, ?string $city = null): ?string
    {
        return match ($reach) {
            'nearby' => __('Karigars within :km km', ['km' => $km ?? ReferenceData::NEARBY_KM]),
            'city' => filled($city) ? __('Karigars from anywhere in :city', ['city' => $city]) : __('Karigars from anywhere in the city'),
            default => null,
        };
    }

    public static function feePurpose(?string $purpose): ?string
    {
        return match ($purpose) {
            'uniform' => __('Uniform / T-shirt / bag'),
            'tools' => __('Tools / kit'),
            'security_deposit' => __('Security deposit'),
            'training' => __('Training fee'),
            'exam' => __('Exam fee'),
            'documentation' => __('Documentation'),
            'other' => __('Other'),
            default => null,
        };
    }

    /**
     * What a karigar must have: the usual ones by key, anything the employer
     * added in their own words as written.
     */
    public static function asset(string $asset): string
    {
        return match ($asset) {
            'aadhaar' => __('Aadhaar card'),
            'pan' => __('PAN card'),
            'bank_account' => __('Bank account'),
            'smartphone' => __('Smartphone'),
            'bike' => __('Bike'),
            'driving_licence' => __('Driving licence'),
            'own_tools' => __('Own tools'),
            'certificate' => __('ITI / training certificate'),
            default => $asset,
        };
    }

    /**
     * A "must have" item as stored: one of the usual ones by its key, even
     * when sent as its English label ("Aadhaar card" → aadhaar), anything
     * else as written.
     */
    public static function assetValue(string $item): string
    {
        $item = trim(preg_replace('/\s+/u', ' ', $item));

        foreach (ReferenceData::JOB_ASSETS as $key) {
            if (strcasecmp($item, $key) === 0 || strcasecmp($item, self::ASSET_NAMES[$key]) === 0) {
                return $key;
            }
        }

        return $item;
    }

    /** The usual "must have" items' English names, to recognise one sent as its name. */
    private const ASSET_NAMES = [
        'aadhaar' => 'Aadhaar card',
        'pan' => 'PAN card',
        'bank_account' => 'Bank account',
        'smartphone' => 'Smartphone',
        'bike' => 'Bike',
        'driving_licence' => 'Driving licence',
        'own_tools' => 'Own tools',
        'certificate' => 'ITI / training certificate',
    ];

    public static function feeReceiver(?string $receiver): ?string
    {
        return match ($receiver) {
            'employer' => __('Employer / Company'),
            'contractor' => __('Contractor / Agent'),
            'consultancy' => __('Consultancy'),
            'other' => __('Other'),
            default => null,
        };
    }

    /** When the karigar should join. "immediate" is the choice before 2026-12-01. */
    public static function urgency(?string $urgency): ?string
    {
        return match ($urgency) {
            'asap' => __('As soon as possible'),
            'soon' => __('Within 1–2 weeks'),
            'immediate' => __('Hiring immediately'),
            'can_wait' => __('No hurry, can wait'),
            default => null,
        };
    }

    public static function weekday(string $day): string
    {
        return match ($day) {
            'mon' => __('Mon'), 'tue' => __('Tue'), 'wed' => __('Wed'), 'thu' => __('Thu'),
            'fri' => __('Fri'), 'sat' => __('Sat'), 'sun' => __('Sun'),
            default => $day,
        };
    }

    /**
     * Days as people say them: "Every day", "Mon–Sat", "Mon, Wed, Fri".
     *
     * @param  list<string>|null  $days
     */
    public static function days(?array $days): ?string
    {
        $order = array_flip(ReferenceData::WEEKDAYS);
        $picked = collect($days ?? [])->filter(fn ($d) => isset($order[$d]))->unique()
            ->sortBy(fn ($d) => $order[$d])->values();

        if ($picked->isEmpty()) {
            return null;
        }

        if ($picked->count() === 7) {
            return __('Every day');
        }

        $indexes = $picked->map(fn ($d) => $order[$d]);
        $consecutive = $indexes->last() - $indexes->first() === $picked->count() - 1;

        if ($consecutive && $picked->count() >= 3) {
            return self::weekday($picked->first()).'–'.self::weekday($picked->last());
        }

        return $picked->map(fn ($d) => self::weekday($d))->join(', ');
    }

    /** "18–40 yrs", "18+ yrs", "Up to 40 yrs". */
    public static function age(?int $min, ?int $max): ?string
    {
        return match (true) {
            $min !== null && $max !== null => __(':min–:max yrs', ['min' => $min, 'max' => $max]),
            $min !== null => __(':min+ yrs', ['min' => $min]),
            $max !== null => __('Up to :max yrs', ['max' => $max]),
            default => null,
        };
    }

    /** "₹1,000 – ₹2,000 a month · Commission", or "Up to ₹2,000 a month" with no lower end. */
    public static function incentive(mixed $max, ?string $type, mixed $min = null): ?string
    {
        if ($max === null || (float) $max <= 0) {
            return null;
        }

        $rupees = fn (mixed $amount) => '₹'.number_format((float) $amount);

        $line = match (true) {
            $min === null || (float) $min <= 0 => __('Up to :amount a month', ['amount' => $rupees($max)]),
            (float) $min >= (float) $max => __(':amount a month', ['amount' => $rupees($max)]),
            default => __(':min – :max a month', ['min' => $rupees($min), 'max' => $rupees($max)]),
        };

        return filled($type) ? $line.' · '.trim((string) $type) : $line;
    }

    /** "11:00 AM – 4:00 PM". */
    public static function hours(?string $start, ?string $end): ?string
    {
        if (! $start || ! $end) {
            return null;
        }

        $time = fn (string $t) => Carbon::createFromFormat('H:i', $t)->format('g:i A');

        return $time($start).' – '.$time($end);
    }

    /**
     * Value + label lists for the job form and the app.
     *
     * @return array<string, list<array{value: string, label: string}>>
     */
    public static function options(): array
    {
        $list = fn (array $values, callable $label) => array_map(fn ($v) => ['value' => $v, 'label' => (string) $label($v)], $values);

        return [
            'english_levels' => $list(ReferenceData::ENGLISH_LEVELS, self::english(...)),
            'reach' => [
                ['value' => 'nearby', 'label' => (string) __('Nearby')],
                ['value' => 'city', 'label' => (string) __('From a city')],
            ],
            'worker_fee_purposes' => $list(ReferenceData::WORKER_FEE_PURPOSES, self::feePurpose(...)),
            'worker_fee_receivers' => $list(ReferenceData::WORKER_FEE_RECEIVERS, self::feeReceiver(...)),
            'assets' => $list(ReferenceData::JOB_ASSETS, self::asset(...)),
            'weekdays' => $list(ReferenceData::WEEKDAYS, self::weekday(...)),
            'hiring_urgencies' => $list(ReferenceData::JOINING_CHOICES, self::urgency(...)),
        ];
    }
}
