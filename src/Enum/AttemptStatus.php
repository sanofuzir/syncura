<?php

declare(strict_types=1);

namespace App\Enum;

/** How one suggested event goes. Only for the app and admins, never for users. */
enum AttemptStatus: string
{
    /** Chosen, but nobody has been told yet. */
    case Planned = 'planned';
    /** Both people got the suggestion. */
    case Open = 'open';
    /** Both went; they can still confirm it. */
    case Met = 'met';
    case Confirmed = 'confirmed';
    case NotConfirmed = 'not_confirmed';
    case Declined = 'declined';
    case NoAnswer = 'no_answer';
    case Cancelled = 'cancelled';
    /** The match ended, or the event didn't fit any more before it was sent. */
    case Stopped = 'stopped';

    /** @return list<self> a match has at most one of these */
    public static function open(): array
    {
        return [self::Planned, self::Open, self::Met];
    }

    /** @return list<self> it ended because somebody said no, or didn't answer in time */
    public static function unanswered(): array
    {
        return [self::Declined, self::NoAnswer];
    }

    public function isOpen(): bool
    {
        return \in_array($this, self::open(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Planned',
            self::Open => 'Suggested',
            self::Met => 'Both went',
            self::Confirmed => 'Confirmed',
            self::NotConfirmed => 'Not confirmed',
            self::Declined => 'Somebody said no',
            self::NoAnswer => 'No answer in time',
            self::Cancelled => 'Event cancelled',
            self::Stopped => 'Stopped',
        };
    }
}
