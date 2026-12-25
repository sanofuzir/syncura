<?php

declare(strict_types=1);

namespace App\Matching;

use App\Enum\Side;
use App\Message\MatchPeople;
use App\Repository\CityRepository;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

/**
 * Every night: one message for each city and side. Closed cities too, because their matches have to end.
 */
#[AsCronTask('0 3 * * *', timezone: 'Europe/Ljubljana')]
final readonly class MatchingSchedule
{
    public function __construct(private CityRepository $cities, private MessageBusInterface $bus)
    {
    }

    public function __invoke(): void
    {
        foreach ($this->cities->findAll() as $city) {
            foreach (Side::cases() as $side) {
                $this->bus->dispatch(new MatchPeople((int) $city->getId(), $side));
            }
        }
    }
}
