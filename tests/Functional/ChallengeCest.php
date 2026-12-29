<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Account\DataExport;
use App\Entity\ChallengeSuggestion;
use App\Entity\Event;
use App\Entity\User;
use App\Enum\ChallengeAnswer;
use App\Enum\ChallengeStage;
use App\Enum\Side;
use App\Event\EventAnswers;
use App\Event\EventManager;
use App\Suggestion\AttemptManager;
use App\Suggestion\SuggestionTasks;
use App\Tests\Support\FunctionalTester;

/** Challenges SynCura gives by itself. The event starts on 2030-01-15 at 18:00 UTC. */
final class ChallengeCest
{
    public function oneBeforeAndOneAtTheEvent(FunctionalTester $I): void
    {
        [$user, $event] = $this->haveGoing($I);
        $I->haveChallenge('Before', ChallengeStage::BeforeEvent);
        $I->haveChallenge('Before too', ChallengeStage::BeforeEvent);
        $I->haveChallenge('Not active', ChallengeStage::BeforeEvent, active: false);
        $I->haveChallenge('At', ChallengeStage::AtEvent);
        $I->haveChallenge('After', ChallengeStage::AfterMatch);
        $not = $I->haveReadyUser(Side::Orbit, 'not@example.com');
        $I->grabService(EventAnswers::class)->answer($not, $event, false);

        $this->at($I, '2030-01-14 17:59');
        $I->assertSame([], $this->texts($I));
        $this->at($I, '2030-01-14 18:00');
        $this->at($I, '2030-01-15 10:00');
        $I->assertCount(1, $this->texts($I));
        $I->assertStringStartsWith('Before', $this->texts($I)[0]);
        $I->amLoggedInAs($user);
        foreach (['/dashboard', '/events/'.$event->getId()] as $page) {
            $I->amOnPage($page);
            $I->see('Before', '#challenges [data-challenge]');
        }

        $this->at($I, '2030-01-15 18:00');
        $I->assertSame('At', $this->texts($I)[1]);
        $I->amOnPage('/events/'.$event->getId());
        $I->see('At', '#challenges');
        $I->dontSee('Before', '#challenges');
        $this->at($I, '2030-01-16 12:00'); // over, but they can still say how it went
        $I->amOnPage('/events/'.$event->getId());
        $I->seeElement('#challenges form');
        $this->at($I, '2030-01-24 12:00');
        $I->amOnPage('/events/'.$event->getId());
        $I->dontSeeElement('#challenges');
        $I->assertCount(2, $this->texts($I));
        $I->assertSame([], $I->grabQueuedEmails('not@example.com'));
        foreach ($I->grabQueuedEmails('ready@example.com') as $email) {
            $I->assertStringNotContainsStringIgnoringCase('challenge', (string) $email->getTextBody());
        }
    }

    public function sidesStayApart(FunctionalTester $I): void
    {
        [$orbit, $event] = $this->haveGoing($I);
        $soulmate = $I->haveReadyUser(Side::Soulmate, 'soulmate@example.com');
        $I->grabService(EventAnswers::class)->answer($soulmate, $event, true);
        $I->haveChallenge('Before O', ChallengeStage::BeforeEvent, Side::Orbit);
        $I->haveChallenge('Before S', ChallengeStage::BeforeEvent, Side::Soulmate);
        $I->haveChallenge('At O', ChallengeStage::AtEvent, Side::Orbit);
        $I->haveChallenge('At S', ChallengeStage::AtEvent, Side::Soulmate);
        $this->at($I, '2030-01-15 10:00');
        $this->at($I, '2030-01-15 18:10');
        $I->assertSame(['Before O', 'At O'], $this->texts($I, $orbit));
        $I->assertSame(['Before S', 'At S'], $this->texts($I, $soulmate));
    }

    /** Difficulty 1, then one more after two done, up to 3, or 5 for those who want it. Never the same one twice. */
    public function harderSlowlyAndNoRepeats(FunctionalTester $I): void
    {
        [$user] = $this->haveGoing($I);
        foreach ([1, 1, 2, 2, 3, 3, 4, 5] as $number => $difficulty) {
            $I->haveChallenge("$difficulty-$number", ChallengeStage::BeforeEvent, null, $difficulty);
        }
        $levels = [];
        foreach (range(1, 6) as $day) {
            $event = $I->haveEvent("Event $day", "2030-01-2$day 19:00");
            $I->grabService(EventAnswers::class)->answer($user, $event, true);
            $this->at($I, "2030-01-2$day 10:00");
            $suggestions = $I->grabEntitiesFromRepository(ChallengeSuggestion::class, ['event' => $event]);
            $I->assertCount(1, $suggestions);
            $levels[] = $suggestions[0]->getChallenge()->getDifficulty();
            $suggestions[0]->answer(ChallengeAnswer::Done, new \DateTimeImmutable());
            $I->flushToDatabase();
        }
        $I->assertSame([1, 1, 2, 2, 3, 3], $levels);
        $I->assertCount(6, array_unique($this->texts($I)));

        // Level 4 now, but only 4 and 5 are left: nothing, until they ask for harder ones.
        $event = $I->haveEvent('Last', '2030-01-28 19:00');
        $I->grabService(EventAnswers::class)->answer($user, $event, true);
        $this->at($I, '2030-01-28 10:00');
        $I->assertCount(6, $this->texts($I));
        $I->amLoggedInAs($user);
        $I->amOnPage('/settings/challenges');
        $I->submitForm('main form', ['challenge_settings[harderChallenges]' => '1']);
        $I->see('Saved.');
        $this->at($I, '2030-01-28 10:05');
        $I->assertSame('4-6', $this->texts($I)[6]);
    }

    public function doneSkipAndAnotherOne(FunctionalTester $I): void
    {
        [$user, $event] = $this->haveGoing($I);
        foreach (range(1, 6) as $number) {
            $I->haveChallenge("Number $number", ChallengeStage::BeforeEvent);
        }
        $this->at($I, '2030-01-15 10:00');
        $I->amLoggedInAs($user);
        $page = '/events/'.$event->getId();
        $I->amOnPage($page);
        $seen = [$I->grabTextFrom('[data-challenge] .fs-5')];
        foreach ([1, 2, 3] as $try) {
            $I->click('Another one', '#challenges');
            $I->seeCurrentUrlEquals($page.'#challenges');
            $I->seeNumberOfElements('[data-challenge]', 1);
            $seen[] = $I->grabTextFrom('[data-challenge] .fs-5');
        }
        $I->assertCount(4, array_unique($seen));
        $I->dontSee('Another one', '#challenges');
        $last = $I->grabEntitiesFromRepository(ChallengeSuggestion::class)[3];
        $token = $I->grabValueFrom('#challenges input[name=_token]');
        $I->sendAjaxPostRequest('/challenges/'.$last->getId().'/answer', ['_token' => $token, 'answer' => 'replaced']); // the button is gone, and it wouldn't help
        $I->assertCount(4, $this->texts($I));

        $I->amOnPage($page);
        $I->click('Skip', '#challenges');
        $I->see('You skipped it.', '#challenges');
        $I->dontSeeElement('#challenges form');
        $I->sendAjaxPostRequest('/challenges/'.$last->getId().'/answer', ['_token' => $token, 'answer' => 'done']);
        $I->clearEntityManager();
        $I->assertSame(ChallengeAnswer::Skipped, $I->grabEntityFromRepository(ChallengeSuggestion::class, ['id' => $last->getId()])->getAnswer(), 'the first answer stays');
        $this->at($I, '2030-01-15 11:00');
        $I->assertCount(4, $this->texts($I), 'no new one after skipping');
        $I->amOnPage('/dashboard');
        $I->dontSeeElement('#challenges');
    }

    public function whenThereIsNoOtherOne(FunctionalTester $I): void
    {
        [$user, $event] = $this->haveGoing($I);
        $I->haveChallenge('The only one', ChallengeStage::BeforeEvent);
        $this->at($I, '2030-01-15 10:00');
        $I->amLoggedInAs($user);
        $I->amOnPage('/events/'.$event->getId());
        $I->click('Another one', '#challenges');
        $I->see('There is no other challenge right now.');
        $I->see('The only one', '#challenges');
        $I->click('Done', '#challenges');
        $I->see('Well done!');
        $I->see('You’ve done it.', '#challenges');
    }

    public function switchedOff(FunctionalTester $I): void
    {
        [$user, $event] = $this->haveGoing($I);
        $I->haveChallenge('Before', ChallengeStage::BeforeEvent);
        $I->haveChallenge('At', ChallengeStage::AtEvent);
        $this->at($I, '2030-01-15 10:00');
        $I->amLoggedInAs($user);
        $I->amOnPage('/settings/challenges');
        $I->uncheckOption('[name="challenge_settings[challenges]"]');
        $I->submitForm('main form', []);
        $this->at($I, '2030-01-15 18:10');
        $I->assertSame(['Before'], $this->texts($I));
        foreach (['/dashboard', '/events/'.$event->getId()] as $page) {
            $I->amOnPage($page);
            $I->dontSeeElement('#challenges');
        }
    }

    public function nobodyElsesAndNotAfterSayingNo(FunctionalTester $I): void
    {
        [$user, $event] = $this->haveGoing($I);
        $I->haveChallenge('Before', ChallengeStage::BeforeEvent);
        $this->at($I, '2030-01-15 10:00');
        $id = $I->grabEntitiesFromRepository(ChallengeSuggestion::class)[0]->getId();
        $I->grabService(EventAnswers::class)->answer($user, $event, false);
        $I->amLoggedInAs($user);
        $I->amOnPage('/events/'.$event->getId());
        $I->dontSeeElement('#challenges');
        $I->grabService(EventAnswers::class)->answer($user, $event, true);
        $I->amOnPage('/events/'.$event->getId());
        $token = $I->grabValueFrom('#challenges input[name=_token]');
        $I->sendAjaxPostRequest("/challenges/$id/answer", ['_token' => $token, 'answer' => 'x']);
        $I->seeResponseCodeIs(404);

        $I->clearEntityManager();
        $other = $I->haveReadyUser(Side::Orbit, 'other@example.com');
        $event = $I->grabEntityFromRepository(Event::class, ['id' => $event->getId()]);
        $I->grabService(EventAnswers::class)->answer($other, $event, true);
        $this->at($I, '2030-01-15 10:05');
        $I->amLoggedInAs($other);
        $I->amOnPage('/events/'.$event->getId());
        $token = $I->grabValueFrom('#challenges input[name=_token]');
        $I->sendAjaxPostRequest("/challenges/$id/answer", ['_token' => $token, 'answer' => 'done']);
        $I->seeResponseCodeIs(404);
        $I->clearEntityManager();
        $I->grabService(EventManager::class)->cancel($I->grabEntityFromRepository(Event::class, ['id' => $event->getId()]));
        $I->amOnPage('/events/'.$event->getId());
        $I->dontSeeElement('#challenges');
    }

    public function twoEventsOnOneDay(FunctionalTester $I): void
    {
        [$user] = $this->haveGoing($I);
        $I->grabService(EventAnswers::class)->answer($user, $I->haveEvent('Second', '2030-01-15 20:00'), true);
        $I->haveChallenge('Only one', ChallengeStage::BeforeEvent);
        $this->at($I, '2030-01-15 10:00');
        $I->assertSame(['Only one'], $this->texts($I));
    }

    /** The same event, the same answer: with a hidden match or without one, the pages are the same. */
    public function aHiddenMatchMakesNoDifference(FunctionalTester $I): void
    {
        $I->haveTime('2030-01-10 11:00');
        $I->haveChallenge('Before', ChallengeStage::BeforeEvent);
        $I->haveChallenge('At', ChallengeStage::AtEvent);
        $I->haveChallenge('After', ChallengeStage::AfterMatch);
        $match = $I->haveMatch();
        $alone = $I->haveAvailableUser(Side::Orbit, 'c@example.com');
        $event = $I->haveEvent('Concert', '2030-01-15 19:00');
        $manager = $I->grabService(AttemptManager::class);
        $manager->plan($match);
        $manager->sendDue(all: true);
        foreach ([...$match->getUsers(), $alone] as $user) {
            $I->grabService(EventAnswers::class)->answer($user, $event, true);
        }
        foreach (['2030-01-15 10:00' => 'Before', '2030-01-15 18:10' => 'At', '2030-01-16 08:00' => 'At'] as $time => $text) {
            $this->at($I, $time);
            $pages = [];
            foreach ([$match->getFirst(), $match->getSecond(), $alone] as $user) {
                $I->amLoggedInAs($user);
                foreach (['/events/'.$event->getId(), '/dashboard'] as $page) {
                    $I->amOnPage($page);
                    $I->see($text, '#challenges');
                    $pages[$page][] = preg_replace(['/ (value|content|nonce)="[^"]{20,}"/', '#data-challenge="\d+"|/challenges/\d+/#'], '', $I->grabAttributeFrom('#challenges', 'id').$this->section($I));
                }
                $I->amOnPage('/met');
                $I->dontSeeElement('[data-challenge]');
            }
            foreach ($pages as $page => $sections) {
                $I->assertCount(1, array_unique($sections), "$time $page");
            }
        }
        $I->assertCount(6, $this->texts($I));
    }

    public function afterAConfirmedMatchBothGetTheSame(FunctionalTester $I): void
    {
        $I->haveTime('2030-01-10 11:00');
        $match = $I->haveConfirmedMatch('a@example.com', 'b@example.com');
        [$a, $b] = $match->getUsers();
        foreach (['Walk', 'Swim', 'Sing'] as $text) {
            $I->haveChallenge($text, ChallengeStage::AfterMatch);
        }
        $I->haveChallenge('Wrong side', ChallengeStage::AfterMatch, Side::Soulmate);
        $I->haveChallenge('Harder', ChallengeStage::AfterMatch, Side::Orbit, 2);
        $this->at($I, '2030-01-11 10:59');
        $I->assertSame([], $this->texts($I));
        $this->at($I, '2030-01-11 11:00');
        $this->at($I, '2030-01-12 11:00');
        $I->assertCount(2, $this->texts($I));
        $I->assertSame($this->texts($I, $a), $this->texts($I, $b));
        $text = $this->texts($I, $b)[0];

        // What one does changes nothing for the other.
        $I->amLoggedInAs($b);
        $before = $I->grabUserPages();
        $I->amLoggedInAs($a);
        $I->amOnPage('/met');
        $I->see($text, '#challenges [data-challenge]');
        $I->click('Another one');
        $I->seeCurrentUrlEquals('/met#challenges');
        $I->dontSee($text, '#challenges [data-challenge]');
        $I->click('Done', '#challenges');
        $I->amLoggedInAs($b);
        $I->assertSame($before, $I->grabUserPages());
        $I->assertStringContainsString($text, $before['/met']);
        $I->assertStringContainsString($text, $before['/dashboard']);
    }

    public function oldMatchesGetNone(FunctionalTester $I): void
    {
        $I->haveTime('2030-01-10 11:00');
        $I->haveConfirmedMatch('a@example.com', 'b@example.com');
        $I->haveTime('2030-01-20 11:00');
        $I->haveChallenge('Late', ChallengeStage::AfterMatch);
        $this->at($I, '2030-01-20 11:00');
        $I->assertSame([], $this->texts($I));
    }

    public function inSlovenianAndInTheExport(FunctionalTester $I): void
    {
        [$user, $event] = $this->haveGoing($I);
        $I->haveChallenge('Smile', ChallengeStage::BeforeEvent);
        $user->setLocale('sl');
        $I->flushToDatabase();
        $this->at($I, '2030-01-15 10:00');
        $I->amLoggedInAs($user);
        $I->amOnPage('/events/'.$event->getId());
        $I->see('Smile (sl)', '#challenges');
        $I->see('Nikomur ne povemo', '#challenges');
        $I->click('Narejeno', '#challenges');
        $I->see('To si naredil(a).', '#challenges');
        $export = $I->grabService(DataExport::class)->of($I->grabEntityFromRepository(User::class, ['id' => $user->getId()]));
        $I->assertSame(['Smile', 'Concert', 'done'], [$export['challenges'][0]['text'], $export['challenges'][0]['event'], $export['challenges'][0]['your_answer']]);
    }

    /** @return array{User, Event} */
    private function haveGoing(FunctionalTester $I): array
    {
        $I->haveTime('2030-01-10 11:00');
        $user = $I->haveReadyUser(Side::Orbit);
        $event = $I->haveEvent('Concert', '2030-01-15 19:00');
        $I->grabService(EventAnswers::class)->answer($user, $event, true);

        return [$user, $event];
    }

    private function at(FunctionalTester $I, string $time): void
    {
        $I->haveTime($time);
        $I->grabService(SuggestionTasks::class)();
    }

    /** @return list<string> what was given, the oldest first */
    private function texts(FunctionalTester $I, ?User $user = null): array
    {
        return array_map(static fn (ChallengeSuggestion $suggestion): string => (string) $suggestion->getChallenge(), $I->grabEntitiesFromRepository(ChallengeSuggestion::class, $user ? ['user' => $user->getId()] : []));
    }

    private function section(FunctionalTester $I): string
    {
        $I->assertSame(1, preg_match('#<section[^>]*id="challenges".*?</section>#s', $I->grabPageSource(), $match));

        return $match[0];
    }
}
