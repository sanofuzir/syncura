<?php

declare(strict_types=1);

namespace App\Suggestion;

use App\Entity\Event;
use App\Entity\HiddenMatch;
use App\Entity\Interest;
use App\Entity\User;
use App\Repository\AttemptRepository;
use App\Repository\EventAnswerRepository;
use App\Repository\EventRepository;
use App\Repository\ProfileRepository;
use App\Repository\UserBlockRepository;
use Psr\Clock\ClockInterface;

/** Picks the event for a match: in their city, for their side, soon but not too soon, with the most shared interests. */
final readonly class EventPicker
{
    /** How long before the event people hear about it. */
    public const SOONEST = '+3 days';
    private const LATEST = '+30 days';

    public function __construct(private EventRepository $events, private AttemptRepository $attempts, private EventAnswerRepository $answers, private ProfileRepository $profiles, private UserBlockRepository $blocks, private ClockInterface $clock)
    {
    }

    /** @param \DateTimeImmutable $sendAt when both people will be told */
    public function pick(HiddenMatch $match, \DateTimeImmutable $sendAt): ?Event
    {
        // Nobody is sent to an event that was suggested to a person they blocked, or the other way round.
        $suggested = $this->attempts->findSuggestedEventIds([...$match->getUsers(), ...$this->blocks->findOthers($match->getUsers())]);
        // An hour more than needed, so it is still early enough when the message goes out a little late.
        $events = array_filter(
            $this->events->findComing($match->getCity(), [$match->getSide()], $sendAt->modify(self::SOONEST)->modify('+1 hour'), $sendAt->modify(self::LATEST)),
            fn (Event $event): bool => !\in_array($event->getId(), $suggested, true) && $this->isFree($match, $event),
        );
        $shared = $this->getSharedInterests($match);
        $count = static fn (Event $event): int => \count(array_filter($shared, static fn (Interest $interest): bool => $event->getInterests()->contains($interest)));
        // The events come with the earliest first and usort() keeps that order when the count is the same.
        usort($events, static fn (Event $a, Event $b): int => $count($b) <=> $count($a));

        return $events[0] ?? null;
    }

    /** Whether neither of them has answered this event already or is going to something else at that time, and nobody they blocked is going. */
    public function isFree(HiddenMatch $match, Event $event): bool
    {
        foreach ($this->answers->findComingOf($match->getUsers(), $this->clock->now()) as $answer) {
            if ($answer->getEvent() === $event || ($answer->isGoing() && $answer->getEvent()->overlaps($event))) {
                return false;
            }
        }

        foreach ($this->blocks->findOthers($match->getUsers()) as $user) {
            if ($this->answers->isGoing($user, $event)) {
                return false;
            }
        }

        return true;
    }

    /** @return list<Interest> */
    public function getSharedInterests(HiddenMatch $match): array
    {
        [$first, $second] = array_map(fn (User $user): array => $this->profiles->findOneFor($user)?->getInterests()->toArray() ?? [], $match->getUsers());

        return array_values(array_filter($first, static fn (Interest $interest): bool => \in_array($interest, $second, true)));
    }
}
