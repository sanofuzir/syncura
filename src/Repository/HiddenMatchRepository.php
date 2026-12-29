<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\City;
use App\Entity\HiddenMatch;
use App\Entity\PastPair;
use App\Entity\User;
use App\Entity\UserBlock;
use App\Enum\MatchStatus;
use App\Enum\Side;
use App\Enum\UserStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<HiddenMatch> */
class HiddenMatchRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HiddenMatch::class);
    }

    /** @return list<HiddenMatch> */
    public function findActiveIn(City $city, Side $side): array
    {
        return $this->findBy(['city' => $city, 'side' => $side, 'status' => MatchStatus::active()], ['id' => 'ASC']);
    }

    /** @return list<HiddenMatch> on all sides */
    public function findActiveOf(User $user): array
    {
        return $this->createQueryBuilder('m')
            ->where('m.first = :user OR m.second = :user')->andWhere('m.status IN (:active)')
            ->setParameter('user', $user)->setParameter('active', MatchStatus::active())
            ->orderBy('m.id')->getQuery()->getResult();
    }

    /** @return list<HiddenMatch> the newest first */
    public function findConfirmedOf(User $user): array
    {
        return $this->createQueryBuilder('m')
            ->where('m.first = :user OR m.second = :user')->andWhere('m.status = :confirmed')
            ->setParameter('user', $user)->setParameter('confirmed', MatchStatus::Confirmed)
            ->orderBy('m.closedAt', \SortDirection::Descending)->addOrderBy('m.id', \SortDirection::Descending)->getQuery()->getResult();
    }

    /** @return list<HiddenMatch> confirmed between these two moments */
    public function findForChallenges(\DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        return $this->forChallenges(null)->andWhere('m.closedAt > :from')->andWhere('m.closedAt <= :until')
            ->setParameter('from', $from)->setParameter('until', $until)->getQuery()->getResult();
    }

    /** Only confirmed ones, never a hidden one, and not when one of the two blocked the other or is blocked by an admin. */
    public function forChallenges(?Side $side): QueryBuilder
    {
        $query = $this->createQueryBuilder('m')->join('m.first', 'a')->join('m.second', 'b')
            ->where('m.status = :confirmed')->andWhere('a.status = :active')->andWhere('b.status = :active')
            ->andWhere('NOT EXISTS (SELECT x.id FROM '.UserBlock::class.' x WHERE (x.blocker = a AND x.blocked = b) OR (x.blocker = b AND x.blocked = a))')
            ->setParameter('confirmed', MatchStatus::Confirmed)->setParameter('active', UserStatus::Active)
            ->orderBy('m.id');
        if ($side) {
            $query->andWhere('m.side = :side')->setParameter('side', $side);
        }

        return $query;
    }

    /**
     * Everybody who already has an active match on this side, in any city.
     *
     * @return array<int, true> by user id
     */
    public function findTaken(Side $side): array
    {
        $taken = [];
        foreach ($this->createQueryBuilder('m')->select('IDENTITY(m.first) a, IDENTITY(m.second) b')
            ->where('m.side = :side')->andWhere('m.status IN (:active)')
            ->setParameter('side', $side)->setParameter('active', MatchStatus::active())
            ->getQuery()->getArrayResult() as $row) {
            $taken[(int) $row['a']] = $taken[(int) $row['b']] = true;
        }

        return $taken;
    }

    /**
     * Pairs that can't be matched on this side, because they already were.
     *
     * @param list<User> $users
     *
     * @return array<string, true> by pairKey()
     */
    public function findUsedPairs(Side $side, array $users): array
    {
        $used = [];
        foreach ([HiddenMatch::class, PastPair::class] as $entity) {
            foreach ($this->getEntityManager()->createQueryBuilder()->select('IDENTITY(m.first) a, IDENTITY(m.second) b')->from($entity, 'm')
                ->where('m.side = :side')->andWhere('m.first IN (:users)')->andWhere('m.second IN (:users)')
                ->setParameter('side', $side)->setParameter('users', $users)
                ->getQuery()->getArrayResult() as $row) {
                $used[self::pairKey((int) $row['a'], (int) $row['b'])] = true;
            }
        }

        return $used;
    }

    public static function pairKey(int $a, int $b): string
    {
        return min($a, $b).'-'.max($a, $b);
    }
}
