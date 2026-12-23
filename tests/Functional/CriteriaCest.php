<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Interest;
use App\Entity\SearchCriteria;
use App\Entity\User;
use App\Enum\ConsentType;
use App\Enum\Gender;
use App\Enum\Goal;
use App\Enum\Side;
use App\Tests\Support\FunctionalTester;

final class CriteriaCest
{
    public function soulmateSavesEveryTier(FunctionalTester $I): void
    {
        $user = $this->login($I, Side::Soulmate);
        $I->haveConsent($user, ConsentType::SensitiveData);
        $I->amOnPage('/soulmate/criteria');
        $I->submitForm('main form', []);
        $I->see('Please choose at least one.');
        $I->see('Please choose your main goal.');
        $I->dontSeeInRepository(SearchCriteria::class);

        $hiking = $this->interest($I, 'Hiking');
        $cycling = $this->interest($I, 'Cycling');
        $I->submitForm('main form', [
            'search_criteria[minAge]' => '30',
            'search_criteria[maxAge]' => '45',
            'search_criteria[genders]' => ['woman', 'non_binary'],
            'search_criteria[goal]' => 'open',
            'search_criteria[preferences][0][0]' => $hiking,
            'search_criteria[preferences][0][1]' => $cycling,
            // Row 2 stays empty; in row 3 only an alternative is chosen.
            'search_criteria[preferences][2][1]' => 'smoking:no',
            'search_criteria[about][pets]' => 'pets:yes',
        ]);
        $I->see('Your search is saved.');
        $criteria = $this->criteria($I, $user, Side::Soulmate);
        $I->assertSame([30, 45], [$criteria->getMinAge(), $criteria->getMaxAge()]);
        $I->assertSame([Gender::Woman, Gender::NonBinary], $criteria->getGenders());
        $I->assertSame(Goal::Open, $criteria->getGoal());
        $I->assertSame([[$hiking, $cycling], ['smoking:no']], $criteria->getPreferences());
        $I->assertSame(['pets:yes'], $criteria->getAnswers());

        // The form shows what was saved, and saving again changes the same record.
        $I->seeOptionIsSelected('search_criteria[preferences][0][1]', 'Cycling');
        $I->submitForm('main form', ['search_criteria[maxAge]' => '50']);
        $I->assertCount(1, $I->grabEntitiesFromRepository(SearchCriteria::class));
        $I->assertSame(50, $this->criteria($I, $user, Side::Soulmate)->getMaxAge());
    }

    public function orbitHasItsOwnQuestions(FunctionalTester $I): void
    {
        $user = $this->login($I, Side::Orbit);
        $I->amOnPage('/orbit/criteria');
        foreach (['Woman', 'Smoking', 'relationship', 'Soulmate'] as $text) {
            $I->dontSee($text, 'main');
        }
        $I->submitForm('main form', [
            'search_criteria[goal]' => 'sport',
            'search_criteria[preferences][0][0]' => 'time:weekends',
            'search_criteria[about][time]' => ['time:evenings', 'time:weekends'],
        ]);
        $I->see('Your search is saved.');
        $criteria = $this->criteria($I, $user, Side::Orbit);
        $I->assertSame([31, 41], [$criteria->getMinAge(), $criteria->getMaxAge()], 'the default for the user’s age');
        $I->assertSame([['time:weekends']], $criteria->getPreferences());
        $I->assertSame(['time:evenings', 'time:weekends'], $criteria->getAnswers());
        $I->assertTrue($criteria->isComplete());
    }

    public function wrongValuesAreRefused(FunctionalTester $I): void
    {
        $this->login($I, Side::Orbit);
        $I->amOnPage('/orbit/criteria');
        $valid = ['search_criteria[minAge]' => '30', 'search_criteria[maxAge]' => '40', 'search_criteria[goal]' => 'sport'];
        foreach ([
            ['search_criteria[minAge]' => '17'],
            ['search_criteria[maxAge]' => '100'],
        ] as $wrong) {
            $I->submitForm('main form', $wrong + $valid);
            $I->see('Please choose an age from 18 to 99.');
        }
        $I->submitForm('main form', ['search_criteria[minAge]' => '41'] + $valid);
        $I->see('The highest age can’t be lower than the lowest.');
        $I->submitForm('main form', $valid + ['search_criteria[preferences][0][0]' => 'time:weekends', 'search_criteria[preferences][1][0]' => 'time:weekends']);
        $I->see('Please choose each preference only once.');
        $I->dontSeeInRepository(SearchCriteria::class);
    }

    public function theAgeLimitHoldsWithoutTheForm(FunctionalTester $I): void
    {
        $criteria = new SearchCriteria($I->haveUser(), Side::Orbit, 17, 30);
        $criteria->setGoal(Goal::Sport);
        $errors = $I->grabService('validator')->validate($criteria);
        $I->assertCount(1, $errors);
        $I->assertSame('minAge', $errors[0]->getPropertyPath());
    }

    public function onlyForASideThatIsOn(FunctionalTester $I): void
    {
        $this->login($I, Side::Orbit);
        $I->amOnPage('/soulmate/criteria');
        $I->seeCurrentRouteIs('app_sides');
        $I->amOnPage('/somewhere/criteria');
        $I->seeResponseCodeIs(404);
    }

    public function soulmateNeedsTheConsentAndForgetsTheGenders(FunctionalTester $I): void
    {
        $user = $this->login($I, Side::Soulmate);
        $I->amOnPage('/soulmate/criteria');
        $I->see('only after you agree');
        $I->dontSeeElement('main form');

        $I->haveConsent($user, ConsentType::SensitiveData);
        $I->haveCriteria($user, Side::Soulmate);
        $I->amOnPage('/settings/privacy/withdraw');
        $I->submitForm('#withdraw', []);
        $criteria = $this->criteria($I, $user, Side::Soulmate);
        $I->assertSame([], $criteria->getGenders());
        $I->assertFalse($criteria->isComplete());
    }

    private function login(FunctionalTester $I, Side $side): User
    {
        $user = $I->haveUser(sides: [$side]);
        $I->amLoggedInAs($user);

        return $user;
    }

    private function criteria(FunctionalTester $I, User $user, Side $side): SearchCriteria
    {
        return $I->grabEntityFromRepository(SearchCriteria::class, ['user' => $user->getId(), 'side' => $side]);
    }

    private function interest(FunctionalTester $I, string $name): string
    {
        return 'interest:'.$I->grabEntityFromRepository(Interest::class, ['name' => $name])->getId();
    }
}
