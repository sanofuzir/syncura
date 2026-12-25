<?php

declare(strict_types=1);

namespace App\Notification;

use App\Entity\Attempt;
use App\Entity\Interest;
use App\Enum\Hint;
use App\Repository\UserSideRepository;
use App\Suggestion\EventPicker;

/** Chooses the text for both people of an attempt. It must never let anybody guess who the other one is. */
final readonly class HintChooser
{
    /** So many available people in the city and on the side have to share an interest before it is named. */
    private const MIN_PEOPLE = 5;
    private const EVENING = 17;

    public function __construct(private EventPicker $picker, private UserSideRepository $sides)
    {
    }

    /** @return array{Hint, Interest|null} */
    public function choose(Attempt $attempt): array
    {
        $match = $attempt->getMatch();
        $event = $attempt->getEvent();
        $shared = $this->picker->getSharedInterests($match);
        // First the interests this event is about.
        usort($shared, static fn (Interest $a, Interest $b): int => $event->getInterests()->contains($b) <=> $event->getInterests()->contains($a));
        foreach ($shared as $interest) {
            if ($this->sides->countAvailableWith($match->getCity(), $match->getSide(), $interest) >= self::MIN_PEOPLE) {
                return [Hint::SharedInterest, $interest];
            }
        }

        return [(int) $event->getLocalStart()?->format('G') >= self::EVENING ? Hint::Evening : Hint::GoodForYou, null];
    }
}
