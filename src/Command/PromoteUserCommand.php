<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** The only way to become an admin. */
#[AsCommand('app:user:promote', 'Gives a user the admin role')]
final readonly class PromoteUserCommand
{
    public function __construct(private UserRepository $users, private EntityManagerInterface $entityManager)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Email address of an existing account')] string $email): int
    {
        $user = $this->users->findOneByEmail($email);
        if (!$user) {
            $io->error('There is no account with this email address.');

            return Command::FAILURE;
        }
        $user->setRoles(['ROLE_ADMIN']);
        $this->entityManager->flush();
        $io->success($user->getEmail().' is an admin now.');

        return Command::SUCCESS;
    }
}
