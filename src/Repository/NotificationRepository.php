<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Notification;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Notification> */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    /** @return list<Notification> the newest first */
    public function findFor(User $user, int $limit = 100): array
    {
        return $this->createQueryBuilder('n')
            ->join('n.event', 'e')->addSelect('e')->join('e.venue', 'v')->addSelect('v')->leftJoin('n.interest', 'i')->addSelect('i')
            ->where('n.user = :user')->setParameter('user', $user)
            ->orderBy('n.createdAt', \SortDirection::Descending)->addOrderBy('n.id', \SortDirection::Descending)
            ->setMaxResults($limit)->getQuery()->getResult();
    }

    public function countUnread(User $user): int
    {
        return $this->count(['user' => $user, 'readAt' => null]);
    }

    /** The ones already loaded keep their old state, so the page can still show which are new. */
    public function markRead(User $user, \DateTimeImmutable $now): void
    {
        $this->getEntityManager()->createQuery('UPDATE '.Notification::class.' n SET n.readAt = :now WHERE n.user = :user AND n.readAt IS NULL')
            ->execute(['now' => $now, 'user' => $user]);
    }

    public function deleteBefore(\DateTimeImmutable $time): void
    {
        $this->getEntityManager()->createQuery('DELETE FROM '.Notification::class.' n WHERE n.createdAt < :time')->execute(['time' => $time]);
    }
}
