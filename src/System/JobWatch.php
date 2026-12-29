<?php

declare(strict_types=1);

namespace App\System;

use App\Enum\Job;
use App\Repository\JobRunRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

/** Every hour: did the jobs of the night finish? When the scheduler itself stands still, only /health can tell. */
#[AsCronTask('15 * * * *', timezone: 'Europe/Ljubljana')]
final readonly class JobWatch
{
    /** Much longer than a run takes. */
    private const UNFINISHED_AFTER = '-2 hours';

    public function __construct(private JobRunRepository $runs, private HealthCheck $health, private AdminAlert $alert, private ClockInterface $clock)
    {
    }

    public function __invoke(): void
    {
        foreach (Job::cases() as $job) {
            $last = $this->runs->findLast($job);
            if ($last && !$last->getFinishedAt() && $last->getStartedAt() < $this->clock->now()->modify(self::UNFINISHED_AFTER)) {
                $this->alert->send($job->label().' didn’t finish.', \sprintf('Started at %s, %d of %d parts done.', $last->getStartedAt()->format('Y-m-d H:i T'), $last->getDone(), $last->getParts()));
            } elseif ($this->health->isLate($job)) {
                $this->alert->send($job->label().' is late.', 'It hasn’t finished in the last 26 hours. Is the scheduler running?');
            }
        }
    }
}
