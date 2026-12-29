<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Interest;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Interest> */
class InterestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Interest::class);
    }

    /** @return list<Interest> by name in this language */
    public function findActive(string $locale): array
    {
        $interests = $this->findBy(['active' => true]);
        $collator = new \Collator($locale);
        usort($interests, static fn (Interest $a, Interest $b): int => (int) $collator->compare($a->getNameIn($locale), $b->getNameIn($locale)));

        return $interests;
    }
}
