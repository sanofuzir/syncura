<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * The only texts a suggestion can have. Fixed, the same for both sides, and never about a person: at most one interest,
 * and only when enough people share it (App\Notification\HintChooser).
 */
enum Hint: string
{
    case GoodForYou = 'good_for_you';
    case Evening = 'evening';
    case SharedInterest = 'shared_interest';

    public function text(): string
    {
        return match ($this) {
            self::GoodForYou => 'This event could be a good one for you.',
            self::Evening => 'An evening worth going to.',
            self::SharedInterest => 'Someone who also likes {interest} may be there.',
        };
    }
}
