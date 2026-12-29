<?php

declare(strict_types=1);

namespace App\Command;

use App\Account\AccountDeleter;
use App\Repository\UserRepository;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** For people who can't do it in their settings, because they are blocked, and ask us to. */
#[AsCommand('app:user:delete', 'Deletes an account and its data for good')]
final readonly class DeleteUserCommand
{
    public function __construct(private UserRepository $users, private AccountDeleter $deleter)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Email address of the account')] string $email): int
    {
        $user = $this->users->findOneByEmail($email);
        if (!$user) {
            $io->error('There is no account with this email address.');

            return Command::FAILURE;
        }
        if (!$io->confirm('Delete '.$user->getEmail().' and all its data? This can’t be undone.', false)) {
            return Command::FAILURE;
        }
        $this->deleter->delete($user);
        $io->success('The account is deleted.');

        return Command::SUCCESS;
    }
}
