<?php

declare(strict_types=1);

namespace App\Tests\Unit\Matching;

use App\Availability\Availability;
use App\Entity\SearchCriteria;
use App\Entity\User;
use App\Enum\Gender;
use App\Enum\Goal;
use App\Enum\Side;
use App\Matching\Candidate;
use App\Matching\Comparison;
use App\Matching\Matcher;
use App\Tests\Support\UnitTester;
use Codeception\Attribute\DataProvider;
use Codeception\Test\Unit;

final class MatcherTest extends Unit
{
    private const HIKING = 1;
    private const CYCLING = 2;
    private const COOKING = 3;
    private const YOGA = 4;

    protected UnitTester $tester;

    public function testMutualFit(): void
    {
        $result = $this->compare($this->person(), $this->person(gender: Gender::Man, genders: [Gender::Woman]));
        $this->assertTrue($result->isMatch());
        // Same goal 40, no wishes: half of 40, three shared interests 20.
        $this->assertSame(80, $result->score);
        $this->assertStringContainsString('goal 40, wishes 20, interests 20', $result->reasons[0]);
    }

    /** @param array<string, mixed> $other what is different about the second person, who otherwise fits */
    #[DataProvider('oneSided')]
    public function testOneSideIsNotEnough(array $other, string $reason): void
    {
        $a = $this->person();
        $b = $this->person(...$other + ['gender' => Gender::Man, 'genders' => [Gender::Woman]]);
        foreach ([$this->compare($a, $b), $this->compare($b, $a)] as $result) {
            $this->assertFalse($result->fits);
            $this->assertFalse($result->isMatch());
            $this->assertSame(0, $result->score);
            $this->assertCount(1, $result->reasons);
        }
        $this->assertSame([$reason], $this->compare($a, $b)->reasons);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function oneSided(): iterable
    {
        yield 'too old for the first' => [['age' => 48], 'second isn’t the age the first looks for'];
        yield 'one year too old' => [['age' => 41], 'second isn’t the age the first looks for'];
        yield 'looks for somebody younger' => [['ages' => [20, 34]], 'first isn’t the age the second looks for'];
        yield 'wrong gender' => [['gender' => Gender::NonBinary], 'second isn’t the gender the first looks for'];
        yield 'no gender' => [['gender' => null], 'second isn’t the gender the first looks for'];
        yield 'looks for another gender' => [['genders' => [Gender::Man]], 'first isn’t the gender the second looks for'];
        yield 'another city' => [['cityId' => 2], 'different cities'];
        yield 'no common language' => [['languages' => ['de']], 'no common language'];
    }

    public function testTheAgeLimitsAreIncluded(): void
    {
        foreach ([30, 40] as $age) {
            $this->assertTrue($this->compare($this->person(), $this->person(age: $age, gender: Gender::Man, genders: [Gender::Woman]))->fits);
        }
    }

    public function testOrbitAsksNoGender(): void
    {
        $this->assertTrue($this->compare($this->person(Side::Orbit, gender: null), $this->person(Side::Orbit, gender: null))->isMatch());
    }

    public function testSoulmateNeverMeetsOrbit(): void
    {
        $result = $this->compare($this->person(genders: Gender::cases()), $this->person(Side::Orbit, genders: Gender::cases()));
        $this->assertFalse($result->fits);
        $this->assertSame(['different sides'], $result->reasons);
    }

    public function testNobodyMatchesThemselves(): void
    {
        $person = $this->person(Side::Orbit);
        $this->assertFalse($this->compare($person, $person)->fits);
    }

    /** @param list<list<string>> $wishes */
    #[DataProvider('wishes')]
    public function testAnAlternativeCountsLess(array $wishes, int $expected): void
    {
        $a = $this->person(Side::Orbit, preferences: $wishes);
        // The other one has no wishes and gets 80, so the lower score is the one we look at.
        $b = $this->person(Side::Orbit, interests: [self::HIKING, self::CYCLING, self::COOKING], about: ['time' => ['time:weekends']]);
        $this->assertSame(min(80, 60 + $expected), $this->compare($a, $b)->score);
        $this->assertSame(min(80, 60 + $expected), $this->compare($b, $a)->score, 'the order of the two makes no difference');
        $this->assertStringContainsString("wishes $expected,", $this->compare($a, $b)->reasons[0]);
    }

    /** @return iterable<string, array{list<list<string>>, int}> */
    public static function wishes(): iterable
    {
        $hiking = 'interest:'.self::HIKING;
        $yoga = 'interest:'.self::YOGA;
        yield 'no wishes: half' => [[], 20];
        yield 'first choice' => [[[$hiking]], 40];
        yield 'first alternative' => [[[$yoga, $hiking]], 24];
        yield 'second alternative' => [[[$yoga, 'time:evenings', $hiking]], 12];
        yield 'nothing fits' => [[[$yoga, 'time:evenings']], 0];
        yield 'the first one that fits counts' => [[[$hiking, 'time:weekends']], 40];
        yield 'an answer' => [[['time:weekends']], 40];
        yield 'average of two wishes' => [[[$hiking], [$yoga]], 20];
    }

    public function testGoals(): void
    {
        $score = fn (Goal $a, Goal $b): int => $this->compare($this->person(goal: $a), $this->person(gender: Gender::Man, genders: [Gender::Woman], goal: $b))->score;
        $this->assertSame(80, $score(Goal::LongTerm, Goal::LongTerm));
        $this->assertSame(80, $score(Goal::LongTerm, Goal::Open));
        $this->assertSame(80, $score(Goal::Open, Goal::Dating));
        $this->assertSame(40, $score(Goal::LongTerm, Goal::Dating), 'lower, but still possible');
    }

    public function testBelowTheLowestScoreIsNoMatch(): void
    {
        // Different goals, no wishes, two of three interests: 0 + 20 + 13.
        $result = $this->compare($this->person(Side::Orbit, goal: Goal::Sport), $this->person(Side::Orbit, goal: Goal::Culture, interests: [self::HIKING, self::CYCLING, self::YOGA]));
        $this->assertTrue($result->fits);
        $this->assertSame(33, $result->score);
        $this->assertFalse($result->isMatch());
    }

    public function testUsersHaveToBeAvailable(): void
    {
        $a = $this->tester->haveReadyUser(Side::Orbit, 'a@example.com');
        $b = $this->tester->haveReadyUser(Side::Orbit, 'b@example.com');
        $matcher = $this->tester->grabService(Matcher::class);
        $availability = $this->tester->grabService(Availability::class);
        $availability->switchOn($a, Side::Orbit);
        $this->assertSame(['not available on this side'], $matcher->compareUsers($a, $b, Side::Orbit)->reasons);
        $availability->switchOn($b, Side::Orbit);
        $this->assertTrue($matcher->compareUsers($a, $b, Side::Orbit)->isMatch());
        $this->assertFalse($matcher->compareUsers($a, $b, Side::Soulmate)->fits);
    }

    private function compare(Candidate $a, Candidate $b): Comparison
    {
        return $this->tester->grabService(Matcher::class)->compare($a, $b);
    }

    /**
     * @param array{int, int}                     $ages
     * @param list<Gender>                        $genders
     * @param list<string>                        $languages
     * @param list<int>                           $interests
     * @param list<list<string>>                  $preferences
     * @param array<string, string|list<string>>  $about
     */
    private function person(
        Side $side = Side::Soulmate,
        int $age = 35,
        ?Gender $gender = Gender::Woman,
        array $ages = [30, 40],
        array $genders = [Gender::Man],
        int $cityId = 1,
        array $languages = ['sl', 'en'],
        array $interests = [self::HIKING, self::CYCLING, self::COOKING],
        array $preferences = [],
        array $about = [],
        ?Goal $goal = null,
    ): Candidate {
        $user = new User('person@example.com', new \DateTimeImmutable('1990-01-01'), new \DateTimeImmutable());
        $criteria = new SearchCriteria($user, $side, ...$ages);
        $criteria->setGenders($genders);
        $criteria->setGoal($goal ?? Goal::for($side)[0]);
        $criteria->setPreferences($preferences);
        $criteria->setAbout($about);

        return new Candidate($user, $side, $cityId, $age, $gender, $languages, $interests, $criteria, new \DateTimeImmutable());
    }
}
