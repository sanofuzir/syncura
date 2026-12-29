<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Challenge;
use App\Entity\ChallengeSuggestion;
use App\Entity\Event;
use App\Entity\User;
use App\Enum\ChallengeAnswer;
use App\Enum\ChallengeStage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ChallengeSuggestion> */
class ChallengeSuggestionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChallengeSuggestion::class);
    }

    /** @return list<ChallengeSuggestion> without the ones they swapped for another; the oldest first */
    public function findFor(User $user): array
    {
        return $this->createQueryBuilder('s')->join('s.challenge', 'c')->addSelect('c')->join('s.event', 'e')->addSelect('e')
            ->where('s.user = :user')->andWhere('s.answer IS NULL OR s.answer != :replaced')
            ->setParameter('user', $user)->setParameter('replaced', ChallengeAnswer::Replaced)
            ->orderBy('s.id')->getQuery()->getResult();
    }

    public function countDone(User $user): int
    {
        return $this->count(['user' => $user, 'answer' => ChallengeAnswer::Done]);
    }

    /** @return array<int, true> ids of the users who already got one for this stage of the event */
    public function findUserIds(Event $event, ChallengeStage $stage): array
    {
        return array_fill_keys($this->createQueryBuilder('s')->select('DISTINCT IDENTITY(s.user)')
            ->where('s.event = :event')->andWhere('s.stage = :stage')->setParameter('event', $event)->setParameter('stage', $stage)
            ->getQuery()->getSingleColumnResult(), true);
    }

    public function hasHad(User $user, Challenge $challenge): bool
    {
        return 0 < $this->count(['user' => $user, 'challenge' => $challenge]);
    }
}
