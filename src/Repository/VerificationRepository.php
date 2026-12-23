<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\Verification;
use App\Enum\VerificationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Verification> */
class VerificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Verification::class);
    }

    public function findLatest(User $user): ?Verification
    {
        return $this->findOneBy(['user' => $user], ['id' => 'DESC']);
    }

    /** @return list<Verification> the rejected tries that count, newest first */
    public function findRejected(User $user): array
    {
        return $this->findBy(['user' => $user, 'status' => VerificationStatus::Rejected, 'counts' => true], ['id' => 'DESC']);
    }
}
