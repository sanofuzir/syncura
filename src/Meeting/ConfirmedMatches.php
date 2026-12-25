<?php

declare(strict_types=1);

namespace App\Meeting;

use App\Entity\Attempt;
use App\Entity\Event;
use App\Entity\User;
use App\Enum\MatchStatus;
use App\Enum\Side;
use App\Repository\AttemptRepository;
use App\Repository\HiddenMatchRepository;
use App\Repository\ProfileRepository;

/** The only place where a user learns anything about a match: a name and the events, after both said yes. */
final readonly class ConfirmedMatches
{
    public function __construct(private HiddenMatchRepository $matches, private AttemptRepository $attempts, private ProfileRepository $profiles)
    {
    }

    /** @return list<array{name: string, side: Side, events: list<Event>}> the newest first */
    public function findFor(User $user): array
    {
        $people = [];
        foreach ($this->matches->findConfirmedOf($user) as $match) {
            \assert(MatchStatus::Confirmed === $match->getStatus());
            $people[] = [
                'name' => (string) $this->profiles->findOneFor($match->getOther($user))?->getDisplayName(),
                'side' => $match->getSide(),
                'events' => array_values(array_map(
                    static fn (Attempt $attempt): Event => $attempt->getEvent(),
                    array_filter($this->attempts->findOf($match), static fn (Attempt $attempt): bool => null !== $attempt->getSentAt()),
                )),
            ];
        }

        return $people;
    }
}
