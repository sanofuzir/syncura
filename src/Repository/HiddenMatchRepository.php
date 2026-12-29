<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\City;
use App\Entity\HiddenMatch;
use App\Entity\PastPair;
use App\Entity\User;
use App\Enum\MatchStatus;
use App\Enum\Side;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
