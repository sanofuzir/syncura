<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\BlockedEmail;
use App\Entity\User;
use App\Enum\Kept;
use App\Repository\BlockedEmailRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Addresses of deleted accounts that were blocked. They can't be used again for the time in App\Enum\Kept. */
final readonly class BlockedEmails
{
    public function __construct(
        private BlockedEmailRepository $repository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        private string $secret,
    ) {
    }

    /** The caller flushes. */
    public function remember(string $email): void
    {
        $hash = $this->hash($email);
        $until = $this->clock->now()->modify('+'.Kept::BlockedEmails->time());
        $known = $this->repository->findOneBy(['hash' => $hash]);
        $known ? $known->extend($until) : $this->entityManager->persist(new BlockedEmail($hash, $until));
    }

    public function has(string $email): bool
    {
        return $this->repository->findOneBy(['hash' => $this->hash($email)])?->getUntil() > $this->clock->now();
    }

    private function hash(string $email): string
    {
        return hash_hmac('sha256', 'blocked-email|'.User::normalizeEmail($email), $this->secret);
    }
}
