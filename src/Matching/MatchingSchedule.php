<?php

declare(strict_types=1);

namespace App\Matching;

use App\Enum\Job;
use App\Enum\Side;
use App\Message\MatchPeople;
use App\Repository\CityRepository;
use App\Repository\JobRunRepository;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

/**
 * Every night: one message for each city and side. Closed cities too, because their matches have to end.
 */
#[AsCronTask('0 3 * * *', timezone: 'Europe/Ljubljana')]
final readonly class MatchingSchedule
{
    public function __construct(private CityRepository $cities, private JobRunRepository $runs, private MessageBusInterface $bus)
    {
    }

    public function __invoke(): void
    {
        $cities = $this->cities->findAll();
        $run = $this->runs->start(Job::Matching, \count($cities) * \count(Side::cases()));
        foreach ($cities as $city) {
            foreach (Side::cases() as $side) {
                $this->bus->dispatch(new MatchPeople((int) $city->getId(), $side, $run));
            }
        }
    }
}
