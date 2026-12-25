<?php

declare(strict_types=1);

namespace App\Matching;

use App\Age\AgeRule;
use App\Availability\Availability;
use App\Entity\Interest;
use App\Entity\User;
use App\Enum\Side;
use App\Repository\ProfileRepository;
use App\Repository\SearchCriteriaRepository;
use App\Repository\UserSideRepository;

final readonly class CandidateFactory
{
    public function __construct(
        private Availability $availability,
        private ProfileRepository $profiles,
        private SearchCriteriaRepository $criteria,
        private UserSideRepository $sides,
        private AgeRule $ageRule,
    ) {
    }

    /** @return Candidate|null null when the user isn't available on this side right now */
    public function create(User $user, Side $side): ?Candidate
    {
        if (!$this->availability->isAvailable($user, $side)) {
            return null;
        }
        $profile = $this->profiles->findOneFor($user);
        $criteria = $this->criteria->findOneFor($user, $side);
        $since = $this->sides->findOneFor($user, $side)?->getAvailableSince();
        \assert(null !== $profile && null !== $criteria && null !== $since); // isAvailable() checked them

        return new Candidate(
            $user,
            $side,
            (int) $profile->getCity()?->getId(),
            $this->ageRule->getAge($user->getDateOfBirth()),
            $profile->getGender(),
            $profile->getLanguages(),
            array_values($profile->getInterests()->map(static fn (Interest $interest): int => (int) $interest->getId())->toArray()),
            $criteria,
            $since,
        );
    }
}
