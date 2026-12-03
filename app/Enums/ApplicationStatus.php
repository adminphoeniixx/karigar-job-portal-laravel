<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Accepted => 'Accepted',
            self::Rejected => 'Rejected',
            self::Withdrawn => 'Withdrawn',
        };
    }

    /**
     * What the karigar is shown: never "Rejected" (3 Dec 2026 QA). The
     * employer screens keep label().
     */
    public function workerLabel(): string
    {
        return match ($this) {
            self::Pending => 'Applied',
            self::Accepted => 'Selected',
            self::Rejected => 'Not selected',
            self::Withdrawn => 'Withdrawn',
        };
    }
}
