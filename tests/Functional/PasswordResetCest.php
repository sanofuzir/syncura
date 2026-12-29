<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\ResetPasswordRequest;
use App\Entity\User;
use App\Enum\UserStatus;
use App\Tests\Support\FunctionalTester;
use App\Tests\Support\Helper\AppHelper;
use Doctrine\ORM\EntityManagerInterface;

final class PasswordResetCest
{
    private const NEW_PASSWORD = 'a brand new password';

    public function userSetsANewPassword(FunctionalTester $I): void
    {
        $I->haveUser(emailVerified: false);
        $this->ask($I, 'User@example.com');
        $I->seeCurrentRouteIs('app_forgotten_password_sent');
        $link = $I->grabLinkFromEmail('user@example.com');

        $I->amOnPage($link);
        $I->seeCurrentUrlEquals('/reset-password/new'); // no token in the address
        $I->submitForm('main form', ['new_password[password]' => 'short']);
        $I->see('at least 12 characters');
        $I->submitForm('main form', ['new_password[password]' => self::NEW_PASSWORD]);
        $I->seeCurrentRouteIs('app_login');
        $I->see('Your password has been changed.');
        $I->seeInRepository(User::class, ['email' => 'user@example.com', 'emailVerified' => true]);

        $I->assertContains('Your password was changed', $I->grabQueuedSubjects('user@example.com'));

        $this->login($I, AppHelper::PASSWORD);
        $I->see('Invalid credentials.');
        $this->login($I, self::NEW_PASSWORD);
        $I->see('user@example.com', 'header');

        $I->amOnPage($link);
        $I->see('already used');
    }

    public function otherSessionsEnd(FunctionalTester $I): void
    {
        $I->haveUser();
        $this->login($I, AppHelper::PASSWORD);
        $I->see('user@example.com', 'header');

        // As if done in another browser: the stored password changes, this session stays as it was.
        $user = $I->grabEntityFromRepository(User::class, ['email' => 'user@example.com']);
        $user->setPassword('another hash');
        $I->grabService(EntityManagerInterface::class)->flush();

        $I->amOnPage('/');
        $I->dontSee('user@example.com');
    }

    public function sameAnswerForAnUnknownOrBlockedUser(FunctionalTester $I): void
    {
        $user = $I->haveUser('blocked@example.com');
        $user->setStatus(UserStatus::Blocked);
        $I->grabService(EntityManagerInterface::class)->flush();

        foreach (['nobody@example.com', 'blocked@example.com'] as $email) {
            $this->ask($I, $email);
            $I->seeCurrentRouteIs('app_forgotten_password_sent');
            $I->assertSame([], $I->grabQueuedEmails($email));
        }
    }

    public function expiredLinkIsRefused(FunctionalTester $I): void
    {
        $I->haveUser();
        $this->ask($I, 'user@example.com');
        $link = $I->grabLinkFromEmail('user@example.com');
        $I->grabService(EntityManagerInterface::class)
            ->createQuery('UPDATE '.ResetPasswordRequest::class.' r SET r.expiresAt = :past')
            ->execute(['past' => new \DateTimeImmutable('-1 minute')]);
        $I->grabService(EntityManagerInterface::class)->clear();

        $I->amOnPage($link);
        $I->see('has expired');
    }

    private function ask(FunctionalTester $I, string $email): void
    {
        $I->amOnPage('/reset-password');
        $I->submitForm('main form', ['forgotten_password[email]' => $email]);
    }

    private function login(FunctionalTester $I, string $password): void
    {
        $I->amOnPage('/login');
        $I->submitForm('main form', ['_username' => 'user@example.com', '_password' => $password]);
    }
}
