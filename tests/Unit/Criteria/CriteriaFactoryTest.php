<?php

declare(strict_types=1);

namespace App\Tests\Unit\Criteria;

use App\Age\AgeRule;
use App\Criteria\CriteriaFactory;
use App\Entity\User;
use App\Enum\Side;
use Codeception\Attribute\DataProvider;
use Codeception\Test\Unit;
use Symfony\Component\Clock\MockClock;

final class CriteriaFactoryTest extends Unit
{
    #[DataProvider('ages')]
    public function testDefaultAges(string $birth, int $min, int $max): void
    {
        $factory = new CriteriaFactory(new AgeRule(new MockClock('2026-12-22 12:00')));
        $criteria = $factory->create(new User('a@example.com', new \DateTimeImmutable($birth), new \DateTimeImmutable()), Side::Orbit);
        $this->assertSame([$min, $max], [$criteria->getMinAge(), $criteria->getMaxAge()]);
    }

    /** @return iterable<string, array{string, int, int}> */
    public static function ages(): iterable
    {
        yield '36' => ['1990-05-15', 31, 41];
        yield '19: never below 18' => ['2007-05-15', 18, 24];
        yield '97: never above 99' => ['1929-05-15', 92, 99];
        yield '110' => ['1916-05-15', 99, 99];
    }
}
