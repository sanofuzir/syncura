<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\Event;
use App\Enum\EventStatus;
use App\Enum\NotificationType;
use App\Notification\Notifier;
use App\Suggestion\AttemptManager;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** What admins do with an event: draft, then published, then maybe cancelled. Never back. */
final readonly class EventManager
{
    public function __construct(private AttemptManager $attempts, private Notifier $notifier, private EntityManagerInterface $entityManager, private ClockInterface $clock)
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
        $this->notifier->tell(NotificationType::Cancelled, $event, $this->attempts->cancelFor($event));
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
}
