<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\Kept;
use App\Retention\DataCleaner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:data:clean', 'Deletes data that is older than we may keep it (also runs every night)')]
final readonly class CleanDataCommand
{
    public function __construct(private DataCleaner $cleaner)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Only count, delete nothing')] bool $dryRun = false): int
    {
        $numbers = $dryRun ? $this->cleaner->count() : $this->cleaner->clean();
        if (null === $numbers) {
            $io->warning('Another clean-up is running.');

            return Command::FAILURE;
        }
        $io->table(['Data', 'Kept for', 'Counted from', $dryRun ? 'Would be deleted' : 'Deleted'], array_map(
            static fn (Kept $kept): array => [$kept->label(), $kept->time(), $kept->countedFrom(), $numbers[$kept->value]],
            Kept::cases(),
        ));

        return Command::SUCCESS;
    }
}
