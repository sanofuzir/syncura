<?php

declare(strict_types=1);

namespace App\Suggestion;

use App\Entity\Attempt;
use App\Entity\Event;
use App\Entity\HiddenMatch;
use App\Enum\AttemptStatus;
use App\Enum\MatchStatus;
use App\Matching\MatchEnder;
use App\Repository\AttemptRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Plans, sends and ends the attempts of the hidden matches. */
final readonly class AttemptManager
{
    /** Local time in the city. */
    private const SEND_TIME = '10:00';
    /** From the last event, or from a no, to the next suggestion. */
    private const PAUSE = '+7 days';

    public function __construct(
        private EventPicker $picker,
        private AttemptRepository $attempts,
        private MatchEnder $ender,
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

    /** The match goes on without this event. */
    public function finish(Attempt $attempt, AttemptStatus $status): void
    {
        $attempt->finish($status, $this->clock->now());
        $attempt->getMatch()->setStatus(MatchStatus::Found);
        $this->entityManager->flush();
    }

    /** The event is cancelled. It doesn't count towards the limit and the next suggestion can come at once. */
    public function cancelFor(Event $event): void
    {
        foreach ($this->attempts->findOpenFor($event) as $attempt) {
            $this->finish($attempt, null === $attempt->getSentAt() ? AttemptStatus::Stopped : AttemptStatus::Cancelled);
        }
    }

    /** Things can have changed since the night, so everything is checked again. */
    private function send(Attempt $attempt): bool
    {
        if (!$this->ender->check($attempt->getMatch())) {
            return false; // that ended the attempt too
        }
        $event = $attempt->getEvent();
        if (!$event->isPublished() || $event->getStartsAt() < $this->clock->now()->modify(EventPicker::SOONEST)) {
            $this->finish($attempt, AttemptStatus::Stopped);

            return false;
        }
        $attempt->send($this->clock->now());
        $attempt->getMatch()->setStatus(MatchStatus::EventSuggested);
        $this->entityManager->flush();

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
