<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Attempt;
use App\Entity\Event;
use App\Entity\EventAnswer;
use App\Entity\HiddenMatch;
use App\Enum\AttemptStatus;
use App\Enum\MatchStatus;
use App\Enum\Side;
use App\Event\EventAnswers;
use App\Event\EventManager;
use App\Suggestion\AttemptManager;
use App\Suggestion\SuggestionTasks;
use App\Tests\Support\FunctionalTester;

final class EventAnswerCest
{
    public function userAnswersAndChangesIt(FunctionalTester $I): void
    {
        $I->amLoggedInAs($I->haveReadyUser(Side::Orbit));
        $event = $I->haveEvent();
        $I->amOnPage('/events/'.$event->getId());
        $I->see('Are you going?');
        $I->click('I’m going');
        $I->see('You’re going.', '#answer');
        $I->dontSee('I’m going', '#answer button');
        $I->click('I’m not going');
        $I->see('You’re not going.', '#answer');
        $I->assertCount(1, $I->grabEntitiesFromRepository(EventAnswer::class));
    }

    public function goingNeedsAVerifiedAdult(FunctionalTester $I): void
    {
        $user = $I->haveUser(sides: [Side::Orbit]);
        $event = $I->haveEvent();
        $I->haveProfile($user, $event->getCity(), gender: null);
        $I->amLoggedInAs($user);
        $I->amOnPage('/events/'.$event->getId());
        $I->click('I’m going');
        $I->seeCurrentRouteIs('app_verification');
        $I->dontSeeInRepository(EventAnswer::class);
        $I->amOnPage('/events/'.$event->getId());
        $I->click('I’m not going');
        $I->see('You’re not going.');
    }

    public function afterTheStartItIsTooLate(FunctionalTester $I): void
    {
        $event = $I->haveEvent();
        $I->amLoggedInAs($I->haveReadyUser(Side::Orbit));
        $I->amOnPage('/events/'.$event->getId());
        $token = $I->grabValueFrom('#answer [name=_token]');
        $event->setLocalStart($event->getLocalStart()->modify('-6 days'));
        $I->flushToDatabase();
        $I->sendAjaxPostRequest('/events/'.$event->getId().'/answer', ['_token' => $token, 'going' => '1']);
        $I->dontSeeInRepository(EventAnswer::class);
        $I->amOnPage('/events/'.$event->getId());
        $I->dontSeeElement('#answer');
    }

    public function bothGoing(FunctionalTester $I): void
    {
        [$match, $event, $attempt] = $this->haveSuggestion($I);
        $this->answer($I, $match, $event, true, true);
        $I->haveTime('+4 days 18 hours');
        $this->tasks($I);
        $I->assertSame([AttemptStatus::Open, MatchStatus::EventSuggested], [$attempt->getStatus(), $match->getStatus()]);
    }

    public function oneNoEndsItQuietly(FunctionalTester $I): void
    {
        [$match, $event, $attempt] = $this->haveSuggestion($I);
        $this->answer($I, $match, $event, true, null);
        $before = $this->pages($I, $match, $event);
        [$match, $event, $attempt] = $this->reload($I);
        $mails = \count($I->grabQueuedEmails('a@example.com'));
        $this->answer($I, $match, $event, null, false);
        $I->assertSame([AttemptStatus::Declined, MatchStatus::Found], [$attempt->getStatus(), $match->getStatus()]);
        $I->assertSame($before, $this->pages($I, $match, $event), 'the other person sees no difference');
        $I->assertCount($mails, $I->grabQueuedEmails('a@example.com'));
        [$match, $event, $attempt] = $this->reload($I);

        // Changed to going, and the other one still is.
        $this->answer($I, $match, $event, null, true);
        $I->assertSame([AttemptStatus::Open, null], [$attempt->getStatus(), $attempt->getFinishedAt()]);
        $I->assertSame($before, $this->pages($I, $match, $event));

        [$match, $event, $attempt] = $this->reload($I);

        // Both say no, one changes: still not.
        $this->answer($I, $match, $event, false, false);
        $this->answer($I, $match, $event, null, true);
        $I->assertSame(AttemptStatus::Declined, $attempt->getStatus());
    }

    public function withoutBothAnswersItEndsADayBefore(FunctionalTester $I): void
    {
        [$match, $event, $attempt] = $this->haveSuggestion($I);
        $this->answer($I, $match, $event, true, null);
        $start = $event->getStartsAt();
        $I->haveTime($start->modify('-24 hours -1 minute')->format('Y-m-d H:i:s'));
        $this->tasks($I);
        $I->assertSame(AttemptStatus::Open, $attempt->getStatus());
        $I->haveTime($start->modify('-24 hours')->format('Y-m-d H:i:s'));
        $this->tasks($I);
        $I->assertSame(AttemptStatus::NoAnswer, $attempt->getStatus());
    }

    public function onlyPeopleWhoAreGoingAreRemindedOnce(FunctionalTester $I): void
    {
        $event = $I->haveEvent('Concert', '+5 days 19:00');
        $going = $I->haveReadyUser(Side::Orbit, 'going@example.com');
        $late = $I->haveReadyUser(Side::Orbit, 'late@example.com');
        $not = $I->haveReadyUser(Side::Orbit, 'not@example.com');
        $answers = $I->grabService(EventAnswers::class);
        $answers->answer($going, $event, true);
        $answers->answer($not, $event, false);
        $I->haveTime($event->getStartsAt()->modify('-23 hours')->format('Y-m-d H:i:s'));
        $answers->answer($late, $event, true);
        $this->tasks($I);
        $this->tasks($I);
        $emails = $I->grabQueuedEmails('going@example.com');
        $I->assertCount(1, $emails);
        $I->assertStringContainsString('Your event is coming up.', (string) $emails[0]->getTextBody());
        $I->assertSame([], $I->grabQueuedEmails('late@example.com'));
        $I->assertSame([], $I->grabQueuedEmails('not@example.com'));
    }

    public function peopleWhoAreGoingHearAboutChanges(FunctionalTester $I): void
    {
        $event = $I->haveEvent();
        $id = $event->getId();
        $I->grabService(EventAnswers::class)->answer($I->haveReadyUser(Side::Orbit, 'going@example.com'), $event, true);
        $I->grabService(EventAnswers::class)->answer($I->haveReadyUser(Side::Orbit, 'not@example.com'), $event, false);
        $I->amLoggedInAsAdmin();
        $I->amOnPage("/admin/event/$id/edit");
        $I->submitForm('#edit-Event-form', ['Event[title]' => 'Better concert']);
        $I->assertSame([], $I->grabQueuedEmails('going@example.com'), 'not for another title');
        $I->amOnPage("/admin/event/$id/edit");
        $I->submitForm('#edit-Event-form', ['Event[localEnd]' => $event->getLocalEnd()->modify('+1 hour')->format('Y-m-d\TH:i')]);
        $I->assertCount(1, $I->grabQueuedEmails('going@example.com'));
        $I->grabService(EventManager::class)->cancel($I->grabEntityFromRepository(Event::class, ['id' => $id]));
        $I->assertCount(2, $I->grabQueuedEmails('going@example.com'));
        $I->assertSame([], $I->grabQueuedEmails('not@example.com'));
    }

    public function suggestionsRespectAnswers(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $answers = $I->grabService(EventAnswers::class);
        $answers->answer($match->getFirst(), $I->haveEvent('No', '+5 days 10:00'), false);
        $answers->answer($match->getSecond(), $I->haveEvent('Going', '+6 days 10:00'), true);
        $I->haveEvent('Same time', '+6 days 10:30');
        $I->haveEvent('Free', '+7 days 10:00');
        $manager = $I->grabService(AttemptManager::class);
        $attempt = $manager->plan($match);
        $I->assertSame('Free', $attempt?->getEvent()->getTitle());

        // Answered between the night and 10:00.
        $answers->answer($match->getFirst(), $attempt->getEvent(), false);
        $I->assertSame(0, $manager->sendDue(all: true));
        $I->assertSame(AttemptStatus::Stopped, $attempt->getStatus());
    }

    /** @return array{HiddenMatch, Event, Attempt} */
    private function haveSuggestion(FunctionalTester $I): array
    {
        $match = $I->haveMatch();
        $event = $I->haveEvent();
        $manager = $I->grabService(AttemptManager::class);
        $attempt = $manager->plan($match);
        $manager->sendDue(all: true);

        return [$match, $event, $attempt];
    }

    /**
     * Requests of the test browser start with fresh entities.
     *
     * @return array{HiddenMatch, Event, Attempt}
     */
    private function reload(FunctionalTester $I): array
    {
        $attempt = $I->grabEntitiesFromRepository(Attempt::class)[0];

        return [$attempt->getMatch(), $attempt->getEvent(), $attempt];
    }

    /** Null: no new answer. */
    private function answer(FunctionalTester $I, HiddenMatch $match, Event $event, ?bool $first, ?bool $second): void
    {
        foreach ([[$match->getFirst(), $first], [$match->getSecond(), $second]] as [$user, $going]) {
            if (null !== $going) {
                $I->grabService(EventAnswers::class)->answer($user, $event, $going);
            }
        }
    }

    /** @return list<string> what the first person sees */
    private function pages(FunctionalTester $I, HiddenMatch $match, Event $event): array
    {
        $I->amLoggedInAs($match->getFirst());
        $pages = [];
        foreach (['/notifications', '/notifications', '/events', '/events/'.$event->getId()] as $page) {
            $I->amOnPage($page);
            $pages[] = $I->grabTextFrom('main');
        }
        array_shift($pages); // the first visit marks them as read

        return $pages;
    }

    private function tasks(FunctionalTester $I): void
    {
        ($I->grabService(SuggestionTasks::class))();
    }
}
