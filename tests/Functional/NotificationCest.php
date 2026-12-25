<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Attempt;
use App\Entity\HiddenMatch;
use App\Entity\Notification;
use App\Entity\Profile;
use App\Enum\Side;
use App\Event\EventManager;
use App\Notification\NotificationCleaner;
use App\Suggestion\AttemptManager;
use App\Tests\Support\FunctionalTester;

final class NotificationCest
{
    public function bothGetTheSameMessageAndNothingAboutEachOther(FunctionalTester $I): void
    {
        $match = $I->haveMatch(Side::Soulmate);
        $secrets = [];
        foreach ($match->getUsers() as $i => $user) {
            $profile = $I->grabEntityFromRepository(Profile::class, ['user' => $user->getId()]);
            $profile->setDisplayName(['Annabella', 'Bartholomew'][$i]);
            $profile->setBio('Secret bio '.$i);
            $secrets[$i] = [$user->getEmail(), $profile->getDisplayName(), 'Secret bio '.$i];
        }
        $event = $I->haveEvent('Concert', '+5 days 19:00', interests: ['Hiking']);
        $this->suggest($I, $match);

        $pages = $mails = [];
        foreach ($match->getUsers() as $i => $user) {
            $emails = $I->grabQueuedEmails($user->getEmail());
            $I->assertCount(1, $emails);
            $I->assertSame('An event for you on SynCura', $emails[0]->getSubject());
            $I->assertSame('/events/'.$event->getId(), $I->grabLinkFromEmail($user->getEmail()));
            $mails[$i] = $emails[0]->getHtmlBody().$emails[0]->getTextBody();
            $I->amLoggedInAs($user);
            $I->amOnPage('/');
            $I->see('1', '#notifications .badge');
            $I->amOnPage('/notifications');
            $I->see('An evening worth going to.');
            $I->see('Concert');
            $pages[$i] = $I->grabTextFrom('main');
            foreach ([...$secrets[1 - $i], 'match', 'soulmate', 'woman', 'man '] as $secret) {
                $I->assertStringNotContainsStringIgnoringCase($secret, $mails[$i].$pages[$i]);
            }
            $I->amOnPage('/');
            $I->dontSeeElement('#notifications .badge');
        }
        $I->assertSame($mails[0], $mails[1]);
        $I->assertSame($pages[0], $pages[1]);
    }

    public function anInterestIsNamedOnlyWhenFivePeopleShareIt(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $I->haveAvailableUser(Side::Orbit, 'c@example.com');
        $I->haveAvailableUser(Side::Orbit, 'd@example.com');
        $I->haveReadyUser(Side::Orbit, 'not-available@example.com');
        $I->haveEvent('Morning walk', '+5 days 09:00', interests: ['Travel']);
        $this->suggest($I, $match);
        $I->assertStringContainsString('This event could be a good one for you.', (string) $I->grabQueuedEmails('a@example.com')[0]->getTextBody());

        $other = $I->haveMatch(emailA: 'e@example.com', emailB: 'f@example.com');
        $this->suggest($I, $other);
        foreach (['e@example.com', 'f@example.com'] as $email) {
            $I->assertStringContainsString('Someone who also likes travel may be there.', (string) $I->grabQueuedEmails($email)[0]->getTextBody());
        }
    }

    public function bothHearAboutACancelledEvent(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $event = $I->haveEvent();
        $this->suggest($I, $match);
        $I->grabService(EventManager::class)->cancel($event);
        foreach ($match->getUsers() as $user) {
            $I->assertCount(2, $I->grabQueuedEmails($user->getEmail()));
            $I->amLoggedInAs($user);
            $I->amOnPage('/notifications');
            $I->seeNumberOfElements('[data-notification]', 2);
            $I->see('This event is cancelled.', 'article:first-of-type');
        }
    }

    /** Nobody was told about it, so nobody hears that it is cancelled. */
    public function aPlannedSuggestionEndsWithoutAMessage(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $event = $I->haveEvent();
        $I->grabService(AttemptManager::class)->plan($match);
        $I->grabService(EventManager::class)->cancel($event);
        $I->dontSeeInRepository(Notification::class);
        $I->assertSame([], $I->grabQueuedEmails('a@example.com'));
    }

    public function emailsCanBeSwitchedOff(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $I->haveEvent();
        $I->amLoggedInAs($match->getFirst());
        $I->amOnPage('/settings/emails');
        $I->seeCheckboxIsChecked('Email me about events');
        $I->uncheckOption('Email me about events');
        $I->click('Save');
        $I->dontSeeCheckboxIsChecked('Email me about events');
        $this->suggest($I, $I->grabEntityFromRepository(HiddenMatch::class, ['id' => $match->getId()]));
        $I->assertSame([], $I->grabQueuedEmails('a@example.com'));
        $I->assertCount(1, $I->grabQueuedEmails('b@example.com'));
        $I->amOnPage('/notifications');
        $I->see('Concert');
    }

    public function oldOnesAreDeleted(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $I->haveEvent();
        $this->suggest($I, $match);
        ($I->grabService(NotificationCleaner::class))();
        $I->assertCount(2, $I->grabEntitiesFromRepository(Notification::class));
        $I->haveTime('+91 days');
        ($I->grabService(NotificationCleaner::class))();
        $I->dontSeeInRepository(Notification::class);
    }

    private function suggest(FunctionalTester $I, HiddenMatch $match): void
    {
        $manager = $I->grabService(AttemptManager::class);
        $I->assertInstanceOf(Attempt::class, $manager->plan($match));
        $I->assertSame(1, $manager->sendDue(all: true));
    }
}
