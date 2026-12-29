<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Challenge;
use App\Enum\ChallengeStage;
use App\Enum\ChallengeType;
use App\Enum\Side;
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
        $I->dontSeeInRepository(Challenge::class);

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
        $I->dontSeeElement('.action-delete');
        $I->amOnPage("/admin/challenge/$id/edit");
        $I->uncheckOption('[name="Challenge[active]"]');
        $this->save($I, 'edit', []);
        $I->clearEntityManager();
        $I->assertFalse($I->grabEntityFromRepository(Challenge::class, ['id' => $id])->isActive());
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

    public function onlyAdminsGetIn(FunctionalTester $I): void
    {
        $id = $I->haveChallenge('Smile.', ChallengeStage::BeforeEvent)->getId();
        $I->amLoggedInAsUser();
        foreach (['', '/new', "/$id", "/$id/edit"] as $page) {
            $I->amOnPage('/admin/challenge'.$page);
            $I->seeResponseCodeIs(403);
        }
    }

    /** @param array<string, string> $values */
    private function save(FunctionalTester $I, string $page, array $values): void
    {
        $I->submitForm("#$page-Challenge-form", array_combine(array_map(static fn (string $name): string => "Challenge[$name]", array_keys($values)), $values));
    }
}
