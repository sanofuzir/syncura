<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\FunctionalTester;

final class HomeCest
{
    public function homePageUsesTheLayout(FunctionalTester $I): void
    {
        $I->amOnPage('/');
        $I->seeResponseCodeIsSuccessful();
        $I->see('SynCura', 'h1');
        $I->see('Soulmate', 'h2');
        $I->see('Orbit', 'h2');
        $I->seeElement('header .navbar-brand img');
        $I->seeElement('header nav#main-menu');
        $I->seeElement('meta[name=viewport]');
        $I->seeElement('footer');
    }
}
