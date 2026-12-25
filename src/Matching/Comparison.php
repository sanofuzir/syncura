<?php

declare(strict_types=1);

namespace App\Matching;

/** How two people fit. Only for the matching, admins and tests: users never see any of it. */
final readonly class Comparison
{
    /**
     * @param int          $score   0 to 100
     * @param list<string> $reasons why they don't fit, or how the score is made
     */
    public function __construct(public bool $fits, public int $score, public array $reasons)
    {
    }

    public function isMatch(): bool
    {
        return $this->fits && $this->score >= MatchingRules::MINIMUM_SCORE;
    }
}
