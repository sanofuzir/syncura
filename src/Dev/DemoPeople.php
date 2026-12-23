<?php

declare(strict_types=1);

namespace App\Dev;

use App\Enum\Gender;
use App\Enum\Goal;
use App\Enum\Side;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** The fixed list of demo users: 15 Soulmate, 15 Orbit, 10 both. Every run gives the same people. */
final class DemoPeople
{
    private const SEED = 2026;
    private const NAMES = [
        'Ana', 'Luka', 'Eva', 'Marko', 'Sara', 'Jan', 'Maja', 'Nejc', 'Nina', 'Matej', 'Tina', 'Rok', 'Petra', 'Jure', 'Katja',
        'Miha', 'Lea', 'Anže', 'Klara', 'Gregor', 'Lara', 'Tomaž', 'Neža', 'Blaž', 'Iva', 'Simon', 'Zala', 'Andrej', 'Ema', 'David',
        'Julia', 'Lukas', 'Hanna', 'Felix', 'Laura', 'Paul', 'Mia', 'Jonas', 'Lena', 'Max',
    ];
    private const INTERESTS = ['Hiking', 'Cycling', 'Cooking', 'Travel', 'Cinema', 'Yoga', 'Live music', 'Reading', 'Board games', 'Museums'];

    /** @return array<string, string> pairs to look at when testing matching */
    public static function pairs(): array
    {
        return [
            'demo01 + demo02 (Soulmate)' => 'should match: each fits the other',
            'demo03 + demo04 (Soulmate)' => 'should not match: Eva fits Marko, but he is too old for her',
            'demo16 + demo17 (Orbit)' => 'should match: each fits the other',
            'demo18 + demo19 (Orbit)' => 'should not match: no language in common',
            'demo01 + demo16' => 'should never match: Soulmate and Orbit',
        ];
    }

    /** @return list<DemoPerson> */
    public static function all(): array
    {
        $random = new Randomizer(new Mt19937(self::SEED));
        $people = [];
        for ($number = 1; $number <= 40; ++$number) {
            $people[] = self::pairPerson($number) ?? self::somebody($number, $random);
        }

        return $people;
    }

    /**
     * Full profiles for the accounts of the test login (App\Dev\TestAccounts). They fit each other on both sides.
     *
     * @return array<string, DemoPerson> by account name
     */
    public static function testAccounts(): array
    {
        $goals = ['soulmate' => Goal::LongTerm, 'orbit' => Goal::Sport];

        return [
            'test-a' => new DemoPerson(TestAccounts::ACCOUNTS['test-a'][0], 'Test Alma', 34, Gender::Woman, 'Ljubljana', Side::cases(), ['sl', 'en'], ['Hiking', 'Cycling', 'Cooking'], [28, 40], [Gender::Man], $goals),
            'test-b' => new DemoPerson(TestAccounts::ACCOUNTS['test-b'][0], 'Test Boris', 36, Gender::Man, 'Ljubljana', Side::cases(), ['sl', 'de'], ['Hiking', 'Cooking', 'Travel'], [28, 40], [Gender::Woman], $goals),
        ];
    }

    private static function pairPerson(int $number): ?DemoPerson
    {
        $soulmate = [[Side::Soulmate], ['soulmate' => Goal::LongTerm]];
        $orbit = [[Side::Orbit], ['orbit' => Goal::Sport]];
        [$age, $gender, $languages, $ages, $genders, [$sides, $goals]] = match ($number) {
            1 => [34, Gender::Woman, ['sl', 'en'], [30, 42], [Gender::Man], $soulmate],
            2 => [36, Gender::Man, ['sl'], [28, 40], [Gender::Woman], $soulmate],
            3 => [31, Gender::Woman, ['sl', 'en'], [28, 38], [Gender::Man], $soulmate],
            4 => [48, Gender::Man, ['sl', 'en'], [28, 40], [Gender::Woman], $soulmate],
            16 => [29, Gender::Man, ['sl', 'en'], [24, 36], [], $orbit],
            17 => [31, Gender::Woman, ['en'], [25, 37], [], $orbit],
            18 => [30, Gender::Man, ['sl'], [24, 36], [], $orbit],
            19 => [30, Gender::Woman, ['de'], [24, 36], [], $orbit],
            default => array_fill(0, 6, null),
        } + [5 => [null, null]];
        if (null === $age) {
            return null;
        }

        return new DemoPerson(self::email($number), self::NAMES[$number - 1], $age, $gender, 'Ljubljana', $sides, $languages, ['Hiking', 'Cycling', 'Cooking'], $ages, $genders, $goals);
    }

    private static function somebody(int $number, Randomizer $random): DemoPerson
    {
        $sides = $number <= 15 ? [Side::Soulmate] : ($number <= 30 ? [Side::Orbit] : Side::cases());
        $pick = static fn (array $from): mixed => $from[$random->getInt(0, \count($from) - 1)];
        $gender = 0 === $number % 13 ? Gender::NonBinary : (0 === $number % 2 ? Gender::Man : Gender::Woman);
        $age = $random->getInt(20, 55);
        $goals = [];
        foreach ($sides as $side) {
            $goals[$side->value] = $pick(Goal::for($side));
        }
        $city = $pick(['Ljubljana', 'Ljubljana', 'Ljubljana', 'Vienna', 'Vienna', 'Berlin', 'Zagreb']);
        $own = ['Ljubljana' => 'sl', 'Vienna' => 'de', 'Berlin' => 'de', 'Zagreb' => 'hr'][$city];

        return new DemoPerson(
            self::email($number), self::NAMES[$number - 1], $age, $gender, $city, $sides,
            0 === $number % 3 ? [$own] : [$own, 'en'],
            \array_slice($random->shuffleArray(self::INTERESTS), 0, 4),
            [max(18, $age - 7), min(99, $age + 7)],
            0 === $number % 7 ? Gender::cases() : [Gender::Man === $gender ? Gender::Woman : Gender::Man],
            $goals,
            match (true) {
                0 === $number % 5 => '',
                0 === $number % 11 => '-1 week',
                default => '+1 year',
            },
            0 !== $number % 6,
        );
    }

    private static function email(int $number): string
    {
        return \sprintf('demo%02d@example.com', $number);
    }
}
