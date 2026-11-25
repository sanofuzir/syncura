<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\FunctionalTester;

final class HomeCest
{
    public function homePageShowsTheAppName(FunctionalTester $I): void
    {
        $I->amOnPage('/');
        $I->seeResponseCodeIsSuccessful();
        $I->see('SynCura', 'h1');
    }
}
