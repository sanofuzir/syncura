<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserBlock;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<UserBlock> */
class UserBlockRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserBlock::class);
    }

    public function hasBlocked(User $blocker, User $blocked): bool
    {
        return 0 < $this->count(['blocker' => $blocker, 'blocked' => $blocked]);
    }

    /**
     * @param list<User> $users
     *
     * @return array<string, true> by HiddenMatchRepository::pairKey()
     */
    public function findPairs(array $users): array
    {
        $pairs = [];
        foreach ($this->createQueryBuilder('b')->select('IDENTITY(b.blocker) x, IDENTITY(b.blocked) y')
            ->where('b.blocker IN (:users)')->andWhere('b.blocked IN (:users)')->setParameter('users', $users)
            ->getQuery()->getArrayResult() as $row) {
            $pairs[HiddenMatchRepository::pairKey((int) $row['x'], (int) $row['y'])] = true;
        }

        return $pairs;
    }

    /**
     * Everybody who has blocked one of these people or was blocked by them.
     *
     * @param array<User> $users
     *
     * @return list<User>
     */
    public function findOthers(array $users): array
    {
        return $this->getEntityManager()
            ->createQuery('SELECT u FROM '.User::class.' u WHERE EXISTS (SELECT b.id FROM '.UserBlock::class.' b
                WHERE (b.blocker = u AND b.blocked IN (:users)) OR (b.blocked = u AND b.blocker IN (:users)))')
            ->setParameter('users', $users)->getResult();
    }
}
