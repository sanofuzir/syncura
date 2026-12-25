<?php

declare(strict_types=1);

namespace App\Matching;

use App\Entity\User;
use App\Enum\Gender;
use App\Enum\Goal;
use App\Enum\Side;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

/**
 * Decides whether two people fit each other. Always mutual: A has to fit what B is looking for and B what A is looking
 * for. The main criteria decide, the goal and the wishes only change the score. Plain rules, numbers in MatchingRules.
 */
#[Autoconfigure(public: true)] // until the matching run uses it
final readonly class Matcher
{
    public function __construct(private CandidateFactory $candidates)
    {
    }

    public function compareUsers(User $a, User $b, Side $side): Comparison
    {
        $first = $this->candidates->create($a, $side);
        $second = $this->candidates->create($b, $side);
        if (null === $first || null === $second) {
            return new Comparison(false, 0, ['not available on this side']);
        }

        return $this->compare($first, $second);
    }

    public function compare(Candidate $a, Candidate $b): Comparison
    {
        $problems = $this->findProblems($a, $b);
        if ([] !== $problems) {
            return new Comparison(false, 0, $problems);
        }
        [$forA, $reasonsA] = $this->score($a, $b);
        [$forB, $reasonsB] = $this->score($b, $a);

        // The lower one, so it has to be good for both.
        return new Comparison(true, min($forA, $forB), ["first: $forA ($reasonsA)", "second: $forB ($reasonsB)"]);
    }

    /** @return list<string> */
    private function findProblems(Candidate $a, Candidate $b): array
    {
        return array_keys(array_filter([
            'same person' => $a->user === $b->user,
            'different sides' => $a->side !== $b->side,
            'different cities' => $a->cityId !== $b->cityId,
            'no common language' => [] === array_intersect($a->languages, $b->languages),
            'second isn’t the age the first looks for' => !$this->fitsAge($a, $b),
            'first isn’t the age the second looks for' => !$this->fitsAge($b, $a),
            'second isn’t the gender the first looks for' => !$this->fitsGender($a, $b),
            'first isn’t the gender the second looks for' => !$this->fitsGender($b, $a),
        ]));
    }

    private function fitsAge(Candidate $from, Candidate $to): bool
    {
        return $to->age >= $from->criteria->getMinAge() && $to->age <= $from->criteria->getMaxAge();
    }

    private function fitsGender(Candidate $from, Candidate $to): bool
    {
        return Side::Soulmate !== $from->side || ($to->gender instanceof Gender && \in_array($to->gender, $from->criteria->getGenders(), true));
    }

    /** @return array{int, string} how good $to is for $from */
    private function score(Candidate $from, Candidate $to): array
    {
        $goals = [$from->criteria->getGoal(), $to->criteria->getGoal()];
        $goal = $goals[0] === $goals[1] || \in_array(Goal::Open, $goals, true) ? 1.0 : 0.0;

        $wishes = $from->criteria->getPreferences();
        $points = array_map(fn (array $options): float => $this->scoreWish($options, $to), $wishes);
        $preferences = [] === $points ? MatchingRules::NO_PREFERENCES : array_sum($points) / \count($points);

        $interests = min(1.0, \count(array_intersect($from->interests, $to->interests)) / MatchingRules::ENOUGH_INTERESTS);

        $parts = [
            'goal' => (int) round(MatchingRules::GOAL * $goal),
            'wishes' => (int) round(MatchingRules::PREFERENCES * $preferences),
            'interests' => (int) round(MatchingRules::INTERESTS * $interests),
        ];

        return [array_sum($parts), implode(', ', array_map(static fn (string $name, int $value): string => "$name $value", array_keys($parts), $parts))];
    }

    /** @param list<string> $options the first choice and its alternatives, in order */
    private function scoreWish(array $options, Candidate $to): float
    {
        foreach ($options as $i => $option) {
            if ($to->has($option)) {
                return MatchingRules::CHOICES[$i];
            }
        }

        return 0.0;
    }
}
