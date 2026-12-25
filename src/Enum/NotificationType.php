<?php

declare(strict_types=1);

namespace App\Enum;

enum NotificationType: string
{
    case Suggestion = 'suggestion';
    case Reminder = 'reminder';
    /** Another time or place. */
    case Changed = 'changed';
    case Cancelled = 'cancelled';
    /** "Did you meet someone?" */
    case Question = 'question';
    case Confirmed = 'confirmed';

    /** The others are only in the app. */
    public function hasEmail(): bool
    {
        return !\in_array($this, [self::Question, self::Confirmed], true);
    }
}
