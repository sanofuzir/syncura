<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Event;
use App\Entity\EventAnswer;
use App\Entity\User;
use App\Enum\EventStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<EventAnswer> */
class EventAnswerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EventAnswer::class);
    }

    public function findOneFor(User $user, Event $event): ?EventAnswer
    {
        return $this->findOneBy(['user' => $user, 'event' => $event]);
    }

    public function isGoing(User $user, Event $event): bool
    {
        return $this->findOneFor($user, $event)?->isGoing() ?? false;
    }

    /** @return list<EventAnswer> */
    public function findGoingTo(Event $event): array
    {
        return $this->findBy(['event' => $event, 'going' => true], ['id' => 'ASC']);
    }

    /**
     * Answers of these people to events that aren't over yet.
     *
     * @param array<User> $users
     *
     * @return list<EventAnswer>
     */
    public function findComingOf(array $users, \DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('a')->join('a.event', 'e')->addSelect('e')
            ->where('a.user IN (:users)')->andWhere('e.endsAt > :now')->andWhere('e.status = :published')
            ->setParameter('users', $users)->setParameter('now', $now)->setParameter('published', EventStatus::Published)
            ->orderBy('e.startsAt')->addOrderBy('a.id')->getQuery()->getResult();
    }

    /** @return list<EventAnswer> people who are going, weren't reminded yet, and whose event starts between now and $until */
    public function findToRemind(\DateTimeImmutable $now, \DateTimeImmutable $until): array
    {
        return $this->createQueryBuilder('a')->join('a.event', 'e')->addSelect('e')
            ->where('a.going = true')->andWhere('a.remindedAt IS NULL')
            ->andWhere('e.status = :published')->andWhere('e.startsAt > :now')->andWhere('e.startsAt <= :until')
            ->setParameter('published', EventStatus::Published)->setParameter('now', $now)->setParameter('until', $until)
            ->orderBy('a.id')->getQuery()->getResult();
    }
}
