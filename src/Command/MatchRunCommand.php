<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\Job;
use App\Enum\Side;
use App\Matching\MatchingRun;
use App\Repository\CityRepository;
use App\Repository\JobRunRepository;
use App\Suggestion\AttemptManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:match:run', 'Runs the nightly matching now, without the queue')]
final readonly class MatchRunCommand
{
    public function __construct(private CityRepository $cities, private MatchingRun $run, private AttemptManager $attempts, private JobRunRepository $runs)
    {
    }

    /** Prints only numbers and match ids, never who was matched. */
    public function __invoke(SymfonyStyle $io, #[Option('Send the planned suggestions now instead of at 10:00')] bool $send = false): int
    {
        $rows = [];
        $cities = $this->cities->findBy([], ['name' => 'ASC']);
        $run = $this->runs->start(Job::Matching, \count($cities) * \count(Side::cases()));
        foreach ($cities as $city) {
            foreach (Side::cases() as $side) {
                $new = $this->run->runIn($city, $side);
                $this->runs->finishPart($run);
                $rows[] = [$city->getName(), $side->label(), null === $new ? 'another run is busy' : \count($new), implode(', ', array_map(static fn ($match): string => (string) $match->getId(), $new ?? []))];
            }
        }
        $io->table(['City', 'Side', 'New matches', 'Match ids'], $rows);

        if ($send) {
            $io->text($this->attempts->sendDue(all: true).' suggestions sent.');
        }

        return Command::SUCCESS;
    }
}
