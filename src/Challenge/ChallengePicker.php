<?php

declare(strict_types=1);

namespace App\Challenge;

use App\Entity\Challenge;
use App\Entity\Event;
use App\Entity\User;
use App\Enum\ChallengeStage;
use App\Enum\Side;
use App\Repository\ChallengeRepository;
use App\Repository\ChallengeSuggestionRepository;
use App\Side\SideManager;

/**
 * Chooses from the admin's list by simple rules: stage, side, difficulty, and never the same one twice. For an event it
 * looks only at the person and the event. It must never look at a match there, or the choice could give one away.
 */
final readonly class ChallengePicker
{
    private const START = 1;
    private const DONE_FOR_NEXT = 2;
    private const USUAL_MAX = 3;

    public function __construct(private ChallengeRepository $challenges, private ChallengeSuggestionRepository $suggestions, private SideManager $sides)
    {
    }

    public function forEvent(User $user, Event $event, ChallengeStage $stage): ?Challenge
    {
        return $this->pick([$user], $stage, $this->getSides($user, $event), $this->getLevel($user));
    }

    /**
     * The first one after a confirmed match is always an easy one: its difficulty must not tell one person how many
     * challenges the other has done.
     *
     * @param list<User> $users both people, or one who asked for another one
     */
    public function forMatch(array $users, Side $side): ?Challenge
    {
        return $this->pick($users, ChallengeStage::AfterMatch, [$side], 1 === \count($users) ? $this->getLevel($users[0]) : self::START);
    }

    /** @return list<Side> the sides this person uses, as far as the event is for them */
    public function getSides(User $user, Event $event): array
    {
        return array_values(array_filter($this->sides->getActive($user), $event->isFor(...)));
    }

    private function getLevel(User $user): int
    {
        return min(self::START + intdiv($this->suggestions->countDone($user), self::DONE_FOR_NEXT), $user->wantsHarderChallenges() ? Challenge::MAX_DIFFICULTY : self::USUAL_MAX);
    }

    /**
     * As hard as allowed, or the next easier one. By chance when there are more.
     *
     * @param list<User> $users
     * @param list<Side> $sides
     */
    private function pick(array $users, ChallengeStage $stage, array $sides, int $level): ?Challenge
    {
        $all = $this->challenges->findNew($users, $stage, $sides, $level);
        $best = array_values(array_filter($all, static fn (Challenge $challenge): bool => $challenge->getDifficulty() === $all[0]->getDifficulty()));

        return $best ? $best[array_rand($best)] : null;
    }
}
