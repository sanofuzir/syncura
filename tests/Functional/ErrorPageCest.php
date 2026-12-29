<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\FunctionalTester;
use Codeception\Attribute\Examples;

final class ErrorPageCest
{
    public function unknownAddressIsA404(FunctionalTester $I): void
    {
        $I->amOnPage('/no-such-page');
        $I->seeResponseCodeIs(404);
    }

    /** The pages visitors see; in debug mode a real error shows Symfony's page, so they are opened by their preview. */
    #[Examples(403, 'You can’t open this page')]
    #[Examples(404, 'Page not found')]
    #[Examples(429, 'That was a bit too fast')]
    #[Examples(500, 'Something went wrong')]
    #[Examples(503, 'Something went wrong')]
    public function errorPagesAreOurs(FunctionalTester $I, \Codeception\Example $example): void
    {
        $I->amOnPage('/_error/'.$example[0]);
        $I->seeResponseCodeIs($example[0]);
        $I->see($example[1], 'h1');
        $I->seeElement('header .navbar-brand');
        $I->seeLink('Go to the home page', '/');
    }
}
