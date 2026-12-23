<?php

declare(strict_types=1);

namespace App\Enum;

/** Only for matching in Soulmate. Never shown in Orbit. */
enum Gender: string
{
    case Woman = 'woman';
    case Man = 'man';
    case NonBinary = 'non_binary';

    public function label(): string
    {
        return match ($this) {
            self::Woman => 'Woman',
            self::Man => 'Man',
            self::NonBinary => 'Non-binary',
        };
    }
}
