<?php

declare(strict_types=1);

namespace App\Matching;

use App\Entity\SearchCriteria;
use App\Entity\User;
use App\Enum\Gender;
use App\Enum\Side;

/** Somebody who is available on one side, with everything the matching compares. */
final readonly class Candidate
{
    /**
     * @param list<string> $languages
     * @param list<int>    $interests ids
     */
    public function __construct(
        public User $user,
        public Side $side,
        public int $cityId,
        public int $age,
        public ?Gender $gender,
        public array $languages,
        public array $interests,
        public SearchCriteria $criteria,
        public \DateTimeImmutable $waitingSince,
    ) {
    }

    /** Whether a wish ("interest:ID" or a value of Answer) is true for this person. */
    public function has(string $wish): bool
    {
        return \in_array($wish, $this->criteria->getAnswers(), true)
            || (str_starts_with($wish, 'interest:') && \in_array((int) substr($wish, 9), $this->interests, true));
    }
}
