<?php

declare(strict_types=1);

namespace App\Matching;

/** Every number of the matching in one place. The three parts of the score add up to 100. */
final class MatchingRules
{
    /** The lowest score of a match. */
    public const MINIMUM_SCORE = 40;

    public const GOAL = 40;
    public const PREFERENCES = 40;
    public const INTERESTS = 20;

    /** What a wish counts when the first choice, the first or the second alternative fits. */
    public const CHOICES = [1.0, 0.6, 0.3];
    /** No wishes: this part of their points. */
    public const NO_PREFERENCES = 0.5;
    /** This many shared interests give all the points, fewer give a part. */
    public const ENOUGH_INTERESTS = 3;

    private function __construct()
    {
    }
}
