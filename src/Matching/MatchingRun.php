<?php

declare(strict_types=1);

namespace App\Matching;

use App\Entity\City;
use App\Entity\HiddenMatch;
use App\Enum\Side;
use App\Repository\HiddenMatchRepository;
use App\Repository\UserBlockRepository;
use App\Repository\UserSideRepository;
use App\Suggestion\AttemptManager;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Finds the matches in one city on one side: ends the ones that don't work any more, then gives everybody who is free
 * at most one person, the best pairs first, and chooses the next event for every match.
 */
final readonly class MatchingRun
{
    private const LOCK_SECONDS = 3600;

    public function __construct(
        private UserSideRepository $sides,
        private CandidateFactory $candidates,
        private Matcher $matcher,
        private MatchEnder $ender,
        private AttemptManager $attempts,
        private HiddenMatchRepository $matches,
        private UserBlockRepository $blocks,
        private EntityManagerInterface $entityManager,
        private LockFactory $locks,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return list<HiddenMatch>|null the new matches; null when another run is busy with the same city and side
     *
     * @phpstan-impure
     */
    public function runIn(City $city, Side $side): ?array
    {
        $lock = $this->locks->createLock(\sprintf('matching-%d-%s', $city->getId(), $side->value), self::LOCK_SECONDS);
        if (!$lock->acquire()) {
            return null;
        }
        try {
            $active = array_filter($this->matches->findActiveIn($city, $side), $this->ender->check(...));
            $new = $city->isOpen() ? $this->findNew($city, $side) : [];
            array_map($this->attempts->plan(...), [...$active, ...$new]);
            // Never names or addresses here.
            $this->logger->info('Matching in city {city}, {side}: {active} active, {new} new.', ['city' => $city->getId(), 'side' => $side->value, 'active' => \count($active), 'new' => \count($new)]);

            return $new;
        } finally {
            $lock->release();
        }
    }

    /** @return list<HiddenMatch> */
    private function findNew(City $city, Side $side): array
    {
        $taken = $this->matches->findTaken($side);
        $free = [];
        foreach ($this->sides->findAvailableIn($city, $side) as $user) {
            $candidate = isset($taken[(int) $user->getId()]) ? null : $this->candidates->create($user, $side);
            if ($candidate) {
                $free[] = $candidate;
            }
        }

        $new = [];
        foreach ($this->rank($free, $side) as [$a, $b, $score]) {
            [$idA, $idB] = [(int) $a->user->getId(), (int) $b->user->getId()];
            if (isset($taken[$idA]) || isset($taken[$idB])) {
                continue;
            }
            $taken[$idA] = $taken[$idB] = true;
            $new[] = $match = new HiddenMatch($a->user, $b->user, $side, $city, $score, $this->clock->now());
            $this->entityManager->persist($match);
        }
        $this->entityManager->flush();

        return $new;
    }

    /**
     * All pairs that fit, the best first. With the same score the person who has waited longest goes first.
     *
     * @param list<Candidate> $free
     *
     * @return list<array{Candidate, Candidate, int}>
     */
    private function rank(array $free, Side $side): array
    {
        $users = array_map(static fn (Candidate $candidate) => $candidate->user, $free);
        $used = $this->matches->findUsedPairs($side, $users) + $this->blocks->findPairs($users);
        $pairs = [];
        foreach ($free as $i => $a) {
            foreach (\array_slice($free, $i + 1) as $b) {
                if (!isset($used[HiddenMatchRepository::pairKey((int) $a->user->getId(), (int) $b->user->getId())])
                    && ($result = $this->matcher->compare($a, $b))->isMatch()) {
                    $pairs[] = [$a, $b, $result->score];
                }
            }
        }
        $since = static function (array $pair): array {
            $times = [$pair[0]->waitingSince, $pair[1]->waitingSince];
            sort($times);

            return $times;
        };
        usort($pairs, static fn (array $x, array $y): int => $y[2] <=> $x[2] ?: $since($x) <=> $since($y) ?: $x[0]->user->getId() <=> $y[0]->user->getId() ?: $x[1]->user->getId() <=> $y[1]->user->getId());

        return $pairs;
    }
}
