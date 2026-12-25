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
}
