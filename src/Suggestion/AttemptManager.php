<?php

declare(strict_types=1);

namespace App\Suggestion;

use App\Entity\Attempt;
use App\Entity\Event;
use App\Entity\HiddenMatch;
use App\Entity\User;
use App\Enum\AttemptStatus;
use App\Enum\MatchStatus;
use App\Matching\MatchEnder;
use App\Notification\Notifier;
use App\Repository\AttemptRepository;
use App\Repository\EventAnswerRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Plans, sends and ends the attempts of the hidden matches. */
final readonly class AttemptManager
{
    /** Local time in the city. */
    private const SEND_TIME = '10:00';
    /** From the last event, or from a no, to the next suggestion. */
    private const PAUSE = '+7 days';
    /** Before the start: without both answers by then, the attempt ends. */
    private const ANSWER_UNTIL = '+24 hours';

    public function __construct(
        private EventPicker $picker,
        private AttemptRepository $attempts,
        private EventAnswerRepository $answers,
        private MatchEnder $ender,
        private Notifier $notifier,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /** Chooses the next event of a match, if it is time for one. Both people are told later, at the same moment. */
    public function plan(HiddenMatch $match): ?Attempt
    {
        if (!$match->isActive() || $this->attempts->findOpenOf($match)) {
            return null;
        }
        $sendAt = $this->getNextSendTime($match);
        if ($sendAt < $this->getEarliestNext($match)) {
            return null;
        }
        $event = $this->picker->pick($match, $sendAt);
        $match->setNoEventSince($event ? null : ($match->getNoEventSince() ?? $this->clock->now()));
        $attempt = $event ? new Attempt($match, $event, $sendAt) : null;
        if ($attempt) {
            $this->entityManager->persist($attempt);
        }
        $this->entityManager->flush();

        return $attempt;
    }

    /**
     * Sends the planned suggestions whose time has come.
     *
     * @param bool $all also the ones that should wait
     *
     * @return int how many
     */
    public function sendDue(bool $all = false): int
    {
        $sent = 0;
        foreach ($this->attempts->findDue($all ? $this->clock->now()->modify('+2 days') : $this->clock->now()) as $attempt) {
            $sent += (int) $this->send($attempt);
        }

        return $sent;
    }

    /** The event is over and both were going. */
    public function endEvents(): void
    {
        foreach ($this->attempts->findOpenEndedBefore($this->clock->now()) as $attempt) {
            $attempt->meet();
            $attempt->getMatch()->setStatus(MatchStatus::Met);
        }
        $this->entityManager->flush();
    }

    /** Only through App\Meeting\MeetingManager. */
    public function confirm(Attempt $attempt): void
    {
        $attempt->finish(AttemptStatus::Confirmed, $this->clock->now());
        $attempt->getMatch()->confirm($this->clock->now());
        $this->entityManager->flush();
    }

    /** The match goes on without this event. */
    public function finish(Attempt $attempt, AttemptStatus $status): void
    {
        $attempt->finish($status, $this->clock->now());
        $attempt->getMatch()->setStatus(MatchStatus::Found);
        $this->entityManager->flush();
    }

    /** Somebody answered or changed their answer. Nobody is told what it changes. */
    public function answered(User $user, Event $event): void
    {
        foreach ($this->attempts->findSentTo($user, $event) as $attempt) {
            $match = $attempt->getMatch();
            $answers = array_map(fn (User $person): ?bool => $this->answers->findOneFor($person, $event)?->isGoing(), $match->getUsers());
            if (AttemptStatus::Open === $attempt->getStatus() && \in_array(false, $answers, true)) {
                $this->finish($attempt, AttemptStatus::Declined);
            } elseif (AttemptStatus::Declined === $attempt->getStatus() && [true, true] === $answers && $match->isActive() && !$this->attempts->findOpenOf($match)) {
                $attempt->reopen();
                $match->setStatus(MatchStatus::EventSuggested);
                $this->entityManager->flush();
            }
        }
    }

    /** Ends the attempts that don't have both answers in time. */
    public function endUnanswered(): void
    {
        foreach ($this->attempts->findOpenStartingBefore($this->clock->now()->modify(self::ANSWER_UNTIL)) as $attempt) {
            foreach ($attempt->getMatch()->getUsers() as $user) {
                if (!$this->answers->findOneFor($user, $attempt->getEvent())) {
                    $this->finish($attempt, AttemptStatus::NoAnswer);

                    break;
                }
            }
        }
    }

    /**
     * The event is cancelled. It doesn't count towards the limit and the next suggestion can come at once.
     *
     * @return list<User> the people who know about the suggestion
     */
    public function cancelFor(Event $event): array
    {
        $users = [];
        foreach ($this->attempts->findOpenFor($event) as $attempt) {
            $sent = null !== $attempt->getSentAt();
            $this->finish($attempt, $sent ? AttemptStatus::Cancelled : AttemptStatus::Stopped);
            if ($sent) {
                array_push($users, ...$attempt->getMatch()->getUsers());
            }
        }

        return $users;
    }

    /** Things can have changed since the night, so everything is checked again. */
    private function send(Attempt $attempt): bool
    {
        if (!$this->ender->check($attempt->getMatch())) {
            return false; // that ended the attempt too
        }
        $event = $attempt->getEvent();
        if (!$event->isPublished() || $event->getStartsAt() < $this->clock->now()->modify(EventPicker::SOONEST) || !$this->picker->isFree($attempt->getMatch(), $event)) {
            $this->finish($attempt, AttemptStatus::Stopped);

            return false;
        }
        $attempt->send($this->clock->now());
        $attempt->getMatch()->setStatus(MatchStatus::EventSuggested);
        $this->notifier->suggest($attempt); // saves everything together

        return true;
    }

    private function getNextSendTime(HiddenMatch $match): \DateTimeImmutable
    {
        $now = $this->clock->now()->setTimezone(new \DateTimeZone($match->getCity()->getTimezone()));
        $next = $now->modify(self::SEND_TIME);

        return ($next > $now ? $next : $next->modify('+1 day'))->setTimezone(new \DateTimeZone('UTC'));
    }

    private function getEarliestNext(HiddenMatch $match): ?\DateTimeImmutable
    {
        $counted = array_filter($this->attempts->findOf($match), static fn (Attempt $attempt): bool => $attempt->counts());
        $last = end($counted) ?: null;

        return match ($last?->getStatus()) {
            null => null,
            AttemptStatus::Declined => $last->getFinishedAt()?->modify(self::PAUSE),
            default => $last->getEvent()->getEndsAt()?->modify(self::PAUSE),
        };
    }
}
