<?php

declare(strict_types=1);

namespace App\Command;

use App\Challenge\FirstChallenges;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:challenges:import', 'Adds the first challenges, switched off (safe to run again: changes nothing that is there)')]
final readonly class ImportChallengesCommand
{
    public function __construct(private FirstChallenges $first)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('New challenges: %d of %d. Read them in Admin > Challenges and switch on the good ones.', $this->first->import(), \count(FirstChallenges::LIST)));

        return Command::SUCCESS;
    }
}
