<?php

declare(strict_types=1);

namespace App\Enum;

enum MatchStatus: string
{
    case Found = 'found';
    case EventSuggested = 'event_suggested';
    /** Both went to the event. */
    case Met = 'met';
    /** Both said they want to see each other again. */
    case Confirmed = 'confirmed';
    case Ended = 'ended';

    /** @return list<self> a person has at most one of these on each side */
    public static function active(): array
    {
        return [self::Found, self::EventSuggested, self::Met];
    }

    public function isActive(): bool
    {
        return \in_array($this, self::active(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Found => 'Found',
            self::EventSuggested => 'Event suggested',
            self::Met => 'Both went',
            self::Confirmed => 'Confirmed',
            self::Ended => 'Ended',
        };
    }
}
