<?php

declare(strict_types=1);

namespace App\Enum;

enum VerificationStatus: string
{
    /** Never stored: the user has no verification yet. */
    case NotStarted = 'not_started';
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::NotStarted => 'Not started',
            self::Pending => 'In progress',
            self::Verified => 'Verified',
            self::Rejected => 'Not verified',
            self::Expired => 'Expired',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Verified => 'success',
            self::Rejected, self::Expired => 'danger',
            default => 'secondary',
        };
    }
}
