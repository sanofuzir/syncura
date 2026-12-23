<?php

declare(strict_types=1);

namespace App\Dev;

use App\Enum\Gender;
use App\Enum\Goal;
use App\Enum\Side;

/** One made-up user of the demo data. */
final readonly class DemoPerson
{
    /**
     * @param list<Side>         $sides
     * @param list<string>       $languages
     * @param list<string>       $interests   names; the first two are also the user's first wish and its alternative
     * @param array{int, int}    $ages        looked for
     * @param list<Gender>       $genders     looked for, Soulmate only
     * @param array<string,Goal> $goals       by side
     * @param string             $verified    a date in the past: expired; empty: never verified
     */
    public function __construct(
        public string $email,
        public string $name,
        public int $age,
        public Gender $gender,
        public string $city,
        public array $sides,
        public array $languages,
        public array $interests,
        public array $ages,
        public array $genders,
        public array $goals,
        public string $verified = '+1 year',
        public bool $available = true,
    ) {
    }
}
