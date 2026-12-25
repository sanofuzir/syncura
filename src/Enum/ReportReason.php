<?php

declare(strict_types=1);

namespace App\Enum;

enum ReportReason: string
{
    case Harassment = 'harassment';
    case FeltUnsafe = 'felt_unsafe';
    case FakeIdentity = 'fake_identity';
    case Under18 = 'under_18';
    case Scam = 'scam';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Harassment => 'Harassment',
            self::FeltUnsafe => 'I felt unsafe',
            self::FakeIdentity => 'Fake identity',
            self::Under18 => 'Somebody is under 18',
            self::Scam => 'Scam or asked for money',
            self::Other => 'Something else',
        };
    }

    /** The reported person isn't matched any more until an admin has looked. */
    public function pausesAtOnce(): bool
    {
        return \in_array($this, [self::Under18, self::FeltUnsafe], true);
    }
}
