<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\City;
use App\Entity\Profile;
use App\Entity\User;
use App\Entity\UserSide;
use App\Enum\Side;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<UserSide> */
class UserSideRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserSide::class);
    }

    public function findOneFor(User $user, Side $side): ?UserSide
    {
        return $this->findOneBy(['user' => $user, 'side' => $side]);
    }

    /** @return list<User> everybody who switched on "I'm available for a match" on any side */
    public function findAvailableUsers(): array
    {
        return $this->getEntityManager()
            ->createQuery('SELECT u FROM '.User::class.' u WHERE EXISTS (SELECT s.id FROM '.UserSide::class.' s WHERE s.user = u AND s.available = true) ORDER BY u.id')
            ->getResult();
    }

    /** @return list<User> everybody in the city who switched it on for this side; ask Availability whether it still counts */
    public function findAvailableIn(City $city, Side $side): array
    {
        return $this->getEntityManager()
            ->createQuery('SELECT u FROM '.User::class.' u
                JOIN '.UserSide::class.' s ON s.user = u AND s.side = :side AND s.available = true
                JOIN '.Profile::class.' p ON p.user = u AND p.city = :city
                ORDER BY u.id')
            ->execute(['side' => $side, 'city' => $city]);
    }
}
