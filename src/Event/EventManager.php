<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\Event;
use App\Entity\EventAnswer;
use App\Entity\User;
use App\Enum\EventStatus;
use App\Enum\NotificationType;
use App\Notification\Notifier;
use App\Repository\EventAnswerRepository;
use App\Repository\NotificationRepository;
use App\Suggestion\AttemptManager;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** What admins do with an event: draft, then published, then maybe cancelled. Never back. */
final readonly class EventManager
{
    public function __construct(private AttemptManager $attempts, private Notifier $notifier, private NotificationRepository $notifications, private EventAnswerRepository $answers, private EntityManagerInterface $entityManager, private ClockInterface $clock)
    {
    }

    public function canPublish(Event $event): bool
    {
        return $event->isDraft() && !$event->hasStarted($this->clock->now());
    }

    public function publish(Event $event): void
    {
        if (!$this->canPublish($event)) {
            throw new \DomainException('Only a draft that hasn’t started can be published.');
        }
        $event->setStatus(EventStatus::Published);
        $this->entityManager->flush();
    }

    public function canCancel(Event $event): bool
    {
        return $event->isPublished() && !$event->hasStarted($this->clock->now());
    }

    public function cancel(Event $event): void
    {
        if (!$this->canCancel($event)) {
            throw new \DomainException('Only a published event that hasn’t started can be cancelled.');
        }
        $event->setStatus(EventStatus::Cancelled);
        $this->entityManager->flush();
        $this->attempts->cancelFor($event);
        $users = [];
        foreach ([...$this->notifications->findStillAsked($event), ...$this->getGoing($event)] as $user) {
            $users[$user->getId()] = $user;
        }
        $this->notifier->tell(NotificationType::Cancelled, $event, $users);
    }

    /** Saves a changed event and tells everybody who is going when it is at another time or place. */
    public function update(Event $event): void
    {
        $old = $this->entityManager->getUnitOfWork()->getOriginalEntityData($event);
        $moved = $old['localStart'] != $event->getLocalStart() || $old['localEnd'] != $event->getLocalEnd();
        if ($moved) {
            foreach ($this->answers->findGoingTo($event) as $answer) {
                $answer->setRemindedAt(null);
            }
        }
        $this->entityManager->flush();
        if ($event->isPublished() && ($moved || $old['venue'] !== $event->getVenue())) {
            $this->notifier->tell(NotificationType::Changed, $event, $this->getGoing($event));
        }
    }

    /** Drafts at any time, published events until they start. What has happened stays as it was. */
    public function canEdit(Event $event): bool
    {
        return $event->isDraft() || $this->canCancel($event);
    }

    /** A published event can have answers, so it is cancelled instead. */
    public function canDelete(Event $event): bool
    {
        return $event->isDraft();
    }

    /** @return list<User> */
    private function getGoing(Event $event): array
    {
        return array_map(static fn (EventAnswer $answer): User => $answer->getUser(), $this->answers->findGoingTo($event));
    }
}
