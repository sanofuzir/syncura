<?php

declare(strict_types=1);

namespace App\Age;

use Psr\Clock\ClockInterface;

/**
 * The one place that decides who is old enough. SynCura is strictly 18+.
 */
final readonly class AgeRule
{
    public const MINIMUM = 18;
    public const MAXIMUM = 120;

    private const TIMEZONE = 'Europe/Ljubljana';

    public function __construct(private ClockInterface $clock)
    {
    }

    public function isAdult(\DateTimeImmutable $dateOfBirth): bool
    {
        // PHP moves 29 February to 1 March in a year without that day, which is the rule we want.
        return $dateOfBirth->modify('+'.self::MINIMUM.' years')->format('Y-m-d') <= $this->today();
    }

    /** Whether the date can be real: not in the future and not of someone older than MAXIMUM. */
    public function isPlausible(\DateTimeImmutable $dateOfBirth): bool
    {
        return $dateOfBirth->format('Y-m-d') <= $this->today()
            && $dateOfBirth->modify('+'.(self::MAXIMUM + 1).' years')->format('Y-m-d') > $this->today();
    }

    /** In full years. */
    public function getAge(\DateTimeImmutable $dateOfBirth): int
    {
        return (new \DateTimeImmutable($dateOfBirth->format('Y-m-d')))->diff(new \DateTimeImmutable($this->today()))->y;
    }

    private function today(): string
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone(self::TIMEZONE))->format('Y-m-d');
    }
}
