<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\City;
use App\Entity\Event;
use App\Enum\EventStatus;
use App\Enum\Side;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Event> */
class EventRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Event::class);
    }

    /** @return list<Event> over for up to 9 days (the question is closed after that), and nobody was asked yet */
    public function findNotAsked(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('e')
            ->where('e.status = :published')->andWhere('e.askedAt IS NULL')->andWhere('e.endsAt <= :now')->andWhere('e.endsAt > :old')
            ->setParameter('published', EventStatus::Published)->setParameter('now', $now)->setParameter('old', $now->modify('-9 days'))
            ->orderBy('e.id')->getQuery()->getResult();
    }

    /** @return list<Event> published ones that aren't over yet and start before $until */
    public function findForChallenges(\DateTimeImmutable $now, \DateTimeImmutable $until): array
    {
        return $this->forChallenges($now, null, false)->andWhere('e.startsAt <= :until')->setParameter('until', $until)->getQuery()->getResult();
    }

    /** @param Side|null $side only events for this side or for both */
    public function forChallenges(\DateTimeImmutable $now, ?Side $side, bool $notStarted): QueryBuilder
    {
        $query = $this->createQueryBuilder('e')
            ->where('e.status = :published')->andWhere($notStarted ? 'e.startsAt > :now' : 'e.endsAt > :now')
            ->setParameter('published', EventStatus::Published)->setParameter('now', $now)
            ->orderBy('e.startsAt')->addOrderBy('e.id');
        if ($side) {
            $query->andWhere('e.side IS NULL OR e.side = :side')->setParameter('side', $side);
        }

        return $query;
    }

    /**
     * Published events that start after $from, the earliest first.
     *
     * @param list<Side> $sides
     *
     * @return list<Event>
     */
    public function findComing(City $city, array $sides, \DateTimeImmutable $from, ?\DateTimeImmutable $until = null): array
    {
        $query = $this->createQueryBuilder('e')
            ->join('e.venue', 'v')->addSelect('v')
            ->where('v.city = :city')->andWhere('e.status = :published')->andWhere('e.startsAt > :from')
            ->andWhere('e.side IS NULL OR e.side IN (:sides)')
            ->setParameter('city', $city)->setParameter('published', EventStatus::Published)->setParameter('from', $from)
            ->setParameter('sides', array_column($sides, 'value'))
            ->orderBy('e.startsAt')->addOrderBy('e.id');
        if ($until) {
            $query->andWhere('e.startsAt <= :until')->setParameter('until', $until);
        }

        return $query->getQuery()->getResult();
    }
}
