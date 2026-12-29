<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Attempt;
use App\Entity\Event;
use App\Entity\HiddenMatch;
use App\Entity\User;
use App\Enum\AttemptStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Attempt> */
class AttemptRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Attempt::class);
    }

    /** @return list<Attempt> the oldest first */
    public function findOf(HiddenMatch $match): array
    {
        return $this->findBy(['match' => $match], ['sendAt' => 'ASC', 'id' => 'ASC']);
    }

    /** Where these two met. */
    public function findConfirmedEvent(HiddenMatch $match): ?Event
    {
        return $this->findOneBy(['match' => $match, 'status' => AttemptStatus::Confirmed])?->getEvent();
    }

    public function findOpenOf(HiddenMatch $match): ?Attempt
    {
        return $this->findOneBy(['match' => $match, 'status' => AttemptStatus::open()]);
    }

    /** @return list<Attempt> planned ones whose time has come */
    public function findDue(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.status = :planned')->andWhere('a.sendAt <= :now')
            ->setParameter('planned', AttemptStatus::Planned)->setParameter('now', $now)
            ->orderBy('a.id')->getQuery()->getResult();
    }

    /** @return list<Attempt> open or finished */
    public function findSentTo(User $user, Event $event): array
    {
        return $this->createQueryBuilder('a')->join('a.match', 'm')->addSelect('m')
            ->where('a.event = :event')->andWhere('a.sentAt IS NOT NULL')->andWhere('m.first = :user OR m.second = :user')
            ->setParameter('event', $event)->setParameter('user', $user)
            ->orderBy('a.id')->getQuery()->getResult();
    }

    /** @return list<Attempt> sent, and the event starts before this moment */
    public function findOpenStartingBefore(\DateTimeImmutable $time): array
    {
        return $this->createQueryBuilder('a')->join('a.event', 'e')->addSelect('e')
            ->where('a.status = :open')->andWhere('e.startsAt <= :time')
            ->setParameter('open', AttemptStatus::Open)->setParameter('time', $time)
            ->orderBy('a.id')->getQuery()->getResult();
    }

    /** @return list<Attempt> sent, and the event is over */
    public function findOpenEndedBefore(\DateTimeImmutable $time): array
    {
        return $this->createQueryBuilder('a')->join('a.event', 'e')->addSelect('e')
            ->where('a.status = :open')->andWhere('e.endsAt <= :time')
            ->setParameter('open', AttemptStatus::Open)->setParameter('time', $time)
            ->orderBy('a.id')->getQuery()->getResult();
    }

    /** @return list<Attempt> ended by an answer or without one, the event isn't over, and nobody was told yet */
    public function findUntold(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('a')->join('a.event', 'e')->addSelect('e')
            ->where('a.status IN (:ended)')->andWhere('a.sentAt IS NOT NULL')->andWhere('a.fellThroughAt IS NULL')->andWhere('e.endsAt > :now')
            ->setParameter('ended', AttemptStatus::unanswered())->setParameter('now', $now)
            ->orderBy('a.id')->getQuery()->getResult();
    }

    /** Whether another match of this person goes on at the same event. */
    public function hasOtherOpen(User $user, Attempt $attempt): bool
    {
        return [] !== $this->createQueryBuilder('a')->select('a.id')->join('a.match', 'm')
            ->where('a.event = :event')->andWhere('a.id != :id')->andWhere('a.status IN (:open)')->andWhere('m.first = :user OR m.second = :user')
            ->setParameter('event', $attempt->getEvent())->setParameter('id', $attempt->getId())->setParameter('open', AttemptStatus::open())->setParameter('user', $user)
            ->setMaxResults(1)->getQuery()->getScalarResult();
    }

    /** @return list<Attempt> planned or sent */
    public function findOpenFor(Event $event): array
    {
        return $this->findBy(['event' => $event, 'status' => AttemptStatus::open()], ['id' => 'ASC']);
    }

    /**
     * Events one of these people was already told about, or will be, in any match. Another suggestion for the same
     * event would make them wonder.
     *
     * @param array<User> $users
     *
     * @return list<int>
     */
    public function findSuggestedEventIds(array $users): array
    {
        return array_map(intval(...), $this->createQueryBuilder('a')->select('DISTINCT IDENTITY(a.event)')
            ->join('a.match', 'm')
            ->where('m.first IN (:users) OR m.second IN (:users)')
            ->andWhere('a.sentAt IS NOT NULL OR a.status = :planned')
            ->setParameter('users', $users)->setParameter('planned', AttemptStatus::Planned)
            ->getQuery()->getSingleColumnResult());
    }
}
