<?php

declare(strict_types=1);

namespace App\City;

use App\Entity\City;
use App\Message\CheckAvailability;
use App\Message\CityOpened;
use App\Repository\ProfileRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/** Opens and closes cities for matching. */
final readonly class CityManager
{
    public function __construct(private EntityManagerInterface $entityManager, private ProfileRepository $profiles, private MessageBusInterface $bus)
    {
    }

    /** Everybody who waits for the city gets an email. */
    public function open(City $city): void
    {
        $city->setOpen(true);
        $this->entityManager->flush();
        $this->bus->dispatch(new CityOpened((int) $city->getId()));
    }

    public function close(City $city): void
    {
        $city->setOpen(false);
        $this->entityManager->flush();
        $this->profiles->waitFor($city);
        $this->bus->dispatch(new CheckAvailability());
    }
}
