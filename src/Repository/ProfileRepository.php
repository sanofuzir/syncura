<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\City;
use App\Entity\Profile;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Profile> */
class ProfileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Profile::class);
    }

    public function findOneFor(User $user): ?Profile
    {
        return $this->findOneBy(['user' => $user]);
    }

    /** @return list<Profile> */
    public function findWaitingFor(City $city): array
    {
        return $this->findBy(['city' => $city, 'waitingForCity' => true]);
    }

    /** Everybody in a city that closes gets an email when it opens again. */
    public function waitFor(City $city): void
    {
        $this->getEntityManager()
            ->createQuery('UPDATE '.Profile::class.' p SET p.waitingForCity = true WHERE p.city = :city')
            ->execute(['city' => $city]);
    }
}
