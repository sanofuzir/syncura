<?php

declare(strict_types=1);

namespace App\Command;

use App\Dev\TestAccounts;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When('dev')]
#[When('test')]
#[AsCommand('app:dev:test-accounts', 'Makes the local accounts for browser tests (safe to run again)')]
final readonly class TestAccountsCommand
{
    public function __construct(private TestAccounts $accounts)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Start again with empty accounts')] bool $reset = false): int
    {
        if ($reset) {
            $this->accounts->remove();
        }
        $rows = [];
        foreach ($this->accounts->create() as $name => $new) {
            $rows[] = [TestAccounts::ACCOUNTS[$name][0], $new ? 'made now' : 'was already there', '/_dev/login/'.$name];
        }
        $io->table(['Account', 'State', 'Log in at (this computer only)'], $rows);

        return Command::SUCCESS;
    }
}
