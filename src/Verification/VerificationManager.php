<?php

declare(strict_types=1);

namespace App\Verification;

use App\Availability\AccountChanged;
use App\Entity\AdminLog;
use App\Entity\User;
use App\Entity\Verification;
use App\Enum\AdminAction;
use App\Enum\VerificationStatus;
use App\Repository\VerificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/** Every question about a user's verification goes through here. */
final readonly class VerificationManager
{
    /** Rejected tries before an admin has to decide. */
    public const MAX_TRIES = 3;
    private const WAIT = '+24 hours';
    private const VALID_FOR = '+12 months';

    public function __construct(
        private VerificationProvider $provider,
        private VerificationRepository $verifications,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private EventDispatcherInterface $dispatcher,
    ) {
    }

    public function getStatus(User $user): VerificationStatus
    {
        return $this->verifications->findLatest($user)?->getStatusAt($this->clock->now()) ?? VerificationStatus::NotStarted;
    }

    public function isVerified(User $user): bool
    {
        return VerificationStatus::Verified === $this->getStatus($user);
    }

    /** Whether the user has no tries left and an admin has to decide. */
    public function needsAdmin(User $user): bool
    {
        return !$this->isVerified($user) && \count($this->verifications->findRejected($user)) >= self::MAX_TRIES;
    }

    /** When the user may try again after a rejection, or null when they don't have to wait. */
    public function getNextTryAt(User $user): ?\DateTimeImmutable
    {
        $next = ($this->verifications->findRejected($user)[0] ?? null)?->getFinishedAt()?->modify(self::WAIT);

        return $next > $this->clock->now() ? $next : null;
    }

    public function canStart(User $user): bool
    {
        return !$this->isVerified($user) && !$this->needsAdmin($user) && null === $this->getNextTryAt($user);
    }

    /**
     * Starts a new try and returns the address where the user does the check. A try that is still open is closed.
     *
     * @throws VerificationUnavailable
     */
    public function start(User $user): string
    {
        if (!$this->canStart($user)) {
            throw new \DomainException('This user can’t start a verification now.');
        }
        $now = $this->clock->now();
        $verification = new Verification($user, bin2hex(random_bytes(16)), $now);
        $url = $this->provider->createVerification($verification->getReference());

        $previous = $this->verifications->findLatest($user);
        if (VerificationStatus::Pending === $previous?->getStatus()) {
            $previous->expire($now);
        }
        $this->entityManager->persist($verification);
        $this->entityManager->flush();

        return $url;
    }

    /**
     * Saves the provider's result. Verified lasts until the provider's date, else 12 months. A try that already has
     * a result can only expire, so an old message can't change it.
     */
    public function finish(Verification $verification, VerificationStatus $result, ?\DateTimeImmutable $validUntil = null): void
    {
        $now = $this->clock->now();
        $status = $verification->getStatus();
        match (true) {
            VerificationStatus::Expired === $result && \in_array($status, [VerificationStatus::Pending, VerificationStatus::Verified], true) => $verification->expire($now),
            VerificationStatus::Pending !== $status => null,
            VerificationStatus::Verified === $result => $verification->verify($now, $validUntil ?? $now->modify(self::VALID_FOR)),
            VerificationStatus::Rejected === $result => $verification->reject($now),
            default => throw new \InvalidArgumentException(\sprintf('"%s" is not a result.', $result->value)),
        };
        $this->entityManager->flush();
        $this->dispatcher->dispatch(new AccountChanged($verification->getUser()));
    }

    /** An admin gives the user new tries. An admin can never set "verified". */
    public function allowAnotherTry(User $user, User $admin): void
    {
        foreach ($this->verifications->findRejected($user) as $verification) {
            $verification->forgive();
        }
        $this->entityManager->persist(new AdminLog($user, $admin, AdminAction::AllowVerification, $this->clock->now()));
        $this->entityManager->flush();
    }
}
