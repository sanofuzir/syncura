<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\Event;
use App\Entity\EventAnswer;
use App\Entity\User;
use App\Enum\NotificationType;
use App\Meeting\CodeGenerator;
use App\Notification\Notifier;
use App\Repository\EventAnswerRepository;
use App\Suggestion\AttemptManager;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Going or not going, and the reminder. What it means for a hidden match stays inside AttemptManager. */
final readonly class EventAnswers
{
    private const REMIND = '+24 hours';

    public function __construct(
        private EventAnswerRepository $answers,
        private CodeGenerator $codes,
        private AttemptManager $attempts,
        private Notifier $notifier,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /** Until the event starts. */
    public function canAnswer(Event $event): bool
    {
        return $event->isPublished() && !$event->hasStarted($this->clock->now());
    }

    public function answer(User $user, Event $event, bool $going): void
    {
        if (!$this->canAnswer($event)) {
            throw new \DomainException('It is too late to answer.');
        }
        $answer = $this->answers->findOneFor($user, $event);
        if ($answer) {
            $answer->answer($going, $this->clock->now());
        } else {
            $answer = new EventAnswer($user, $event, $going, $this->clock->now());
            $this->entityManager->persist($answer);
        }
        if ($going && null === $answer->getCode()) {
            $answer->setCode($this->codes->generate($event));
        }
        $this->entityManager->flush();
        $this->attempts->answered($user, $event);
    }

    /** Only people who said yes more than a day ahead: the others have just seen the event. */
    public function remind(): void
    {
        $now = $this->clock->now();
        $events = $users = [];
        foreach ($this->answers->findToRemind($now, $now->modify(self::REMIND)) as $answer) {
            $answer->setRemindedAt($now);
            $event = $answer->getEvent();
            if ($answer->getAnsweredAt()->modify(self::REMIND) <= $event->getStartsAt()) {
                $events[$event->getId()] = $event;
                $users[$event->getId()][] = $answer->getUser();
            }
        }
        $this->entityManager->flush();
        foreach ($events as $id => $event) {
            $this->notifier->tell(NotificationType::Reminder, $event, $users[$id]);
        }
    }
}
