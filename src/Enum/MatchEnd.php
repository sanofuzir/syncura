<?php

declare(strict_types=1);

namespace App\Enum;

/** Why a match ended without a confirmation. Only for admins. */
enum MatchEnd: string
{
    case Unavailable = 'unavailable';
    case NoLongerFits = 'no_longer_fits';
    case Blocked = 'blocked';
    case TooOld = 'too_old';
    case TooManyTries = 'too_many_tries';

    public function label(): string
    {
        return match ($this) {
            self::Unavailable => 'Somebody isn’t available any more',
            self::NoLongerFits => 'They don’t fit any more',
            self::Blocked => 'One blocked the other',
            self::TooManyTries => 'Not confirmed after 3 events',
            self::TooOld => 'Not confirmed in 90 days',
        };
    }
}
