<?php

declare(strict_types=1);

namespace App\Meeting;

use App\Entity\Attempt;
use App\Entity\Event;
use App\Entity\HiddenMatch;
use App\Entity\User;
use App\Enum\Side;
use App\Repository\AttemptRepository;
use App\Repository\HiddenMatchRepository;
use App\Repository\ProfileRepository;
use App\Repository\UserBlockRepository;

/** The only place where a user learns anything about a match: a name and the events, after both said yes. */
final readonly class ConfirmedMatches
{
    public function __construct(private HiddenMatchRepository $matches, private AttemptRepository $attempts, private ProfileRepository $profiles, private UserBlockRepository $blocks)
    {
    }

    /** @return list<array{reference: string, name: string, side: Side, events: list<Event>}> the newest first */
    public function findFor(User $user): array
    {
        $people = [];
        foreach ($this->findMatches($user) as $match) {
            $people[] = [
                'reference' => (string) $match->getReference(),
                'name' => $this->getName($match, $user),
                'side' => $match->getSide(),
                'events' => array_values(array_map(
                    static fn (Attempt $attempt): Event => $attempt->getEvent(),
                    array_filter($this->attempts->findOf($match), static fn (Attempt $attempt): bool => null !== $attempt->getSentAt()),
                )),
            ];
        }

        return $people;
    }

    public function findOne(User $user, string $reference): ?HiddenMatch
    {
        foreach ($this->findMatches($user) as $match) {
            if ($match->getReference() === $reference) {
                return $match;
            }
        }

        return null;
    }

    public function getName(HiddenMatch $match, User $user): string
    {
        return (string) $this->profiles->findOneFor($match->getOther($user))?->getDisplayName();
    }

    /** @return list<HiddenMatch> without the people this user blocked; the other person still sees it, so they don't notice */
    private function findMatches(User $user): array
    {
        return array_values(array_filter($this->matches->findConfirmedOf($user), fn (HiddenMatch $match): bool => !$this->blocks->hasBlocked($user, $match->getOther($user))));
    }
}
