<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Age\AgeRule;
use Codeception\Attribute\DataProvider;
use Codeception\Test\Unit;
use Symfony\Component\Clock\MockClock;

final class AgeRuleTest extends Unit
{
    #[DataProvider('births')]
    public function testAdult(string $now, string $birth, bool $adult): void
    {
        $this->assertSame($adult, $this->rule($now)->isAdult(new \DateTimeImmutable($birth)));
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function births(): iterable
    {
        yield '17' => ['2026-12-22 12:00', '2009-01-01', false];
        yield '18 today' => ['2026-12-22 12:00', '2008-12-22', true];
        yield '18 tomorrow' => ['2026-12-22 12:00', '2008-12-23', false];
        yield 'born 29 February, on 28 February' => ['2026-02-28 12:00', '2008-02-29', false];
        yield 'born 29 February, on 1 March' => ['2026-03-01 12:00', '2008-02-29', true];
        // 23:30 UTC on the 21st is already the 22nd in Ljubljana.
        yield 'today is the day in Ljubljana' => ['2026-12-21 23:30', '2008-12-22', true];
    }

    public function testAgeInFullYears(): void
    {
        $rule = $this->rule('2026-12-22 12:00');
        $this->assertSame(36, $rule->getAge(new \DateTimeImmutable('1990-12-22')));
        $this->assertSame(35, $rule->getAge(new \DateTimeImmutable('1990-12-23')));
    }

    public function testOldestAndFuture(): void
    {
        $rule = $this->rule('2026-12-22 12:00');
        $this->assertTrue($rule->isPlausible(new \DateTimeImmutable('1905-12-23')), 'still 120');
        $this->assertFalse($rule->isPlausible(new \DateTimeImmutable('1905-12-22')), '121 today');
        $this->assertFalse($rule->isPlausible(new \DateTimeImmutable('2026-12-23')), 'tomorrow');
    }

    private function rule(string $nowUtc): AgeRule
    {
        return new AgeRule(new MockClock($nowUtc, 'UTC'));
    }
}
