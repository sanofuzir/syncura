<?php

declare(strict_types=1);

namespace App\Account;

use App\Availability\AccountChanged;
use App\Entity\AdminLog;
use App\Entity\User;
use App\Enum\AdminAction;
use App\Enum\UserStatus;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/** What admins can do to an account. Every change is logged with who did it and when. */
final readonly class AccountModerator
{
    public function __construct(private EntityManagerInterface $entityManager, private ClockInterface $clock, private EventDispatcherInterface $dispatcher)
    {
    }

    /** Open sessions of the user end on their next request (App\Security\UserChecker). */
    public function block(User $user, User $admin, string $reason): void
    {
        if ($user === $admin) {
            throw new \DomainException('Admins can’t block themselves.');
        }
        $user->setStatus(UserStatus::Blocked);
        $this->log($user, $admin, AdminAction::Block, $reason);
    }

    public function unblock(User $user, User $admin): void
    {
        $user->setStatus(UserStatus::Active);
        $this->log($user, $admin, AdminAction::Unblock);
    }

    /** @param User|null $admin null: a report did it */
    public function pauseMatching(User $user, ?User $admin, string $reason): void
    {
        $user->setMatchingPaused(true);
        $this->log($user, $admin, AdminAction::PauseMatching, $reason);
    }

    public function resumeMatching(User $user, User $admin): void
    {
        $user->setMatchingPaused(false);
        $this->log($user, $admin, AdminAction::ResumeMatching);
    }

    /** The caller has checked that the new date is of an adult (App\Validator\Adult). */
    public function changeDateOfBirth(User $user, User $admin, \DateTimeImmutable $dateOfBirth): void
    {
        $user->changeDateOfBirth($dateOfBirth);
        $this->log($user, $admin, AdminAction::ChangeDateOfBirth);
    }

    private function log(User $user, ?User $admin, AdminAction $action, ?string $reason = null): void
    {
        $this->entityManager->persist(new AdminLog($user, $admin, $action, $this->clock->now(), $reason));
        $this->entityManager->flush();
        $this->dispatcher->dispatch(new AccountChanged($user));
    }
}
