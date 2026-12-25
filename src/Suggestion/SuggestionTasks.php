<?php

declare(strict_types=1);

namespace App\Suggestion;

use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/** Everything about suggestions that has to happen at a certain time. Safe to run at any moment, also twice. */
#[AsPeriodicTask('5 minutes')]
final readonly class SuggestionTasks
{
    public function __construct(private AttemptManager $attempts, private LockFactory $locks)
    {
    }

    public function __invoke(): void
    {
        $lock = $this->locks->createLock('suggestion-tasks', 600);
        if (!$lock->acquire()) {
            return;
        }
        try {
            $this->attempts->sendDue();
        } finally {
            $lock->release();
        }
    }
}
