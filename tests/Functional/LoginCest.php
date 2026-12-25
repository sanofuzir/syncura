<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\UserStatus;
use App\Tests\Support\FunctionalTester;
use App\Tests\Support\Helper\AppHelper;
use Doctrine\ORM\EntityManagerInterface;

final class LoginCest
{
    public function userLogsInAndOut(FunctionalTester $I): void
    {
        $I->haveUser('user@example.com');
        $this->login($I, 'User@Example.com');

        $I->seeCurrentRouteIs('app_dashboard');
        $I->see('user@example.com', 'header');
        $I->dontSeeCookie('SYNCURA_REMEMBERME');
        $I->assertNotNull($I->grabEntityFromRepository(User::class, ['email' => 'user@example.com'])->getLastLoginAt());

        $I->submitForm('#logout', []);
        $I->dontSee('user@example.com');
        $I->seeLink('Log in');
    }

    public function rememberMeOnlyWhenAsked(FunctionalTester $I): void
    {
        $I->haveUser();
        $this->login($I, remember: true);
        $I->seeCookie('SYNCURA_REMEMBERME');
    }

    /** Cookies ignore the port, so with the default names other apps on localhost replace the login. */
    public function loginCookiesHaveTheirOwnNames(FunctionalTester $I): void
    {
        // Read from the settings: tests use a mock session with a fixed cookie name.
        $I->assertSame('SYNCURA_SESSID', $I->grabParameter('session.storage.options')['name']);

        $I->haveUser();
        $this->login($I, remember: true);
        $I->seeCookie('SYNCURA_REMEMBERME');
        $I->dontSeeCookie('REMEMBERME');
    }

    public function wrongPasswordAndUnknownEmailGetTheSameAnswer(FunctionalTester $I): void
    {
        $I->haveUser();
        $this->login($I, password: 'wrong password');
        $I->see('Invalid credentials.');
        $this->login($I, 'nobody@example.com');
        $I->see('Invalid credentials.');
    }

    public function sixthTryInAMinuteIsRefused(FunctionalTester $I): void
    {
        $I->haveUser();
        for ($i = 0; $i < 5; ++$i) {
            $this->login($I, password: 'wrong password');
        }
        $this->login($I);
        $I->see('Too many failed login attempts');
        $I->seeCurrentRouteIs('app_login');
    }

    public function blockedUserCantLogIn(FunctionalTester $I): void
    {
        $this->block($I, $I->haveUser());
        $this->login($I);
        $I->see('Your account is blocked.');

        $this->login($I, password: 'wrong password');
        $I->see('Invalid credentials.');
        $I->dontSee('blocked');
    }

    public function blockingEndsAnOpenSession(FunctionalTester $I): void
    {
        $user = $I->haveUser();
        $this->login($I);
        $I->see('user@example.com', 'header');

        $this->block($I, $user);
        $I->amOnPage('/');
        $I->dontSee('user@example.com');
    }

    private function block(FunctionalTester $I, User $user): void
    {
        $user = $I->grabEntityFromRepository(User::class, ['id' => $user->getId()]);
        $user->setStatus(UserStatus::Blocked);
        $I->grabService(EntityManagerInterface::class)->flush();
    }

    private function login(FunctionalTester $I, string $email = 'user@example.com', string $password = AppHelper::PASSWORD, bool $remember = false): void
    {
        $I->amOnPage('/login');
        $I->submitForm('main form', ['_username' => $email, '_password' => $password] + ($remember ? ['_remember_me' => 'on'] : []));
    }
}
