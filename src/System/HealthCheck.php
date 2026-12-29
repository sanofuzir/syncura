<?php

declare(strict_types=1);

namespace App\System;

use App\Enum\Job;
use App\Repository\JobRunRepository;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/** Whether the parts of the app that nobody sees are working. The public address /health says only yes or no. */
final readonly class HealthCheck
{
    /** The jobs run every night, so a day and two hours. */
    private const LATE_AFTER = '-26 hours';

    public function __construct(
        private Connection $connection,
        #[Autowire(service: 'messenger.transport.async')]
        private MessageCountAwareInterface $queue,
        private JobRunRepository $runs,
        private ClockInterface $clock,
    ) {
    }

    /** @return array<string, bool> */
    public function run(): array
    {
        return [
            'Database' => self::works(fn (): bool => 1 === (int) $this->connection->fetchOne('SELECT 1')),
            'Queue' => null !== $this->countWaiting(),
            'Matching' => self::works(fn (): bool => !$this->isLate(Job::Matching)),
        ];
    }

    /** Also when it has never finished. */
    public function isLate(Job $job): bool
    {
        $last = $this->runs->findLastFinish($job);

        return null === $last || $last < $this->clock->now()->modify(self::LATE_AFTER);
    }

    /** @return int|null null when the queue can't be reached */
    public function countWaiting(): ?int
    {
        try {
            return $this->queue->getMessageCount();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param \Closure(): bool $check */
    private static function works(\Closure $check): bool
    {
        try {
            return $check();
        } catch (\Throwable) {
            return false;
        }
    }
}
