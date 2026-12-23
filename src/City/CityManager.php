<?php

declare(strict_types=1);

namespace App\City;

use App\Entity\City;
use Doctrine\ORM\EntityManagerInterface;

/** Opens and closes cities for matching. */
final readonly class CityManager
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function open(City $city): void
    {
        $city->setOpen(true);
        $this->entityManager->flush();
    }

    public function close(City $city): void
    {
        $city->setOpen(false);
        $this->entityManager->flush();
    }
}
