<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Availability\Availability;
use App\Entity\Attempt;
use App\Entity\City;
use App\Entity\HiddenMatch;
use App\Enum\AttemptStatus;
use App\Enum\MatchEnd;
use App\Enum\MatchStatus;
use App\Enum\Side;
use App\Event\EventManager;
use App\Matching\MatchingRun;
use App\Suggestion\AttemptManager;
use App\Suggestion\SuggestionTasks;
use App\Tests\Support\FunctionalTester;

final class SuggestionCest
{
    public function matchLinksToItsSuggestions(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $other = $I->haveMatch(emailA: 'c@example.com', emailB: 'd@example.com');
        $I->haveInRepository(new Attempt($match, $I->haveEvent('Mine'), new \DateTimeImmutable()));
        $I->haveInRepository(new Attempt($other, $I->haveEvent('Other'), new \DateTimeImmutable()));
        [$id, $otherId] = [$match->getId(), $other->getId()];
        $I->amLoggedInAsAdmin();
        foreach (["/admin/hidden-match?query=a@example.com", "/admin/hidden-match/$id"] as $page) {
            $I->amOnPage($page);
            $I->click('.action-suggestions');
            $I->seeCurrentRouteIs('admin_attempt_index');
            $I->seeInField('#match', (string) $id);
            $I->see('Mine', 'table');
            $I->dontSee('Other', 'table');
        }
        // Changed by hand, one without suggestions, and removed.
        $I->submitForm('#match-filter', ['filters[match]' => $otherId]);
        $I->see('Other', 'table');
        $I->dontSee('Mine', 'table');
        $I->submitForm('#match-filter', ['filters[match]' => 999999999]);
        $I->dontSee('Other', 'table');
        $I->dontSee('Mine', 'table');
        $I->click('Show all');
        $I->see('Other', 'table');
        $I->see('Mine', 'table');
        $I->submitForm('#match-filter', ['filters[match]' => '']);
        $I->see('Other', 'table');
        $I->see('Mine', 'table');
    }

    public function bestEventIsPlannedAndSentAtTen(FunctionalTester $I): void
    {
        $I->haveTime('2030-01-10 02:00'); // 03:00 in Ljubljana
        $match = $I->haveMatch(); // both like hiking, cooking and travel
        $I->haveEvent('Too soon', '2030-01-13 09:00', interests: ['Hiking', 'Cooking', 'Travel']);
        $I->haveEvent('Too late', '2030-02-10 09:00', interests: ['Hiking', 'Cooking', 'Travel']);
        $I->haveEvent('Soulmate', '2030-01-20 19:00', Side::Soulmate, ['Hiking', 'Cooking', 'Travel']);
        $I->haveEvent('Vienna', '2030-01-20 19:00', interests: ['Hiking', 'Cooking', 'Travel'], city: $I->haveCity('Vienna'));
        $I->haveEvent('Earliest, no shared interest', '2030-01-14 19:00', interests: ['Yoga']);
        $I->haveEvent('One shared interest', '2030-01-15 19:00', interests: ['Hiking', 'Yoga']);
        $I->haveEvent('Best but later', '2030-01-25 19:00', interests: ['Hiking', 'Cooking']);
        $I->haveEvent('Best', '2030-01-20 19:00', Side::Orbit, ['Travel', 'Cooking']);

        $this->night($I);
        $attempt = $this->attempts($I)[0];
        $I->assertSame('Best', $attempt->getEvent()->getTitle());
        $I->assertSame('2030-01-10 09:00', $attempt->getSendAt()->format('Y-m-d H:i'), '10:00 in Ljubljana');
        $I->assertSame([AttemptStatus::Planned, MatchStatus::Found], [$attempt->getStatus(), $match->getStatus()]);

        $I->haveTime('2030-01-10 08:59');
        $this->tasks($I);
        $I->assertSame(AttemptStatus::Planned, $attempt->getStatus());
        $I->haveTime('2030-01-10 09:01');
        $this->tasks($I);
        $I->assertSame([AttemptStatus::Open, MatchStatus::EventSuggested], [$attempt->getStatus(), $match->getStatus()]);

        // One open suggestion at a time.
        $I->haveTime('2030-01-11 02:00');
        $this->night($I);
        $I->assertCount(1, $this->attempts($I));
    }

    public function withoutAFittingEventTheMatchWaits(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $this->night($I);
        $I->assertCount(0, $this->attempts($I));
        $I->assertNotNull($match->getNoEventSince());
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/match-without-event');
        $I->see('a@example.com');

        $I->haveEvent();
        $this->night($I);
        $I->assertCount(1, $this->attempts($I));
        $I->amOnPage('/admin/match-without-event');
        $I->dontSee('a@example.com', 'table');
        $I->amOnPage('/admin/attempt');
        $I->see('Concert');
        $I->see('Planned');
    }

    public function afterACancelledEventAnotherOneComesAtOnce(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $event = $I->haveEvent('First', interests: ['Hiking']);
        $I->haveEvent('Second', '+6 days 19:00');
        $attempt = $this->suggest($I);
        $I->grabService(EventManager::class)->cancel($event);
        $I->assertSame([AttemptStatus::Cancelled, MatchStatus::Found], [$attempt->getStatus(), $match->getStatus()]);
        $I->assertFalse($attempt->counts());
        $I->assertSame('Second', $this->suggest($I)->getEvent()->getTitle());
    }

    public function nextEventComesAfterAPauseAndThreeAreEnough(FunctionalTester $I): void
    {
        $I->haveTime('2030-01-10 02:00');
        $match = $I->haveMatch();
        foreach (['2030-01-16', '2030-01-31', '2030-02-18', '2030-03-05'] as $day) {
            $I->haveEvent($day, "$day 19:00");
        }
        $attempt = $this->suggest($I);
        $I->assertSame('2030-01-16', $attempt->getEvent()->getTitle());
        $I->haveTime('2030-01-12 12:00');
        $I->grabService(AttemptManager::class)->finish($attempt, AttemptStatus::Declined);
        $I->haveTime('2030-01-19 02:00');
        $this->night($I);
        $I->assertCount(1, $this->attempts($I), 'six days and 21 hours after the no');
        $I->haveTime('2030-01-20 02:00');
        $second = $this->suggest($I);
        $I->assertSame('2030-01-31', $second->getEvent()->getTitle());

        $I->haveTime('2030-02-01 02:00');
        $I->grabService(AttemptManager::class)->finish($second, AttemptStatus::NotConfirmed);
        $I->haveTime('2030-02-07 02:00');
        $this->night($I);
        $I->assertCount(2, $this->attempts($I), 'a week after the event, not after the end of the attempt');
        $I->haveTime('2030-02-08 02:00');
        $third = $this->suggest($I);
        $I->assertTrue($match->isActive());
        $I->grabService(AttemptManager::class)->finish($third, AttemptStatus::NoAnswer);
        $this->night($I);
        $I->assertSame(MatchEnd::TooManyTries, $match->getEndReason());
        $I->assertCount(3, $this->attempts($I));
    }

    public function nothingIsSentWhenSomethingChanged(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $I->haveEvent();
        $this->night($I);
        $I->grabService(Availability::class)->switchOff($match->getFirst(), Side::Orbit);
        $I->assertSame(0, $I->grabService(AttemptManager::class)->sendDue(all: true));
        $attempt = $this->attempts($I)[0];
        $I->assertSame([AttemptStatus::Stopped, null], [$attempt->getStatus(), $attempt->getSentAt()]);
        $I->assertSame(MatchStatus::Ended, $match->getStatus());
    }

    /** Somebody with a match on each side must not get the same event twice. */
    public function sameEventIsNotSuggestedForTheOtherSide(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $I->haveEvent();
        $this->suggest($I);
        $third = $I->haveAvailableUser(Side::Orbit, 'c@example.com');
        $other = new HiddenMatch($match->getFirst(), $third, Side::Soulmate, $match->getCity(), 90, new \DateTimeImmutable());
        $I->haveInRepository($other);
        $I->assertNull($I->grabService(AttemptManager::class)->plan($other));
        $I->haveEvent('Another', '+8 days 19:00');
        $I->assertSame('Another', $I->grabService(AttemptManager::class)->plan($other)?->getEvent()->getTitle());
    }

    private function suggest(FunctionalTester $I): Attempt
    {
        $this->night($I);
        $I->assertSame(1, $I->grabService(AttemptManager::class)->sendDue(all: true));
        $attempts = $this->attempts($I);

        return end($attempts);
    }

    private function night(FunctionalTester $I): void
    {
        $I->grabService(MatchingRun::class)->runIn($I->grabEntityFromRepository(City::class, ['name' => 'Ljubljana']), Side::Orbit);
    }

    private function tasks(FunctionalTester $I): void
    {
        ($I->grabService(SuggestionTasks::class))();
    }

    /** @return list<Attempt> */
    private function attempts(FunctionalTester $I): array
    {
        return $I->grabEntitiesFromRepository(Attempt::class);
    }
}
