<?php

declare(strict_types=1);

namespace App\Suggestion;

use App\Challenge\ChallengeManager;
use App\Event\EventAnswers;
use App\Meeting\MeetingManager;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/** Everything about events and suggestions that has to happen at a certain time. Safe to run at any moment, also twice. */
#[AsPeriodicTask('5 minutes')]
final readonly class SuggestionTasks
{
    public function __construct(private AttemptManager $attempts, private EventAnswers $answers, private MeetingManager $meetings, private ChallengeManager $challenges, private LockFactory $locks)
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
            $this->attempts->endUnanswered();
            $this->attempts->tellFallenThrough();
            $this->answers->remind();
            $this->attempts->endEvents();
            $this->meetings->ask();
            $this->meetings->close();
            $this->challenges->suggest();
        } finally {
            $lock->release();
        }
    }
}
