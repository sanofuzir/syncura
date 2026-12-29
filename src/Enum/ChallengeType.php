<?php

declare(strict_types=1);

namespace App\Enum;

enum ChallengeType: string
{
    /** Something to think or talk about. */
    case Truth = 'truth';
    /** Something to do. */
    case Dare = 'dare';

    public function label(): string
    {
        return match ($this) {
            self::Truth => 'Truth',
            self::Dare => 'Dare',
        };
    }
}
