<?php

declare(strict_types=1);

namespace App\Dashboard;

use App\Availability\Availability;
use App\Challenge\ChallengeManager;
use App\Entity\ChallengeSuggestion;
use App\Entity\Event;
use App\Entity\EventAnswer;
use App\Entity\Notification;
use App\Entity\User;
use App\Enum\NotificationType;
use App\Enum\Requirement;
use App\Enum\Side;
use App\Event\EventAccess;
use App\Event\EventAnswers;
use App\Repository\EventAnswerRepository;
use App\Repository\NotificationRepository;
use App\Side\SideManager;
use Psr\Clock\ClockInterface;

/**
 * What the first page after login shows. Only things the user can see somewhere else too, so nothing here can give a
 * match away.
 */
final readonly class DashboardFactory
{
    private const EVENTS = 5;
    private const NOTIFICATIONS = 3;

    public function __construct(
        private SideManager $sides,
        private Availability $availability,
        private NotificationRepository $notifications,
        private EventAnswerRepository $answers,
        private EventAnswers $eventAnswers,
        private EventAccess $access,
        private ChallengeManager $challenges,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array{
     *     missing: list<array{requirement: Requirement, side: Side|null}>,
     *     suggestions: list<Notification>,
     *     events: list<Event>,
     *     going: list<int>,
     *     fallen_through: list<int>,
     *     sides: list<array{side: Side, on: bool, paused: bool}>,
     *     notifications: list<Notification>,
     *     visible: array<int, bool>,
     *     challenges: list<ChallengeSuggestion>
     * }
     */
    public function create(User $user): array
    {
        $going = array_map(static fn (EventAnswer $answer): Event => $answer->getEvent(), array_filter($this->answers->findComingOf([$user], $this->clock->now()), static fn (EventAnswer $answer): bool => $answer->isGoing()));
        $goingIds = array_values(array_map(static fn (Event $event): int => (int) $event->getId(), $going));
        $fallenThrough = array_values(array_intersect($goingIds, $this->notifications->findEventIds($user, NotificationType::FallenThrough)));
        // That message is shown at the event itself.
        $all = array_filter($this->notifications->findFor($user), static fn (Notification $notification): bool => NotificationType::FallenThrough !== $notification->getType() || !\in_array($notification->getEvent()->getId(), $fallenThrough, true));
        $suggestions = array_values(array_filter($all, fn (Notification $notification): bool => NotificationType::Suggestion === $notification->getType()
            && $this->eventAnswers->canAnswer($notification->getEvent())
            && $this->access->canSee($user, $notification->getEvent())
            && !$this->answers->findOneFor($user, $notification->getEvent())));
        $suggested = array_map(static fn (Notification $notification): Event => $notification->getEvent(), $suggestions);
        $latest = \array_slice(array_values(array_filter($all, static fn (Notification $notification): bool => !\in_array($notification, $suggestions, true))), 0, self::NOTIFICATIONS);
        $visible = [];
        foreach ([...$suggestions, ...$latest] as $notification) {
            $visible[(int) $notification->getId()] = $this->access->canSee($user, $notification->getEvent());
        }

        return [
            'missing' => $this->getMissing($user),
            'suggestions' => $suggestions,
            'events' => $this->getEvents($user, array_values($going), $suggested),
            'going' => $goingIds,
            'fallen_through' => $fallenThrough,
            'sides' => array_map(fn (Side $side): array => ['side' => $side, 'on' => $this->availability->isAvailable($user, $side), 'paused' => $user->isMatchingPaused()], $this->sides->getActive($user)),
            'notifications' => $latest,
            'visible' => $visible,
            'challenges' => array_values(array_filter($this->challenges->findVisible($user), static fn (ChallengeSuggestion $challenge): bool => $challenge->isOpen())),
        ];
    }

    /**
     * Everything once; only the criteria are different on each side.
     *
     * @return list<array{requirement: Requirement, side: Side|null}>
     */
    private function getMissing(User $user): array
    {
        $missing = [];
        foreach ($this->sides->getActive($user) as $side) {
            foreach ($this->availability->getMissing($user, $side) as $requirement) {
                if (Requirement::NotPaused === $requirement) {
                    continue; // nothing the user can do
                }
                $own = Requirement::Criteria === $requirement ? $side : null;
                $missing[$requirement->value.$own?->value] = ['requirement' => $requirement, 'side' => $own];
            }
        }

        return array_values($missing);
    }

    /**
     * All the user is going to, filled up with other coming ones.
     *
     * @param list<Event> $going
     * @param list<Event> $suggested shown above already
     *
     * @return list<Event>
     */
    private function getEvents(User $user, array $going, array $suggested): array
    {
        $events = $going;
        foreach ($this->access->findComing($user) as $event) {
            if (\count($events) >= self::EVENTS) {
                break;
            }
            if (!\in_array($event, $events, true) && !\in_array($event, $suggested, true)) {
                $events[] = $event;
            }
        }
        usort($events, static fn (Event $a, Event $b): int => $a->getStartsAt() <=> $b->getStartsAt());

        return $events;
    }
}
