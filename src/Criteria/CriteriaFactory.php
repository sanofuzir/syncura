<?php

declare(strict_types=1);

namespace App\Criteria;

use App\Age\AgeRule;
use App\Entity\SearchCriteria;
use App\Entity\User;
use App\Enum\Side;

/** New criteria start with the user's own age minus 5 to plus 5. */
final readonly class CriteriaFactory
{
    private const YEARS = 5;

    public function __construct(private AgeRule $ageRule)
    {
    }

    public function create(User $user, Side $side): SearchCriteria
    {
        $age = $this->ageRule->getAge($user->getDateOfBirth());
        $limit = static fn (int $value): int => max(AgeRule::MINIMUM, min(SearchCriteria::MAX_AGE, $value));

        return new SearchCriteria($user, $side, $limit($age - self::YEARS), $limit($age + self::YEARS));
    }
}
