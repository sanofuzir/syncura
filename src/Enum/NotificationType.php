<?php

declare(strict_types=1);

namespace App\Enum;

enum NotificationType: string
{
    case Suggestion = 'suggestion';
    case Cancelled = 'cancelled';
}
