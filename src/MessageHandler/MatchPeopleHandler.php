<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Matching\MatchingRun;
use App\Message\MatchPeople;
use App\Repository\CityRepository;
use App\Repository\JobRunRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class MatchPeopleHandler
{
    public function __construct(private CityRepository $cities, private MatchingRun $run, private JobRunRepository $runs)
    {
    }

    public function __invoke(MatchPeople $message): void
    {
        $city = $this->cities->find($message->cityId);
        if ($city) {
            $this->run->runIn($city, $message->side);
        }
        $this->runs->finishPart($message->run);
    }
}
