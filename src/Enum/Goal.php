<?php

declare(strict_types=1);

namespace App\Enum;

/** The one main goal of a search. Different goals lower the score but don't rule out a match. */
enum Goal: string
{
    case LongTerm = 'long_term';
    case Dating = 'dating';
    /** Fits both others. */
    case Open = 'open';

    case Sport = 'sport';
    case Culture = 'culture';
    case GoingOut = 'going_out';
    case NewInTown = 'new_in_town';

    /** @return list<self> */
    public static function for(Side $side): array
    {
        return match ($side) {
            Side::Soulmate => [self::LongTerm, self::Dating, self::Open],
            Side::Orbit => [self::Sport, self::Culture, self::GoingOut, self::NewInTown],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::LongTerm => 'A long-term relationship',
            self::Dating => 'Dating',
            self::Open => 'Open to either',
            self::Sport => 'Friends for sport',
            self::Culture => 'Friends for culture',
            self::GoingOut => 'Friends to go out with',
            self::NewInTown => 'Meeting people, I’m new in town',
        };
    }
}
