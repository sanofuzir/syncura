<?php

declare(strict_types=1);

namespace App\Meeting;

use App\Availability\Availability;
use App\Entity\Attempt;
use App\Entity\Event;
use App\Entity\EventAnswer;
use App\Entity\User;
use App\Enum\AttemptStatus;
use App\Enum\NotificationType;
use App\Notification\Notifier;
use App\Repository\AttemptRepository;
use App\Repository\EventAnswerRepository;
use App\Repository\EventRepository;
use App\Suggestion\AttemptManager;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * "Did you meet someone you'd like to see again?" Everybody who was going is asked. A hidden match is confirmed only
 * when both entered each other's code. Whatever else happens stays secret, also that a code was wrong.
 */
final readonly class MeetingManager
{
    public const MAX_CODES = 3;

    public function __construct(
        private EventRepository $events,
        private EventAnswerRepository $answers,
        private AttemptRepository $attempts,
        private AttemptManager $attemptManager,
        private Availability $availability,
        private Notifier $notifier,
        private LockFactory $locks,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /** Whether this user can answer the question now. */
    public function isOpenFor(User $user, Event $event): bool
    {
        $now = $this->clock->now();

        return $event->isPublished() && $event->getQuestionFrom() <= $now && $now < $event->getQuestionUntil() && $this->answers->isGoing($user, $event);
    }

    /**
     * Replaces what the user entered before.
     *
     * @param array<string|null> $codes as typed
     *
     * @return bool whether this confirmed a match
     */
    public function save(User $user, Event $event, array $codes): bool
    {
        if (!$this->isOpenFor($user, $event)) {
            throw new \DomainException('The question is closed.');
        }
        // One after the other, so two answers at the same moment confirm the match exactly once.
        $lock = $this->locks->createLock('meeting-'.$event->getId(), 30);
        $lock->acquire(true);
        try {
            $answer = $this->answers->findOneFor($user, $event);
            \assert(null !== $answer); // isOpenFor() checked it
            $codes = array_values(array_unique(array_filter(array_map(CodeGenerator::normalize(...), $codes))));
            $answer->setMetCodes(\array_slice($codes, 0, self::MAX_CODES));
            $this->entityManager->flush();
            foreach ($this->attempts->findSentTo($user, $event) as $attempt) {
                if (AttemptStatus::Met === $attempt->getStatus() && !$attempt->getMatch()->getOther($user)->isBlocked() && $this->chosenEachOther($attempt)) {
                    $this->confirm($attempt);

                    return true;
                }
            }

            return false;
        } finally {
            $lock->release();
        }
    }

    /** Asks everybody who was going, matched or not. */
    public function ask(): void
    {
        $now = $this->clock->now();
        foreach ($this->events->findNotAsked($now) as $event) {
            if ($event->getQuestionFrom() <= $now) {
                $event->setAskedAt($now);
                $this->notifier->tell(NotificationType::Question, $event, array_map(static fn (EventAnswer $answer): User => $answer->getUser(), $this->answers->findGoingTo($event)));
            }
        }
    }

    /** The 7 days are over: the match goes on with another event. */
    public function close(): void
    {
        foreach ($this->attempts->findBy(['status' => AttemptStatus::Met]) as $attempt) {
            if ($attempt->getEvent()->getQuestionUntil() <= $this->clock->now()) {
                $this->attemptManager->finish($attempt, AttemptStatus::NotConfirmed);
            }
        }
    }

    private function chosenEachOther(Attempt $attempt): bool
    {
        [$first, $second] = array_map(fn (User $user): ?EventAnswer => $this->answers->findOneFor($user, $attempt->getEvent()), $attempt->getMatch()->getUsers());

        return $first && $second && $first->hasMet($second) && $second->hasMet($first);
    }

    private function confirm(Attempt $attempt): void
    {
        $match = $attempt->getMatch();
        $this->attemptManager->confirm($attempt);
        foreach ($match->getUsers() as $user) {
            $this->availability->switchOff($user, $match->getSide());
        }
        $this->notifier->tell(NotificationType::Confirmed, $attempt->getEvent(), $match->getUsers());
    }
}
