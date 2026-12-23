<?php

declare(strict_types=1);

namespace App\Availability;

use App\Repository\UserSideRepository;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/**
 * Checks everybody who is available. Finds the conditions that end by themselves: an expired verification, a closed
 * city, no login for a long time.
 */
#[AsPeriodicTask('1 hour')]
final readonly class AvailabilityCheck
{
    public function __construct(private UserSideRepository $sides, private Availability $availability)
    {
    }

    public function __invoke(): void
    {
        foreach ($this->sides->findAvailableUsers() as $user) {
            $this->availability->warnIfInactive($user);
            $this->availability->recheck($user);
        }
    }
}
