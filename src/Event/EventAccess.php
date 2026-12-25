<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\City;
use App\Entity\Event;
use App\Entity\User;
use App\Enum\Side;
use App\Repository\EventAnswerRepository;
use App\Repository\EventRepository;
use App\Repository\ProfileRepository;
use App\Side\SideManager;
use Psr\Clock\ClockInterface;

/**
 * Which events a user sees: the ones in their city for the sides they switched on, verified or not. Never depends on a
 * match, so seeing an event says nothing.
 */
final readonly class EventAccess
{
    public function __construct(private ProfileRepository $profiles, private SideManager $sides, private EventRepository $events, private EventAnswerRepository $answers, private ClockInterface $clock)
    {
    }

    public function getCity(User $user): ?City
    {
        return $this->profiles->findOneFor($user)?->getCity();
    }

    /** @return list<Event> */
    public function findComing(User $user): array
    {
        $city = $this->getCity($user);

        return $city ? $this->events->findComing($city, $this->sides->getActive($user), $this->clock->now()) : [];
    }

    /** Also past and cancelled events, and events they answered before they moved or switched a side off: old links keep working. */
    public function canSee(User $user, Event $event): bool
    {
        if ($event->isDraft()) {
            return false;
        }
        if ($this->answers->findOneFor($user, $event)) {
            return true;
        }

        return $event->getCity() === $this->getCity($user)
            && [] !== array_filter($this->sides->getActive($user), static fn (Side $side): bool => $event->isFor($side));
    }
}
