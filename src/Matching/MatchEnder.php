<?php

declare(strict_types=1);

namespace App\Matching;

use App\Availability\AccountChanged;
use App\Consent\SensitiveConsentWithdrawn;
use App\Entity\Attempt;
use App\Entity\HiddenMatch;
use App\Entity\User;
use App\Enum\AttemptStatus;
use App\Enum\MatchEnd;
use App\Enum\MatchStatus;
use App\Repository\AttemptRepository;
use App\Repository\HiddenMatchRepository;
use App\Security\VerifiedAdultVoter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/** Ends matches. Always quietly: nobody is told, because nobody knew. */
final readonly class MatchEnder
{
    private const LONGEST = '-90 days';
    /** Suggested events without a confirmation. */
    private const MAX_ATTEMPTS = 3;

    public function __construct(
        private CandidateFactory $candidates,
        private Matcher $matcher,
        private AttemptRepository $attempts,
        private VerifiedAdultVoter $verifiedAdults,
        private HiddenMatchRepository $matches,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /** @return bool whether the match goes on */
    public function check(HiddenMatch $match): bool
    {
        if (MatchStatus::Met === $match->getStatus()) {
            // They can still confirm it, also when they aren't available for somebody new.
            foreach ($match->getUsers() as $user) {
                if ($user->isBlocked() || $user->isMatchingPaused() || !$this->verifiedAdults->isVerifiedAdult($user)) {
                    $this->end($match, MatchEnd::Unavailable);
                }
            }

            return $match->isActive();
        }
        [$first, $second] = array_map(fn (User $user): ?Candidate => $this->candidates->create($user, $match->getSide()), $match->getUsers());
        $reason = match (true) {
            null === $first, null === $second => MatchEnd::Unavailable,
            $match->getFoundAt() <= $this->clock->now()->modify(self::LONGEST) => MatchEnd::TooOld,
            $this->hasNoTriesLeft($match) => MatchEnd::TooManyTries,
            // Only the main criteria: a lower score doesn't end a match.
            $first->cityId !== $match->getCity()->getId(), !$this->matcher->compare($first, $second)->fits => MatchEnd::NoLongerFits,
            default => null,
        };
        if (null !== $reason) {
            $this->end($match, $reason);
        }

        return $match->isActive();
    }

    public function end(HiddenMatch $match, MatchEnd $reason): void
    {
        $this->attempts->findOpenOf($match)?->finish(AttemptStatus::Stopped, $this->clock->now());
        $match->end($reason, $this->clock->now());
        $this->entityManager->flush();
    }

    private function hasNoTriesLeft(HiddenMatch $match): bool
    {
        $attempts = $this->attempts->findOf($match);

        return \count(array_filter($attempts, static fn (Attempt $attempt): bool => $attempt->counts())) >= self::MAX_ATTEMPTS
            && [] === array_filter($attempts, static fn (Attempt $attempt): bool => $attempt->isOpen());
    }

    /** Blocked or paused: at once, not only at night. */
    #[AsEventListener]
    public function onAccountChange(AccountChanged $event): void
    {
        if ($event->user->isBlocked() || $event->user->isMatchingPaused()) {
            $this->endAllOf($event->user);
        }
    }

    /** At once, not only at night: without the consent we may not use the answers any more. */
    #[AsEventListener]
    public function onWithdrawal(SensitiveConsentWithdrawn $event): void
    {
        $this->endAllOf($event->user);
    }

    private function endAllOf(User $user): void
    {
        foreach ($this->matches->findActiveOf($user) as $match) {
            $this->end($match, MatchEnd::Unavailable);
        }
    }
}
