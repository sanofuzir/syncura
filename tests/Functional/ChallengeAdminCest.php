<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\AdminLog;
use App\Entity\Challenge;
use App\Entity\ChallengeSuggestion;
use App\Entity\Event;
use App\Entity\HiddenMatch;
use App\Entity\User;
use App\Entity\UserBlock;
use App\Enum\AdminAction;
use App\Enum\ChallengeStage;
use App\Enum\ChallengeType;
use App\Enum\EventStatus;
use App\Enum\Side;
use App\Event\EventAnswers;
use App\Tests\Support\FunctionalTester;

final class ChallengeAdminCest
{
    private const VALID = ['text' => 'Say hello.', 'translations][sl' => 'Pozdravi.', 'difficulty' => '2', 'stage' => '1', 'type' => '1', 'side' => ''];

    public function adminAddsEditsAndSwitchesOff(FunctionalTester $I): void
    {
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/challenge/new');
        foreach (['0', '6', ''] as $difficulty) {
            $this->save($I, 'new', ['difficulty' => $difficulty] + self::VALID);
            $I->seeResponseCodeIs(422);
            $I->see('Enter a number from 1 to 5.');
        }
        foreach (['text', 'translations][sl'] as $field) {
            $this->save($I, 'new', [$field => ''] + self::VALID);
            $I->seeResponseCodeIs(422);
            $I->see('Enter the text.');
        }
        // Letters, not bytes: č has two.
        foreach (['text' => 'textarea[name="Challenge[text]"]', 'translations][sl' => 'textarea[name="Challenge[translations][sl]"]'] as $field => $selector) {
            $this->save($I, 'new', [$field => str_repeat('č', 201)] + self::VALID);
            $I->seeResponseCodeIs(422);
            $I->see('Use up to 200 characters. This text has 201.');
            $I->dontSeeElement($selector.'[maxlength]'); // the browser would cut a pasted text without a word
        }
        $I->dontSeeInRepository(Challenge::class);
        $this->save($I, 'new', ['text' => str_repeat('č', 200), 'translations][sl' => str_repeat('š', 200)] + self::VALID);
        $I->seeInRepository(Challenge::class, ['text' => str_repeat('č', 200)]);
        $I->amOnPage('/admin/challenge/new');

        $this->save($I, 'new', self::VALID);
        $challenge = $I->grabEntityFromRepository(Challenge::class, ['text' => 'Say hello.']);
        $I->assertSame([ChallengeStage::AtEvent, ChallengeType::Dare, 2, null, false, 'Pozdravi.'], [$challenge->getStage(), $challenge->getType(), $challenge->getDifficulty(), $challenge->getSide(), $challenge->isActive(), $challenge->getNameIn('sl')]);

        $id = $challenge->getId();
        $I->amOnPage("/admin/challenge/$id/edit");
        $I->checkOption('[name="Challenge[active]"]');
        $this->save($I, 'edit', ['text' => 'Say hello to somebody.', 'side' => '1']);
        $I->clearEntityManager();
        $challenge = $I->grabEntityFromRepository(Challenge::class, ['id' => $id]);
        $I->assertSame(['Say hello to somebody.', Side::Orbit, true], [$challenge->getText(), $challenge->getSide(), $challenge->isActive()]);

        $I->amOnPage("/admin/challenge/$id");
        $I->see('Pozdravi.');
        $I->see('2 of 5');
        $I->dontSeeElement('.action-delete');
        $I->amOnPage("/admin/challenge/$id/edit");
        $I->uncheckOption('[name="Challenge[active]"]');
        $this->save($I, 'edit', []);
        $I->clearEntityManager();
        $I->assertFalse($I->grabEntityFromRepository(Challenge::class, ['id' => $id])->isActive());
        $I->amOnPage("/admin/challenge/$id/send");
        $I->seeResponseCodeIs(404);
    }

    public function sortingAndFilters(FunctionalTester $I): void
    {
        $dare = $I->haveChallenge('Last', ChallengeStage::AfterMatch, Side::Soulmate);
        $dare->setType(ChallengeType::Dare);
        $I->haveChallenge('Third', ChallengeStage::AtEvent, Side::Orbit, 2, active: false);
        $I->haveChallenge('Second', ChallengeStage::BeforeEvent, null, 5);
        $I->haveChallenge('First', ChallengeStage::BeforeEvent, null, 1);
        $I->flushToDatabase();
        $I->amLoggedInAsAdmin();
        foreach ([
            '' => ['First', 'Second', 'Third', 'Last'],
            'filters[type][comparison]=%3D&filters[type][value]=dare' => ['Last'],
            'filters[difficulty][comparison]=%3D&filters[difficulty][value]=5' => ['Second'],
            'filters[stage][comparison]=%3D&filters[stage][value]=1' => ['First', 'Second'],
            'filters[side]=both' => ['First', 'Second'],
            'filters[side]=orbit' => ['Third'],
            'filters[side]=soulmate' => ['Last'],
            'filters[active]=0' => ['Third'],
        ] as $filter => $expected) {
            $I->amOnPage('/admin/challenge?'.$filter);
            $I->seeResponseCodeIsSuccessful();
            $I->assertSame($expected, array_map(trim(...), $I->grabMultiple('table.datagrid tbody td[data-column=text]')), $filter);
        }
    }

    public function difficultyIsShownOutOfFive(FunctionalTester $I): void
    {
        $id = $I->haveChallenge('Smile.', ChallengeStage::BeforeEvent, null, 3)->getId();
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/challenge');
        $I->assertSame(['3 of 5'], array_map(trim(...), $I->grabMultiple('table.datagrid tbody td[data-column=difficulty]')));
        $I->amOnPage("/admin/challenge/$id");
        $I->see('3 of 5');
        $I->amOnPage("/admin/challenge/$id/edit");
        $I->seeInField('Challenge[difficulty]', '3'); // still a number
    }

    public function onlyAdminsGetIn(FunctionalTester $I): void
    {
        $id = $I->haveChallenge('Smile.', ChallengeStage::BeforeEvent)->getId();
        $I->amLoggedInAsUser();
        foreach (['', '/new', "/$id", "/$id/edit", "/$id/send"] as $page) {
            $I->amOnPage('/admin/challenge'.$page);
            $I->seeResponseCodeIs(403);
        }
    }

    public function sendToEverybodyWhoIsGoing(FunctionalTester $I): void
    {
        $challenge = $I->haveChallenge('Smile.', ChallengeStage::BeforeEvent, Side::Orbit);
        $event = $I->haveEvent('Concert');
        $I->haveEvent('Only Soulmate', side: Side::Soulmate);
        $I->haveEvent('Draft', status: EventStatus::Draft);
        foreach (['going' => [Side::Orbit, true], 'off' => [Side::Orbit, true], 'not' => [Side::Orbit, false], 'soulmate' => [Side::Soulmate, true]] as $name => [$side, $going]) {
            $user = $I->haveReadyUser($side, "$name@example.com");
            $user->setChallenges('off' !== $name);
            $I->grabService(EventAnswers::class)->answer($user, $event, $going);
        }
        $I->flushToDatabase();
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/challenge/'.$challenge->getId());
        $I->click('Send');
        $I->see('Concert', 'select');
        $I->dontSee('Only Soulmate', 'select');
        $I->dontSee('Draft', 'select');
        $I->submitForm('#admin-action', []);
        $I->seeResponseCodeIs(422);
        $I->see('Choose one.');
        $I->submitForm('#admin-action', ['challenge_send[target]' => (string) $event->getId()]);
        $I->see('Concert', '#challenge-confirm');
        $I->see('People who will get it: 1.');
        $I->assertSame([], $this->receivers($I)); // nothing is sent yet
        $I->dontSeeInRepository(AdminLog::class);
        $I->submitForm('#admin-action', []);
        $I->see('People who got it: 1.');
        $I->assertSame(['going@example.com'], $this->receivers($I));
        $this->seeLog($I, 1);

        // Again: nobody gets the same one twice.
        $I->amOnPage('/admin/challenge/'.$challenge->getId().'/send');
        $token = $I->grabValueFrom('[name="challenge_send[_token]"]');
        $I->submitForm('#admin-action', ['challenge_send[target]' => (string) $event->getId()]);
        $I->see('Nobody would get it');
        $I->dontSeeElement('#challenge-confirm button');
        $I->sendAjaxPostRequest('/admin/challenge/'.$challenge->getId().'/send', ['challenge_send' => ['target' => (string) $event->getId(), '_token' => $token], 'people' => '0']);
        $I->see('Nobody would get it');
        $I->assertCount(1, $this->receivers($I));
        $this->seeLog($I, 1);
        $I->amOnPage('/admin/admin-log');
        $I->see('Challenge sent', 'table');
        $I->assertSame([], $I->grabQueuedEmails('going@example.com'));
    }

    public function aNewNumberHasToBeConfirmedAgain(FunctionalTester $I): void
    {
        $challenge = $I->haveChallenge('Smile.', ChallengeStage::AtEvent);
        $event = $I->haveEvent('Concert');
        $answers = $I->grabService(EventAnswers::class);
        $answers->answer($I->haveReadyUser(Side::Orbit, 'first@example.com'), $event, true);
        $late = $I->haveReadyUser(Side::Orbit, 'late@example.com');
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/challenge/'.$challenge->getId().'/send');
        $I->submitForm('#admin-action', ['challenge_send[target]' => (string) $event->getId()]);
        $I->see('People who will get it: 1. They see it when the event starts.');
        $I->dontSee('The number of people has changed');
        $I->grabService(EventAnswers::class)->answer($I->grabEntityFromRepository(User::class, ['id' => $late->getId()]), $I->grabEntityFromRepository(Event::class, ['id' => $event->getId()]), true);
        $I->submitForm('#admin-action', []);
        $I->see('The number of people has changed. Nothing is sent yet.');
        $I->see('People who will get it: 2.');
        $I->assertSame([], $this->receivers($I));
        $I->submitForm('#admin-action', []);
        $I->see('People who got it: 2.');
        $I->assertCount(2, $this->receivers($I));
    }

    public function sendToBothOfAConfirmedMatch(FunctionalTester $I): void
    {
        $challenge = $I->haveChallenge('Go for a walk.', ChallengeStage::AfterMatch);
        $confirmed = $I->haveConfirmedMatch('a@example.com', 'b@example.com');
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/challenge/'.$challenge->getId().'/send');
        $I->submitForm('#admin-action', ['challenge_send[target]' => (string) $confirmed->getId()]);
        $I->see('People who will get it: 2.');
        $I->assertSame([], $this->receivers($I));
        $I->submitForm('#admin-action', []);
        $I->see('People who got it: 2.');
        $I->assertSame(['a@example.com', 'b@example.com'], $this->receivers($I));
        $this->seeLog($I, 1);
    }

    public function aHiddenMatchCantBeChosen(FunctionalTester $I): void
    {
        $after = $I->haveChallenge('Go for a walk.', ChallengeStage::AfterMatch)->getId();
        $before = $I->haveChallenge('Smile.', ChallengeStage::BeforeEvent)->getId();
        $hidden = $I->haveMatch()->getId();
        $I->haveEvent();
        $blocked = $I->haveConfirmedMatch('c@example.com', 'd@example.com');
        $I->haveInRepository(new UserBlock($blocked->getFirst(), $blocked->getSecond(), new \DateTimeImmutable()));
        $blocked = $blocked->getId();
        $I->amLoggedInAsAdmin();
        $I->stopFollowingRedirects();
        foreach ([$after => [$hidden, $blocked], $before => ['match-'.$hidden]] as $challenge => $targets) {
            $I->amOnPage("/admin/challenge/$challenge/send");
            $I->dontSee('Match '.$hidden, 'select');
            $I->dontSee('a@example.com');
            $token = $I->grabValueFrom('[name="challenge_send[_token]"]');
            foreach ($targets as $target) {
                $I->sendAjaxPostRequest("/admin/challenge/$challenge/send", ['challenge_send' => ['target' => (string) $target, '_token' => $token], 'people' => '2']);
                $I->seeResponseCodeIs(422);
            }
        }
        $I->assertSame([], $this->receivers($I));
        $I->dontSeeInRepository(AdminLog::class);
        // Not by mistake in the code either.
        $I->expectThrowable(\LogicException::class, static fn () => new ChallengeSuggestion(
            $I->grabEntityFromRepository(HiddenMatch::class, ['id' => $hidden])->getFirst(),
            $I->grabEntityFromRepository(Challenge::class, ['id' => $after]),
            $I->haveEvent(),
            $I->grabEntityFromRepository(HiddenMatch::class, ['id' => $hidden]),
            new \DateTimeImmutable(),
        ));
    }

    /** @return list<string> */
    private function receivers(FunctionalTester $I): array
    {
        return array_map(static fn (ChallengeSuggestion $suggestion): string => $suggestion->getUser()->getEmail(), $I->grabEntitiesFromRepository(ChallengeSuggestion::class));
    }

    private function seeLog(FunctionalTester $I, int $count): void
    {
        $entries = $I->grabEntitiesFromRepository(AdminLog::class, ['action' => AdminAction::SendChallenge]);
        $I->assertCount($count, $entries);
        $I->assertSame('admin@example.com', $entries[0]->getAdmin()?->getEmail());
        $I->assertStringNotContainsString('@', (string) $entries[0]->getReason());
    }

    /** @param array<string, string> $values */
    private function save(FunctionalTester $I, string $page, array $values): void
    {
        $I->submitForm("#$page-Challenge-form", array_combine(array_map(static fn (string $name): string => "Challenge[$name]", array_keys($values)), $values));
    }
}
