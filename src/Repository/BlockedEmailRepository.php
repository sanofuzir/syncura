<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BlockedEmail;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<BlockedEmail> */
class BlockedEmailRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BlockedEmail::class);
    }

    public function deleteOver(\DateTimeImmutable $now): void
    {
        $this->getEntityManager()->createQuery('DELETE FROM '.BlockedEmail::class.' b WHERE b.until <= :now')->execute(['now' => $now]);
    }
}
