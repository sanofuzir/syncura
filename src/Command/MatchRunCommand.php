<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\Side;
use App\Matching\MatchingRun;
use App\Repository\CityRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:match:run', 'Runs the nightly matching now, without the queue')]
final readonly class MatchRunCommand
{
    public function __construct(private CityRepository $cities, private MatchingRun $run)
    {
    }

    /** Prints only numbers and match ids, never who was matched. */
    public function __invoke(SymfonyStyle $io): int
    {
        $rows = [];
        foreach ($this->cities->findBy([], ['name' => 'ASC']) as $city) {
            foreach (Side::cases() as $side) {
                $new = $this->run->runIn($city, $side);
                $rows[] = [$city->getName(), $side->label(), null === $new ? 'another run is busy' : \count($new), implode(', ', array_map(static fn ($match): string => (string) $match->getId(), $new ?? []))];
            }
        }
        $io->table(['City', 'Side', 'New matches', 'Match ids'], $rows);

        return Command::SUCCESS;
    }
}
