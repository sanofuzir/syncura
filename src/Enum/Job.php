<?php

declare(strict_types=1);

namespace App\Enum;

/** The work of every night that must not be missed (App\Entity\JobRun). */
enum Job: string
{
    case Matching = 'matching';
    case Cleaning = 'cleaning';

    public function label(): string
    {
        return match ($this) {
            self::Matching => 'Matching',
            self::Cleaning => 'Clean-up of old data',
        };
    }
}
