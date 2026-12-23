<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Consent;
use App\Entity\User;
use App\Enum\ConsentType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Consent> */
class ConsentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Consent::class);
    }

    /**
     * The consents that count now: not withdrawn and for the current version of the text.
     *
     * @return array<string, Consent> by type
     */
    public function findCurrent(User $user): array
    {
        $current = [];
        foreach ($this->findBy(['user' => $user, 'withdrawnAt' => null], ['givenAt' => 'ASC', 'id' => 'ASC']) as $consent) {
            if ($consent->getVersion() === $consent->getType()->currentVersion()) {
                $current[$consent->getType()->value] = $consent;
            }
        }

        return $current;
    }

    /** @return list<Consent> */
    public function findNotWithdrawn(User $user, ConsentType $type): array
    {
        return $this->findBy(['user' => $user, 'type' => $type, 'withdrawnAt' => null]);
    }
}
