<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\SearchCriteria;
use App\Entity\User;
use App\Enum\Side;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<SearchCriteria> */
class SearchCriteriaRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SearchCriteria::class);
    }

    public function findOneFor(User $user, Side $side): ?SearchCriteria
    {
        return $this->findOneBy(['user' => $user, 'side' => $side]);
    }
}
