<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\City;
use App\Enum\Side;
use App\Event\EventAnswers;
use App\Suggestion\AttemptManager;
use App\Tests\Support\FunctionalTester;

final class DashboardCest
{
    public function newUserSeesWhatIsMissing(FunctionalTester $I): void
    {
        $I->amLoggedInAs($I->haveUser(sides: [Side::Soulmate, Side::Orbit]));
        $I->amOnPage('/');
        $I->seeCurrentRouteIs('app_dashboard');
        $I->seeNumberOfElements('#missing a[href="/settings/verification"]', 1); // once for both sides
        $I->seeElement('#missing a[href="/settings/profile"]');
        $I->seeElement('#missing a[href="/soulmate/criteria"]');
        $I->seeElement('#missing a[href="/orbit/criteria"]');
        $I->see('There are no events at the moment.');
        $I->seeNumberOfElements('#sides .badge.text-bg-secondary', 2);
        $I->dontSeeElement('#suggestions');
        $I->dontSeeElement('#latest');
    }

    public function completeUserWithEvents(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $suggested = $I->haveEvent('Suggested', '+5 days 19:00', interests: ['Hiking']);
        $going = $I->haveEvent('Going', '+20 days 19:00');
        foreach (range(1, 6) as $i) {
            $I->haveEvent("Other $i", '+'.(9 + $i).' days 19:00');
        }
        $manager = $I->grabService(AttemptManager::class);
        $manager->plan($match);
        $manager->sendDue(all: true);
        $I->grabService(EventAnswers::class)->answer($match->getFirst(), $going, true);

        $I->amLoggedInAs($match->getFirst());
        $I->amOnPage('/dashboard');
        $I->dontSeeElement('#missing');
        $I->assertSame(['Suggested'], $I->grabMultiple('#suggestions h2.h5 a'));
        $I->assertSame(['Other 1', 'Other 2', 'Other 3', 'Other 4', 'Going'], $I->grabMultiple('#events article h2 a'));
        $I->seeNumberOfElements('#events .badge', 1);
        $I->see('On', '#sides .badge');
        $card = $I->grabTextFrom('#suggestions article');
        $I->see('1', '#notifications .badge'); // still unread
        $I->amOnPage('/notifications');
        $I->assertSame($card, $I->grabTextFrom('article'), 'the same as in the notification');

        $I->amOnPage('/events/'.$suggested->getId());
        $I->click('I’m going');
        $I->amOnPage('/dashboard');
        $I->dontSeeElement('#suggestions');
        $I->see('Suggested', '#events');
        $I->see('Suggested', '#latest');
    }

    public function closedCity(FunctionalTester $I): void
    {
        $user = $I->haveReadyUser(Side::Orbit);
        $I->haveEvent('In another city', city: $I->haveCity('Vienna'));
        $I->haveVenue($I->grabEntityFromRepository(City::class, ['name' => 'Ljubljana']))->getCity()->setOpen(false);
        $I->flushToDatabase();
        $I->amLoggedInAs($user);
        $I->amOnPage('/dashboard');
        $I->see('Wait until SynCura opens in your city', '#missing');
        $I->seeNumberOfElements('#missing li', 1);
        $I->dontSee('In another city');
    }

    public function pausedUserSeesItOnlyOnTheSide(FunctionalTester $I): void
    {
        $user = $I->haveAvailableUser(Side::Orbit);
        $user->setMatchingPaused(true);
        $I->flushToDatabase();
        $I->amLoggedInAs($user);
        $I->amOnPage('/dashboard');
        $I->dontSeeElement('#missing');
        $I->see('Matching is paused for you at the moment.', '#sides');
    }

    public function guestsKeepTheHomePage(FunctionalTester $I): void
    {
        $I->amOnPage('/dashboard');
        $I->seeCurrentRouteIs('app_login');
        $I->amOnPage('/');
        $I->see('Meet people without swiping.');
    }
}
