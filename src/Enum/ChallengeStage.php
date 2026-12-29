<?php

declare(strict_types=1);

namespace App\Enum;

/** How far people are in getting to know each other. Numbers, so the admin list sorts in this order. */
enum ChallengeStage: int
{
    case BeforeEvent = 1;
    case AtEvent = 2;
    /** The only stage that has to do with a match, and only with a confirmed one. */
    case AfterMatch = 3;

    public function label(): string
    {
        return match ($this) {
            self::BeforeEvent => 'Before the event',
            self::AtEvent => 'At the event',
            self::AfterMatch => 'After a confirmed match',
        };
    }
}
