<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Availability\Availability;
use App\Entity\Attempt;
use App\Entity\City;
use App\Entity\Event;
use App\Entity\EventAnswer;
use App\Entity\HiddenMatch;
use App\Entity\Profile;
use App\Entity\User;
use App\Enum\AttemptStatus;
use App\Enum\MatchEnd;
use App\Enum\MatchStatus;
use App\Enum\Side;
use App\Enum\UserStatus;
use App\Event\EventAnswers;
use App\Matching\MatchingRun;
use App\Side\SideManager;
use App\Suggestion\AttemptManager;
use App\Suggestion\SuggestionTasks;
use App\Tests\Support\FunctionalTester;

/** The event is on 16 January 2030, 19:00 to 20:00 in Ljubljana; the question opens on the 17th at 10:00 (09:00 UTC). */
final class MeetingCest
{
    private const THANKS = 'Thanks, we’ve saved your answer.';
    private const OPEN = '2030-01-17 09:01';

    public function bothYesConfirmsTheMatch(FunctionalTester $I): void
    {
        [$a, $b, $event] = $this->haveMeeting($I);
        $I->haveTime(self::OPEN);
        $this->tasks($I);
        $this->enter($I, $a, $event, [$this->code($I, $b, $event)]);
        $I->see(self::THANKS);
        $I->amOnPage('/met');
        $I->dontSeeElement('[data-person]');

        // Typed in another way.
        $code = strtolower($this->code($I, $a, $event));
        $this->enter($I, $b, $event, ['WRONG1', substr($code, 0, 3).'-'.substr($code, 3)]);
        $I->seeCurrentRouteIs('app_met');
        $I->see('Anna', '[data-person]');
        $I->see('16 January 2030: Concert');
        $I->dontSee('a@example.com');
        $I->amLoggedInAs($a);
        $I->amOnPage('/notifications');
        $I->see('Good news: you both want to see each other again.');
        $I->click('article:first-of-type h2 a');
        $I->see('Boris', '[data-person]');

        $match = $I->grabEntitiesFromRepository(HiddenMatch::class)[0];
        $I->assertSame(MatchStatus::Confirmed, $match->getStatus());
        $I->assertSame(AttemptStatus::Confirmed, $I->grabEntitiesFromRepository(Attempt::class)[0]->getStatus());
        foreach ($match->getUsers() as $user) {
            $I->assertFalse($I->grabService(Availability::class)->isSwitchedOn($user, Side::Orbit));
        }
    }

    public function oneYesChangesNothing(FunctionalTester $I): void
    {
        [$a, $b, $event] = $this->haveMeeting($I);
        $I->haveTime(self::OPEN);
        $this->tasks($I);
        $before = $this->pages($I, $b, $event);
        $this->enter($I, $a, $event, [$this->code($I, $b, $event)]);
        $I->assertSame($before, $this->pages($I, $b, $event));
        $I->assertSame(MatchStatus::Met, $I->grabEntitiesFromRepository(HiddenMatch::class)[0]->getStatus());
        $this->assertClosesWithoutAMatch($I, $b, $event);
    }

    public function noAnswer(FunctionalTester $I): void
    {
        [, $b, $event] = $this->haveMeeting($I);
        $I->haveTime(self::OPEN);
        $this->tasks($I);
        $this->assertClosesWithoutAMatch($I, $b, $event);
    }

    /** Everybody gets the same answer, whatever the code was. */
    public function codesOfOthersAndWrongOnesLookTheSame(FunctionalTester $I): void
    {
        [$a, $b, $event] = $this->haveMeeting($I, 'c@example.com');
        $c = $this->user($I, 'c@example.com');
        $I->haveTime(self::OPEN);
        $this->tasks($I);
        $pages = [];
        foreach ([$this->code($I, $a, $event), $this->code($I, $c, $event), 'WRONG1', '?', $this->code($I, $b, $event)] as $code) {
            $this->enter($I, $a, $event, [$code]);
            $pages[] = $I->grabTextFrom('main');
        }
        $I->assertCount(1, array_unique($pages));
        // They swapped codes, but weren't a hidden match.
        $this->enter($I, $a, $event, [$this->code($I, $c, $event)]);
        $this->enter($I, $c, $event, [$this->code($I, $a, $event)]);
        $I->see(self::THANKS);
        $I->amOnPage('/met');
        $I->dontSeeElement('[data-person]');
    }

    public function everybodyWhoWasGoingIsAskedOnceAtTen(FunctionalTester $I): void
    {
        [, , $event] = $this->haveMeeting($I, 'c@example.com');
        $I->haveTime('2030-01-17 08:59');
        $this->tasks($I);
        foreach (['a@example.com', 'c@example.com'] as $email) {
            $I->amLoggedInAs($this->user($I, $email));
            $I->amOnPage('/notifications');
            $I->dontSee('Did you meet someone');
        }
        $I->amOnPage('/events/'.$event->getId().'/met');
        $I->seeResponseCodeIs(404);
        $I->haveTime(self::OPEN);
        $mails = \count($I->grabQueuedEmails('a@example.com'));
        $this->tasks($I);
        $this->tasks($I);
        foreach (['a@example.com', 'c@example.com'] as $email) {
            $I->amLoggedInAs($this->user($I, $email));
            $I->amOnPage('/notifications');
            $I->seeNumberOfElements('article a[href="/events/'.$event->getId().'"]', 'a@example.com' === $email ? [1, 9] : 1);
            $I->see('Did you meet someone', 'article:first-of-type');
        }
        $I->assertCount($mails, $I->grabQueuedEmails('a@example.com'), 'only in the app');
        $I->amLoggedInAs($I->haveReadyUser(Side::Orbit, 'not-there@example.com'));
        $I->amOnPage('/events/'.$event->getId().'/met');
        $I->seeResponseCodeIs(404);
    }

    public function onlyPeopleWhoAreGoingSeeTheirCode(FunctionalTester $I): void
    {
        [$a, $b, $event] = $this->haveMeeting($I);
        $code = $this->code($I, $a, $event);
        $I->assertMatchesRegularExpression('/^[ACDEFGHJKMNPQRTWXY34679]{6}$/', $code);
        $I->amLoggedInAs($a);
        $I->amOnPage('/events/'.$event->getId());
        $I->see($code, '#code');
        $I->dontSee($this->code($I, $b, $event));
        $I->click('I’m not going');
        $I->dontSeeElement('#code');
        $I->click('I’m going');
        $I->see($code, '#code');
    }

    public function tenTriesADay(FunctionalTester $I): void
    {
        [$a, $b, $event] = $this->haveMeeting($I);
        $I->haveTime(self::OPEN);
        $this->tasks($I);
        for ($i = 0; $i < 10; ++$i) {
            $this->enter($I, $a, $event, ["AAAAA$i"]);
            $I->see(self::THANKS);
        }
        $this->enter($I, $a, $event, [$this->code($I, $b, $event)]);
        $I->see('That was a lot of tries for one day.');
        $I->assertSame(['AAAAA9'], $I->grabEntityFromRepository(EventAnswer::class, ['user' => $a->getId()])->getMetCodes());
    }

    /** Whoever isn't available any more after the event can still say yes; a blocked account can't. */
    public function availabilityDoesntMatterWhileTheQuestionIsOpen(FunctionalTester $I): void
    {
        [$a, $b] = $this->haveMeeting($I);
        $I->haveTime(self::OPEN);
        $this->tasks($I);
        $I->grabService(SideManager::class)->switch($a, Side::Orbit, false);
        $this->night($I);
        $match = $I->grabEntitiesFromRepository(HiddenMatch::class)[0];
        $I->assertSame(MatchStatus::Met, $match->getStatus());
        $b->setStatus(UserStatus::Blocked);
        $this->night($I);
        $I->assertSame(MatchEnd::Unavailable, $match->getEndReason());
    }

    private function assertClosesWithoutAMatch(FunctionalTester $I, User $user, Event $event): void
    {
        $I->haveTime('2030-01-24 09:01');
        $this->tasks($I);
        $I->assertSame(MatchStatus::Found, $I->grabEntitiesFromRepository(HiddenMatch::class)[0]->getStatus());
        $I->assertSame(AttemptStatus::NotConfirmed, $I->grabEntitiesFromRepository(Attempt::class)[0]->getStatus());
        $I->amLoggedInAs($user);
        $I->amOnPage('/events/'.$event->getId().'/met');
        $I->seeResponseCodeIs(404);
        $I->amOnPage('/met');
        $I->dontSeeElement('[data-person]');
    }

    /** @return array{User, User, Event} a hidden match, both going, and maybe somebody else */
    private function haveMeeting(FunctionalTester $I, ?string $other = null): array
    {
        $I->haveTime('2030-01-10 02:00');
        $match = $I->haveMatch();
        foreach ($match->getUsers() as $i => $user) {
            $I->grabEntityFromRepository(Profile::class, ['user' => $user->getId()])->setDisplayName(['Anna', 'Boris'][$i]);
        }
        $event = $I->haveEvent('Concert', '2030-01-16 19:00');
        $manager = $I->grabService(AttemptManager::class);
        $manager->plan($match);
        $manager->sendDue(all: true);
        $users = $match->getUsers();
        if ($other) {
            $users[] = $I->haveReadyUser(Side::Orbit, $other);
        }
        foreach ($users as $user) {
            $I->grabService(EventAnswers::class)->answer($user, $event, true);
        }

        return [$users[0], $users[1], $event];
    }

    /** @param list<string> $codes */
    private function enter(FunctionalTester $I, User $user, Event $event, array $codes): void
    {
        $I->amLoggedInAs($user);
        $I->amOnPage('/events/'.$event->getId().'/met');
        $fields = [];
        foreach ($codes as $i => $code) {
            $fields["met_codes[$i]"] = $code;
        }
        $I->submitForm('main form', $fields);
    }

    /** @return list<string> */
    private function pages(FunctionalTester $I, User $user, Event $event): array
    {
        $I->amLoggedInAs($user);
        $pages = [];
        foreach (['/notifications', '/notifications', '/met', '/events/'.$event->getId(), '/events/'.$event->getId().'/met'] as $page) {
            $I->amOnPage($page);
            $pages[] = $I->grabTextFrom('main');
        }
        array_shift($pages); // the first visit marks them as read

        return $pages;
    }

    private function code(FunctionalTester $I, User $user, Event $event): string
    {
        return (string) $I->grabEntityFromRepository(EventAnswer::class, ['user' => $user->getId(), 'event' => $event->getId()])->getCode();
    }

    private function user(FunctionalTester $I, string $email): User
    {
        return $I->grabEntityFromRepository(User::class, ['email' => $email]);
    }

    private function night(FunctionalTester $I): void
    {
        $I->grabService(MatchingRun::class)->runIn($I->grabEntityFromRepository(City::class, ['name' => 'Ljubljana']), Side::Orbit);
    }

    private function tasks(FunctionalTester $I): void
    {
        ($I->grabService(SuggestionTasks::class))();
    }
}
