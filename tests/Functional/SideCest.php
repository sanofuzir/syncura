<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\Side;
use App\Side\SideManager;
use App\Tests\Support\FunctionalTester;

final class SideCest
{
    public function firstLoginAsksWhichSide(FunctionalTester $I): void
    {
        $user = $I->haveUser(sides: null);
        $I->amLoggedInAs($user);
        $I->amOnPage('/');
        $I->seeCurrentRouteIs('app_welcome');
        $I->see('Find a partner');
        $I->see('Find friends');

        $I->submitForm('main form', []);
        $I->see('Please choose at least one.');
        $I->submitForm('main form', ['choose_sides[sides]' => ['orbit']]);
        $I->seeCurrentRouteIs('app_dashboard');
        $this->seeActive($I, $user, Side::Orbit);

        $I->amOnPage('/welcome');
        $I->seeCurrentRouteIs('app_sides');
    }

    public function eachSideIsSwitchedWithoutTheOther(FunctionalTester $I): void
    {
        $user = $I->amLoggedInAsUser();
        $I->amOnPage('/settings/sides');
        $this->seeActive($I, $user);

        $I->submitForm('#side-soulmate form', []);
        $I->see('Soulmate is on.', '.alert-success');
        $this->seeActive($I, $user, Side::Soulmate);

        $I->submitForm('#side-orbit form', []);
        $this->seeActive($I, $user, Side::Soulmate, Side::Orbit);

        $I->submitForm('#side-soulmate form', []);
        $I->see('Soulmate is off.');
        $I->see('Off', '#side-soulmate .badge');
        $I->see('On', '#side-orbit .badge');
        $this->seeActive($I, $user, Side::Orbit);
    }

    public function switchingNeedsTheToken(FunctionalTester $I): void
    {
        $user = $I->amLoggedInAsUser();
        $I->sendAjaxPostRequest('/soulmate/on', []);
        $this->seeActive($I, $user);
    }

    public function adminsArentAsked(FunctionalTester $I): void
    {
        $I->amLoggedInAs($I->haveUser('admin@example.com', ['ROLE_ADMIN'], sides: null));
        $I->amOnPage('/admin');
        $I->seeCurrentRouteIs('admin');
    }

    private function seeActive(FunctionalTester $I, User $user, Side ...$sides): void
    {
        $user = $I->grabEntityFromRepository(User::class, ['id' => $user->getId()]);
        $I->assertSame($sides, $I->grabService(SideManager::class)->getActive($user));
    }
}
