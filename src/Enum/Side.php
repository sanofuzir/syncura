<?php

declare(strict_types=1);

namespace App\Enum;

/** The two sides of SynCura. What belongs to one side is never shown in the other. */
enum Side: string
{
    case Soulmate = 'soulmate';
    case Orbit = 'orbit';

    /** A name, so not translated. */
    public function label(): string
    {
        return match ($this) {
            self::Soulmate => 'Soulmate',
            self::Orbit => 'Orbit',
        };
    }

    public function purpose(): string
    {
        return match ($this) {
            self::Soulmate => 'Find a partner',
            self::Orbit => 'Find friends',
        };
    }
}
