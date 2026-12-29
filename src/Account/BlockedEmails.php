<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\BlockedEmail;
use App\Entity\User;
use App\Repository\BlockedEmailRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

/** Addresses of deleted accounts that were blocked. They can't be used again for 12 months. */
#[AsCronTask('40 4 * * *', timezone: 'Europe/Ljubljana', method: 'forgetOld')]
final readonly class BlockedEmails
{
    private const KEEP = '+12 months';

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
        $until = $this->clock->now()->modify(self::KEEP);
        $known = $this->repository->findOneBy(['hash' => $hash]);
        $known ? $known->extend($until) : $this->entityManager->persist(new BlockedEmail($hash, $until));
    }

    public function has(string $email): bool
    {
        return $this->repository->findOneBy(['hash' => $this->hash($email)])?->getUntil() > $this->clock->now();
    }

    public function forgetOld(): void
    {
        $this->repository->deleteOver($this->clock->now());
    }

    private function hash(string $email): string
    {
        return hash_hmac('sha256', 'blocked-email|'.User::normalizeEmail($email), $this->secret);
    }
}
