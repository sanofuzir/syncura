<?php

declare(strict_types=1);

namespace App\Challenge;

use App\Entity\AdminLog;
use App\Entity\Challenge;
use App\Entity\ChallengeSuggestion;
use App\Entity\Event;
use App\Entity\EventAnswer;
use App\Entity\HiddenMatch;
use App\Entity\User;
use App\Enum\AdminAction;
use App\Enum\ChallengeAnswer;
use App\Enum\ChallengeStage;
use App\Meeting\ConfirmedMatches;
use App\Repository\AttemptRepository;
use App\Repository\ChallengeSuggestionRepository;
use App\Repository\EventAnswerRepository;
use App\Repository\EventRepository;
use App\Repository\HiddenMatchRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Who gets which challenge, and what they did with it. Before and at an event everybody who is going gets one, matched or
 * not, so having one says nothing. Only in the app, never by email. The answer stays with the person.
 */
final readonly class ChallengeManager
{
    private const BEFORE_EVENT = '+24 hours';
    private const AFTER_MATCH = '-1 day';
    /** Older matches than this don't get one any more, e.g. when an admin switches on the first challenges. */
    private const MATCH_TOO_OLD = '-8 days';

    public function __construct(
        private ChallengePicker $picker,
        private ChallengeSuggestionRepository $suggestions,
        private EventRepository $events,
        private EventAnswerRepository $answers,
        private HiddenMatchRepository $matches,
        private AttemptRepository $attempts,
        private ConfirmedMatches $confirmed,
        private LockFactory $locks,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /** Gives everybody what is due now. Safe to run at any moment, also twice. */
    public function suggest(): void
    {
        $this->locked(function (): void {
            $now = $this->clock->now();
            foreach ($this->events->findForChallenges($now, $now->modify(self::BEFORE_EVENT)) as $event) {
                $stage = $event->hasStarted($now) ? ChallengeStage::AtEvent : ChallengeStage::BeforeEvent;
                $have = $this->suggestions->findUserIds($event, $stage);
                foreach ($this->findGoing($event) as $user) {
                    if (!isset($have[$user->getId()]) && $challenge = $this->picker->forEvent($user, $event, $stage)) {
                        $this->entityManager->persist(new ChallengeSuggestion($user, $challenge, $event, null, $now));
                    }
                }
                $this->entityManager->flush(); // or somebody with two events could get the same one twice
            }
            foreach ($this->matches->findForChallenges($now->modify(self::MATCH_TOO_OLD), $now->modify(self::AFTER_MATCH)) as $match) {
                $users = array_values(array_filter($match->getUsers(), self::canGet(...)));
                if ($users && 0 === $this->suggestions->count(['match' => $match]) && $challenge = $this->picker->forMatch($match->getUsers(), $match->getSide())) {
                    $this->give($challenge, $match, $users);
                    $this->entityManager->flush();
                }
            }
        });
    }

    /** @return list<ChallengeSuggestion> what this person can see now, open or answered */
    public function findVisible(User $user): array
    {
        return $user->wantsChallenges() ? array_values(array_filter($this->suggestions->findFor($user), $this->isVisible(...))) : [];
    }

    /** @return bool false when somebody asked for another one and there is none */
    public function answer(ChallengeSuggestion $suggestion, ChallengeAnswer $answer): bool
    {
        return $this->locked(function () use ($suggestion, $answer): bool {
            $this->entityManager->refresh($suggestion); // two clicks at the same moment
            if (ChallengeAnswer::Replaced !== $answer) {
                $suggestion->answer($answer, $this->clock->now());

                return true;
            }
            $user = $suggestion->getUser();
            $match = $suggestion->getMatch();
            $challenge = !$suggestion->canSwap() ? null
                : ($match ? $this->picker->forMatch([$user], $match->getSide()) : $this->picker->forEvent($user, $suggestion->getEvent(), $suggestion->getStage()));
            if ($challenge) {
                $this->entityManager->persist($suggestion->swap($challenge, $this->clock->now()));
            }

            return null !== $challenge;
        });
    }

    /** @return int how many people would get it now */
    public function countReceivers(Challenge $challenge, Event|HiddenMatch $target): int
    {
        return \count($target instanceof Event ? $this->findReceiversAt($challenge, $target) : $this->findReceiversOf($challenge, $target));
    }

    /** @return int how many people got it */
    public function sendToEvent(Challenge $challenge, Event $event, User $admin): int
    {
        return $this->locked(function () use ($challenge, $event, $admin): int {
            $users = $this->findReceiversAt($challenge, $event);
            foreach ($users as $user) {
                $this->entityManager->persist(new ChallengeSuggestion($user, $challenge, $event, null, $this->clock->now()));
            }
            $this->log($challenge, 'event '.$event->getId(), \count($users), $admin);

            return \count($users);
        });
    }

    /** @return int how many of the two got it */
    public function sendToMatch(Challenge $challenge, HiddenMatch $match, User $admin): int
    {
        return $this->locked(function () use ($challenge, $match, $admin): int {
            $number = $this->give($challenge, $match, $this->findReceiversOf($challenge, $match));
            $this->log($challenge, 'match '.$match->getId(), $number, $admin);

            return $number;
        });
    }

    /** @return list<User> everybody who is going, without those who had it, don't want any or don't use its side */
    private function findReceiversAt(Challenge $challenge, Event $event): array
    {
        if (!$challenge->isActive() || ChallengeStage::AfterMatch === $challenge->getStage() || !$event->isPublished()) {
            throw new \DomainException('This challenge can’t be sent to this event.');
        }

        return array_values(array_filter($this->findGoing($event), fn (User $user): bool => !$this->suggestions->hasHad($user, $challenge)
            && (null === $challenge->getSide() || \in_array($challenge->getSide(), $this->picker->getSides($user, $event), true))));
    }

    /** @return list<User> both, without who had it or doesn't want any */
    private function findReceiversOf(Challenge $challenge, HiddenMatch $match): array
    {
        if (!$challenge->isActive() || ChallengeStage::AfterMatch !== $challenge->getStage() || null === $match->getReference() || !\in_array($challenge->getSide(), [null, $match->getSide()], true)) {
            throw new \DomainException('This challenge can’t be sent to this match.');
        }
        if (!$this->attempts->findConfirmedEvent($match)) {
            return [];
        }

        return array_values(array_filter($match->getUsers(), fn (User $user): bool => self::canGet($user) && !$this->suggestions->hasHad($user, $challenge)));
    }

    private function isVisible(ChallengeSuggestion $suggestion): bool
    {
        $now = $this->clock->now();
        $event = $suggestion->getEvent();
        if ($match = $suggestion->getMatch()) {
            return null !== $this->confirmed->findOne($suggestion->getUser(), (string) $match->getReference());
        }

        return $event->isPublished() && $this->answers->isGoing($suggestion->getUser(), $event) && match ($suggestion->getStage()) {
            ChallengeStage::BeforeEvent => !$event->hasStarted($now),
            // Also for a week after it, to say how it went.
            ChallengeStage::AtEvent => $event->hasStarted($now) && $now < $event->getQuestionUntil(),
            ChallengeStage::AfterMatch => false,
        };
    }

    /** @return list<User> */
    private function findGoing(Event $event): array
    {
        return array_values(array_filter(array_map(static fn (EventAnswer $answer): User => $answer->getUser(), $this->answers->findGoingTo($event)), self::canGet(...)));
    }

    private static function canGet(User $user): bool
    {
        return $user->wantsChallenges() && !$user->isBlocked();
    }

    /** @param list<User> $users */
    private function give(Challenge $challenge, HiddenMatch $match, array $users): int
    {
        $event = $this->attempts->findConfirmedEvent($match);
        if (!$event) {
            return 0;
        }
        foreach ($users as $user) {
            $this->entityManager->persist(new ChallengeSuggestion($user, $challenge, $event, $match, $this->clock->now()));
        }

        return \count($users);
    }

    private function log(Challenge $challenge, string $target, int $people, User $admin): void
    {
        $this->entityManager->persist(new AdminLog(null, $admin, AdminAction::SendChallenge, $this->clock->now(), \sprintf('Challenge %d, %s, people: %d', $challenge->getId(), $target, $people)));
    }

    /**
     * One change after the other: a person can get a challenge only once, whoever sends it.
     *
     * @template T
     *
     * @param \Closure(): T $do
     *
     * @return T
     */
    private function locked(\Closure $do): mixed
    {
        $lock = $this->locks->createLock('challenges', 300);
        $lock->acquire(true);
        try {
            $result = $do();
            $this->entityManager->flush();

            return $result;
        } finally {
            $lock->release();
        }
    }
}
