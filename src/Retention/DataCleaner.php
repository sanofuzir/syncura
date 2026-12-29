<?php

declare(strict_types=1);

namespace App\Retention;

use App\Account\AccountDeleter;
use App\Entity\AdminLog;
use App\Entity\BlockedEmail;
use App\Entity\ChallengeSuggestion;
use App\Entity\Consent;
use App\Entity\EventAnswer;
use App\Entity\HiddenMatch;
use App\Entity\Notification;
use App\Entity\PastPair;
use App\Entity\Report;
use App\Entity\ResetPasswordRequest;
use App\Entity\User;
use App\Enum\Job;
use App\Enum\Kept;
use App\Enum\MatchStatus;
use App\Enum\ReportStatus;
use App\Repository\JobRunRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

/** Every night: deletes what is older than App\Enum\Kept says. Logs only numbers. */
#[AsCronTask('30 4 * * *', timezone: 'Europe/Ljubljana')]
final readonly class DataCleaner
{
    private const BATCH = 200;
    private const LOCK_SECONDS = 3600;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private AccountDeleter $accounts,
        private JobRunRepository $runs,
        private LockFactory $locks,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(): void
    {
        $this->clean();
    }

    /** @return array<string, int>|null by Kept value; null when another clean-up is busy */
    public function clean(): ?array
    {
        $lock = $this->locks->createLock('data-cleaner', self::LOCK_SECONDS);
        if (!$lock->acquire()) {
            return null;
        }
        try {
            $run = $this->runs->start(Job::Cleaning);
            $numbers = [];
            foreach (Kept::cases() as $kept) {
                $numbers[$kept->value] = $this->delete($kept);
            }
            $this->runs->finishPart($run);
            $this->logger->info('Old data deleted.', $numbers);

            return $numbers;
        } finally {
            $lock->release();
        }
    }

    /** @return array<string, int> what clean() would delete now */
    public function count(): array
    {
        $numbers = [];
        foreach (Kept::cases() as $kept) {
            $numbers[$kept->value] = (int) $this->findOld($kept)->select('COUNT(x.id)')->getQuery()->getSingleScalarResult();
        }

        return $numbers;
    }

    private function delete(Kept $kept): int
    {
        $number = 0;
        do {
            $ids = $this->findOld($kept)->select('x.id')->orderBy('x.id')->setMaxResults(self::BATCH)->getQuery()->getSingleColumnResult();
            match ($kept) {
                Kept::UnconfirmedAccounts => $this->deleteAccounts($ids),
                Kept::EndedMatches => $this->deleteMatches($ids),
                default => $this->deleteRows($kept, $ids),
            };
            $number += \count($ids);
        } while (self::BATCH === \count($ids));

        return $number;
    }

    /** The records in question, as x. */
    private function findOld(Kept $kept): QueryBuilder
    {
        $query = $this->entityManager->createQueryBuilder()->from($this->getEntity($kept), 'x')
            ->setParameter('limit', Kept::BlockedEmails === $kept ? $this->clock->now() : $kept->limit($this->clock->now()));

        return match ($kept) {
            Kept::UnconfirmedAccounts => $query->where('x.emailVerified = false AND x.createdAt <= :limit AND x.roles NOT LIKE :admin')->setParameter('admin', '%ROLE_ADMIN%'),
            Kept::ResetRequests => $query->where('x.expiresAt <= :limit'),
            Kept::Notifications, Kept::AdminLog => $query->where('x.createdAt <= :limit'),
            Kept::EventAnswers, Kept::Challenges => $query->join('x.event', 'e')->where('e.endsAt <= :limit'),
            Kept::EndedMatches => $query->where('x.status = :ended AND x.closedAt <= :limit')->setParameter('ended', MatchStatus::Ended),
            Kept::ClosedReports => $query->where('x.status = :closed AND x.closedAt <= :limit')->setParameter('closed', ReportStatus::Closed),
            Kept::ConsentsWithoutAccount => $query->where('x.user IS NULL AND COALESCE(x.withdrawnAt, x.givenAt) <= :limit'),
            Kept::BlockedEmails => $query->where('x.until <= :limit'), // the record itself says until when
        };
    }

    /** @return class-string */
    private function getEntity(Kept $kept): string
    {
        return match ($kept) {
            Kept::UnconfirmedAccounts => User::class,
            Kept::ResetRequests => ResetPasswordRequest::class,
            Kept::Notifications => Notification::class,
            Kept::EventAnswers => EventAnswer::class,
            Kept::Challenges => ChallengeSuggestion::class,
            Kept::EndedMatches => HiddenMatch::class,
            Kept::ClosedReports => Report::class,
            Kept::AdminLog => AdminLog::class,
            Kept::ConsentsWithoutAccount => Consent::class,
            Kept::BlockedEmails => BlockedEmail::class,
        };
    }

    /** @param list<int> $ids */
    private function deleteRows(Kept $kept, array $ids): void
    {
        $this->entityManager->createQuery('DELETE FROM '.$this->getEntity($kept).' x WHERE x.id IN (:ids)')->execute(['ids' => $ids]);
    }

    /**
     * Without an email: nobody confirmed the address, so it can be somebody else's.
     *
     * @param list<int> $ids
     */
    private function deleteAccounts(array $ids): void
    {
        foreach ($this->entityManager->getRepository(User::class)->findBy(['id' => $ids]) as $user) {
            $this->accounts->delete($user, notify: false);
        }
    }

    /**
     * Only the pair stays, so these two are never matched again on this side.
     *
     * @param list<int> $ids
     */
    private function deleteMatches(array $ids): void
    {
        $this->entityManager->wrapInTransaction(function () use ($ids): void {
            foreach ($this->entityManager->getRepository(HiddenMatch::class)->findBy(['id' => $ids]) as $match) {
                $this->entityManager->persist(new PastPair($match));
            }
            $this->entityManager->flush();
            $this->deleteRows(Kept::EndedMatches, $ids); // the database deletes the attempts with them
        });
    }
}
