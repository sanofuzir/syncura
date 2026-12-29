<?php

declare(strict_types=1);

namespace App\Enum;

/** What somebody did with a challenge. Only that person ever sees it. */
enum ChallengeAnswer: string
{
    case Done = 'done';
    case Skipped = 'skipped';
    /** They took another one instead. */
    case Replaced = 'replaced';
}
