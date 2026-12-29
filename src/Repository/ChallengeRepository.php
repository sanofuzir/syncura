<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Challenge;
use App\Entity\ChallengeSuggestion;
use App\Entity\User;
use App\Enum\ChallengeStage;
use App\Enum\Side;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Challenge> */
class ChallengeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Challenge::class);
    }

    /**
     * Active ones that none of these people has had, the hardest first.
     *
     * @param list<User> $users
     * @param list<Side> $sides
     *
     * @return list<Challenge>
     */
    public function findNew(array $users, ChallengeStage $stage, array $sides, int $maxDifficulty): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.active = true')->andWhere('c.stage = :stage')->andWhere('c.difficulty <= :difficulty')
            ->andWhere('c.side IS NULL OR c.side IN (:sides)')
            ->andWhere('NOT EXISTS (SELECT s.id FROM '.ChallengeSuggestion::class.' s WHERE s.challenge = c AND s.user IN (:users))')
            ->setParameter('stage', $stage)->setParameter('difficulty', $maxDifficulty)
            ->setParameter('sides', array_column($sides, 'value'))->setParameter('users', $users)
            ->orderBy('c.difficulty', \SortDirection::Descending)->addOrderBy('c.id')->getQuery()->getResult();
    }
}
