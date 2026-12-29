<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\City;
use App\Entity\Event;
use App\Entity\EventAnswer;
use App\Entity\HiddenMatch;
use App\Entity\Interest;
use App\Entity\User;
use App\Enum\MatchStatus;
use App\Enum\Side;
use App\Log\PersonalDataRemover;
use App\Matching\MatchingSchedule;
use App\Message\MatchPeople;
use App\MessageHandler\MatchPeopleHandler;
use App\Suggestion\SuggestionTasks;
use App\Tests\Support\FunctionalTester;
use App\Tests\Support\Helper\AppHelper;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Monolog\Handler\TestHandler;
use Monolog\Level;

/**
 * The whole way of two people, only through pages, with the clock moved forward. Each of them must never see a trace of the
 * other one or of a match: not on a page, in an address, an email, a notification, the export or the log. The identity check
 * is the fake one: this has to be repeated when Verita is connected.
 */
final class JourneyCest
{
    private const PEOPLE = [
        'zala' => ['name' => 'Zalazala', 'born' => '1991-03-07', 'gender' => 'woman', 'wanted' => 'man', 'bio' => 'I keep seven beehives.'],
        'bojan' => ['name' => 'Bojanbojan', 'born' => '1989-11-23', 'gender' => 'man', 'wanted' => 'woman', 'bio' => 'I restore old clocks.'],
    ];

    /** Words that would say there is somebody. Texts for everybody, such as "How it works", are not on these pages. */
    private const TELLING = ['/\bmatched with\b/i', '/\byour match (is|has said|said)\b/i', '/hidden.match/i', '/\bsaid (yes|no)\b/i', '/\bscore\b/i'];

    private TestHandler $log;

    public function _before(FunctionalTester $I): void
    {
        $I->grabService('cache.rate_limiter')->clear();
        $this->log = new TestHandler(Level::Info);
        foreach (['', '.mailer', '.messenger', '.request', '.security', '.lock'] as $channel) {
            $I->grabService('monolog.logger'.$channel)->pushHandler($this->log);
        }
        $I->haveTime('2030-01-08 12:00');
        $I->haveCity();
    }

    #[DataProvider('sides')]
    public function twoPeopleMeetAndOneLeaves(FunctionalTester $I, Example $example): void
    {
        $side = Side::from($example['side']);
        $event = $this->comeToASuggestion($I, $side);
        $this->answer($I, 'zala', $event, true);
        $this->answer($I, 'bojan', $event, true);
        $this->at($I, '2030-01-16 09:00'); // the reminder
        $this->look($I);

        // The event is over: both enter the code of the other one.
        $this->at($I, '2030-01-17 09:01');
        $this->look($I);
        $codes = ['zala' => $this->code($I, 'zala', $event), 'bojan' => $this->code($I, 'bojan', $event)];
        $this->enterCode($I, 'zala', $event, $codes['bojan']);
        $I->dontSee('Bojanbojan');
        $this->look($I);
        $this->enterCode($I, 'bojan', $event, $codes['zala']);
        $I->see('Zalazala', '[data-person]');
        $this->logIn($I, 'zala');
        $I->amOnPage('/met');
        $I->see('Bojanbojan', '[data-person]');
        $I->assertSame(MatchStatus::Confirmed, $this->match($I)->getStatus());
        // Now they know the name, and nothing else.
        $this->checkEverything($I, allowed: ['name']);

        // One of them leaves. The other one keeps the account and hears nothing.
        $before = $I->grabQueuedSubjects('bojan@example.com');
        $this->logIn($I, 'zala');
        $I->amOnPage('/settings/delete');
        $I->submitForm('main form', ['confirm_password[password]' => AppHelper::PASSWORD]);
        $I->submitForm('#delete', []);
        $I->see('Your account and your data are deleted.');
        $I->dontSeeInRepository(User::class, ['email' => 'zala@example.com']);
        $I->assertSame($before, $I->grabQueuedSubjects('bojan@example.com'));
        $this->logIn($I, 'bojan');
        foreach ($I->grabUserPages() as $page => $html) {
            $I->assertStringNotContainsString('Zalazala', $html, $page);
        }
        $this->checkLog($I);
    }

    #[DataProvider('sides')]
    public function oneSaysNo(FunctionalTester $I, Example $example): void
    {
        $event = $this->comeToASuggestion($I, Side::from($example['side']));
        $this->answer($I, 'bojan', $event, false);
        // Zala hasn't answered: nothing is said, however long it takes.
        $this->at($I, '2030-01-12 12:00');
        $this->look($I);
        $I->assertCount(0, $this->fallenThrough($I, 'zala'));
        $this->answer($I, 'zala', $event, true);
        $this->at($I, '2030-01-12 12:59');
        $I->assertCount(0, $this->fallenThrough($I, 'zala'));
        // The one agreed message, after an hour: that it fell through, not who and why (look() checks that).
        $this->at($I, '2030-01-12 13:01');
        $I->assertCount(1, $this->fallenThrough($I, 'zala'));
        $I->assertCount(0, $this->fallenThrough($I, 'bojan'));
        $this->look($I);

        // She goes, and is asked like everybody else. His code says nothing, because he isn't going.
        $this->at($I, '2030-01-17 09:01');
        $this->enterCode($I, 'zala', $event, 'ABC234');
        $I->see('Thanks, we’ve saved your answer.');
        $I->dontSeeElement('[data-person]');
        $this->at($I, '2030-01-25 12:00');
        $this->look($I);
        $I->assertCount(1, $this->fallenThrough($I, 'zala'));
        $this->logIn($I, 'zala');
        $I->amOnPage('/met');
        $I->dontSeeElement('[data-person]');
        $this->checkLog($I);
    }

    /** @return iterable<array{side: string}> */
    private function sides(): iterable
    {
        yield 'Soulmate' => ['side' => 'soulmate'];
        yield 'Orbit' => ['side' => 'orbit'];
    }

    /** Both register and do everything until both have the suggestion. */
    private function comeToASuggestion(FunctionalTester $I, Side $side): Event
    {
        foreach (array_keys(self::PEOPLE) as $who) {
            $this->join($I, $who, $side);
        }
        $event = $I->haveEvent('Jazz night', '2030-01-16 19:00', interests: ['Hiking']);
        $this->look($I);

        $I->haveTime('2030-01-09 02:00');
        $I->grabService(MatchingSchedule::class)();
        foreach ($I->grabService('messenger.transport.async')->all() as $envelope) {
            if ($envelope->getMessage() instanceof MatchPeople) {
                $I->grabService(MatchPeopleHandler::class)($envelope->getMessage());
            }
        }
        $this->match($I);
        $this->look($I); // matched, but nobody may notice
        foreach (array_keys(self::PEOPLE) as $who) {
            $I->assertSame([], array_filter($I->grabQueuedSubjects("$who@example.com"), static fn (string $subject): bool => 'An event for you on SynCura' === $subject));
        }

        $this->at($I, '2030-01-09 09:01');
        foreach (array_keys(self::PEOPLE) as $who) {
            $I->assertContains('An event for you on SynCura', $I->grabQueuedSubjects("$who@example.com"));
        }
        $this->look($I);

        return $event;
    }

    private function join(FunctionalTester $I, string $who, Side $side): void
    {
        ['name' => $name, 'born' => $born, 'gender' => $gender, 'wanted' => $wanted, 'bio' => $bio] = self::PEOPLE[$who];
        $email = "$who@example.com";
        $this->logOut($I);
        $I->amOnPage('/register');
        $I->submitForm('form[name=registration]', ['registration[email]' => $email, 'registration[password]' => AppHelper::PASSWORD, 'registration[dateOfBirth]' => $born, 'registration[agreeTerms]' => '1']);
        $I->amOnPage($I->grabLinkFromEmail($email));
        $I->see('Thank you, your email address is confirmed.');
        $this->logIn($I, $who);
        $I->seeCurrentRouteIs('app_welcome');
        $I->submitForm('main form', ['choose_sides[sides]' => [$side->value]]);
        $I->seeCurrentRouteIs('app_dashboard');

        $I->amOnPage('/settings/verification');
        $I->submitForm('#start-verification', []);
        $I->submitForm('#fake-verified', []);
        $I->see('You are verified until');

        if (Side::Soulmate === $side) {
            $I->amOnPage('/settings/privacy');
            $I->submitForm('main form', ['agreement[agree]' => '1']);
        }
        $city = (string) $I->grabEntityFromRepository(City::class, ['name' => 'Ljubljana'])->getId();
        $I->amOnPage('/settings/profile');
        $I->submitForm('main form', [
            'profile[displayName]' => $name, 'profile[city]' => $city, 'profile[languages]' => ['sl', 'en'], 'profile[bio]' => $bio,
            'profile[interests]' => array_map(static fn (string $interest): string => (string) $I->grabEntityFromRepository(Interest::class, ['name' => $interest])->getId(), ['Hiking', 'Cooking', 'Travel']),
        ] + (Side::Soulmate === $side ? ['profile[gender]' => $gender] : []));
        $I->see('Your profile is saved.');

        $I->amOnPage("/{$side->value}/criteria");
        $I->submitForm('main form', ['search_criteria[minAge]' => '30', 'search_criteria[maxAge]' => '45']
            + (Side::Soulmate === $side ? ['search_criteria[genders]' => [$wanted], 'search_criteria[goal]' => 'open'] : ['search_criteria[goal]' => 'sport']));
        $I->see('Your search is saved.');
        $I->amOnPage('/'.$side->value);
        $I->submitForm("form[action='/{$side->value}/available']", []);
        $I->see('You’re available for a match.');
    }

    private function at(FunctionalTester $I, string $time): void
    {
        $I->haveTime($time);
        $I->grabService(SuggestionTasks::class)();
    }

    /** Both look at everything they can. */
    private function look(FunctionalTester $I): void
    {
        $this->checkEverything($I);
        $this->checkLog($I);
    }

    /** @param list<string> $allowed */
    private function checkEverything(FunctionalTester $I, array $allowed = []): void
    {
        foreach (['zala' => 'bojan', 'bojan' => 'zala'] as $who => $other) {
            $traces = $this->tracesOf($I, $other, $allowed);
            $this->logIn($I, $who);
            $seen = $I->grabUserPages();
            foreach ($I->grabEntitiesFromRepository(Event::class) as $event) {
                $I->amOnPage('/events/'.$event->getId());
                $seen['event'] = (string) preg_replace('/(value|content|nonce)="[^"]{20,}"/', '', $I->grabPageSource());
            }
            foreach ($I->grabQueuedEmails("$who@example.com") as $i => $email) {
                $seen["email $i"] = $email->toString()."\n".$email->getHtmlBody()."\n".$email->getTextBody();
            }
            $seen['export'] = $this->export($I);
            // One assertion for all: there are thousands of combinations.
            $found = [];
            foreach ($seen as $place => $text) {
                foreach (array_filter($traces, static fn (string $trace): bool => false !== mb_stripos($text, $trace)) as $trace) {
                    $found[] = "$who sees $trace: $place";
                }
                foreach (array_filter(self::TELLING, static fn (string $words): bool => 1 === preg_match($words, strip_tags($text))) as $words) {
                    $found[] = "$who sees $words: $place";
                }
            }
            $I->assertSame([], $found);
        }
    }

    private function checkLog(FunctionalTester $I): void
    {
        $traces = [];
        foreach (self::PEOPLE as $who => $person) {
            $traces = [...$traces, "$who@example.com", $person['name'], $person['born'], $person['bio']];
        }
        $clean = new PersonalDataRemover();
        $found = [];
        foreach ($this->log->getRecords() as $record) {
            $record = $clean($record);
            $text = $record->message.' '.json_encode([$record->context, $record->extra], \JSON_UNESCAPED_UNICODE | \JSON_PARTIAL_OUTPUT_ON_ERROR);
            array_push($found, ...array_values(array_filter($traces, static fn (string $trace): bool => false !== mb_stripos($text, $trace))));
        }
        $I->assertSame([], $found);
        $this->log->clear();
    }

    /**
     * @param list<string> $allowed
     *
     * @return list<string>
     */
    private function tracesOf(FunctionalTester $I, string $who, array $allowed): array
    {
        $traces = array_diff_key(array_intersect_key(self::PEOPLE[$who], ['name' => 1, 'born' => 1, 'bio' => 1]), array_flip($allowed));
        $codes = array_map(static fn (EventAnswer $answer): ?string => $answer->getCode(), $I->grabEntitiesFromRepository(EventAnswer::class, ['user' => $this->user($I, $who)->getId()]));

        return array_values(array_filter([$who.'@', ...$traces, ...$codes]));
    }

    private function export(FunctionalTester $I): string
    {
        $I->amOnPage('/settings/data');
        if ('/settings/confirm-password' === $I->grabFromCurrentUrl()) {
            $I->grabService('cache.rate_limiter')->clear(); // it counts in real time
            $I->submitForm('main form', ['confirm_password[password]' => AppHelper::PASSWORD]);
        }
        $I->submitForm('#download', []);
        $I->seeResponseCodeIsSuccessful();
        $I->assertStringContainsString('about_this_file', $I->grabPageSource());

        return $I->grabPageSource();
    }

    private function answer(FunctionalTester $I, string $who, Event $event, bool $going): void
    {
        $this->logIn($I, $who);
        $I->amOnPage('/notifications');
        $I->see('Jazz night');
        $I->amOnPage('/events/'.$event->getId());
        $I->click($going ? 'I’m going' : 'I’m not going', '#answer');
        $I->see($going ? 'You’re going.' : 'You’re not going.');
    }

    private function enterCode(FunctionalTester $I, string $who, Event $event, string $code): void
    {
        $this->logIn($I, $who);
        $I->amOnPage('/events/'.$event->getId().'/met');
        $I->submitForm('main form', ['met_codes[0]' => $code]);
    }

    private function code(FunctionalTester $I, string $who, Event $event): string
    {
        $this->logIn($I, $who);
        $I->amOnPage('/events/'.$event->getId());

        return $I->grabTextFrom('#code strong');
    }

    /** @return list<string> emails that say so */
    private function fallenThrough(FunctionalTester $I, string $who): array
    {
        return array_values(array_filter(array_map(static fn ($email): string => (string) $email->getTextBody(), $I->grabQueuedEmails("$who@example.com")), static fn (string $text): bool => str_contains($text, 'fallen through')));
    }

    /** With the password, like a person. */
    private function logIn(FunctionalTester $I, string $who): void
    {
        $this->logOut($I);
        $I->amOnPage('/login');
        $I->submitForm('main form[method=post]', ['_username' => "$who@example.com", '_password' => AppHelper::PASSWORD]);
        $I->dontSeeCurrentUrlEquals('/login');
    }

    private function logOut(FunctionalTester $I): void
    {
        $I->resetCookie('MOCKSESSID');
        $I->resetCookie('SYNCURA_SESSID');
        $I->amOnPage('/login');
        $I->seeCurrentUrlEquals('/login');
    }

    private function user(FunctionalTester $I, string $who): User
    {
        return $I->grabEntityFromRepository(User::class, ['email' => "$who@example.com"]);
    }

    private function match(FunctionalTester $I): HiddenMatch
    {
        $matches = $I->grabEntitiesFromRepository(HiddenMatch::class);
        $I->assertCount(1, $matches);

        return $matches[0];
    }
}
