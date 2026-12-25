<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Tests\Support\FunctionalTester;
use App\Tests\Support\Helper\AppHelper;

final class EmailVerificationCest
{
    public function newUserConfirmsTheAddress(FunctionalTester $I): void
    {
        $I->amOnPage('/register');
        $I->submitForm('form[name=registration]', ['registration[email]' => 'new@example.com', 'registration[password]' => AppHelper::PASSWORD, 'registration[dateOfBirth]' => '1990-05-15', 'registration[agreeTerms]' => '1']);
        $I->assertSame(['Confirm your email address'], $I->grabQueuedSubjects('new@example.com'));
        $I->assertFalse($I->grabEntityFromRepository(User::class, ['email' => 'new@example.com'])->isEmailVerified());

        $I->amOnPage($I->grabLinkFromEmail('new@example.com'));
        $I->seeCurrentRouteIs('app_login');
        $I->see('your email address is confirmed', '.alert-success');
        $I->seeInRepository(User::class, ['email' => 'new@example.com', 'emailVerified' => true]);
    }

    public function unverifiedUserSeesOnlyTheConfirmPage(FunctionalTester $I): void
    {
        $I->amLoggedInAs($I->haveUser(emailVerified: false));
        $I->amOnPage('/');
        $I->seeCurrentRouteIs('app_verify_email_pending');
        $I->see('user@example.com', 'main');

        $I->submitForm('#logout', []);
        $I->seeCurrentRouteIs('app_home');
    }

    public function newLinkOnlyOnceAMinute(FunctionalTester $I): void
    {
        $I->amLoggedInAs($I->haveUser(emailVerified: false));
        $I->amOnPage('/verify-email/pending');
        $I->submitForm('#resend', []);
        $I->see('We sent you a new link.');
        $I->submitForm('#resend', []);
        $I->see('Please wait a minute');
        $I->assertCount(1, $I->grabQueuedEmails('user@example.com'));

        $I->amOnPage($I->grabLinkFromEmail('user@example.com'));
        $I->seeCurrentRouteIs('app_dashboard');
    }

    public function changedOrExpiredLinkIsRefused(FunctionalTester $I): void
    {
        $I->amLoggedInAs($I->haveUser(emailVerified: false));
        $I->amOnPage('/verify-email/pending');
        $I->submitForm('#resend', []);
        $link = $I->grabLinkFromEmail('user@example.com');
        // The signed expiry time is one hour from now.
        parse_str((string) parse_url($link, \PHP_URL_QUERY), $query);
        $I->assertEqualsWithDelta(time() + 3600, (int) $query['_expiration'], 10);

        foreach ([str_replace('_expiration=', '_expiration=9', $link), '/verify-email?id=1'] as $bad) {
            $I->amOnPage($bad);
            $I->see('This link no longer works.', '.alert-danger');
            $I->dontSee('Log in to get a new one');
            $I->seeElement('#resend');
        }
        $I->seeInRepository(User::class, ['email' => 'user@example.com', 'emailVerified' => false]);
    }

    public function badLinkForAGuestAndForAConfirmedUser(FunctionalTester $I): void
    {
        $I->amOnPage('/verify-email?id=1');
        $I->seeCurrentRouteIs('app_login');
        $I->see('This link is not valid or has expired. Log in to get a new one.');

        $I->amLoggedInAsUser();
        $I->amOnPage('/verify-email?id=1');
        $I->seeCurrentRouteIs('app_dashboard');
        $I->see('Your email is already confirmed.', '.alert-info');
    }
}
