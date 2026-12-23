<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\UserStatus;
use App\Tests\Support\FunctionalTester;
use App\Tests\Support\Helper\AppHelper;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class RegistrationCest
{
    public function visitorCreatesAnAccount(FunctionalTester $I): void
    {
        $this->register($I, ' New.Person@Example.com ');

        $I->seeCurrentRouteIs('app_register_done');
        $I->see('Check your email', 'h1');
        $user = $I->grabEntityFromRepository(User::class, ['email' => 'new.person@example.com']);
        $I->assertSame(UserStatus::Active, $user->getStatus());
        $I->assertSame(['ROLE_USER'], $user->getRoles());
        $I->assertNull($user->getLastLoginAt());
        $I->assertTrue($I->grabService(UserPasswordHasherInterface::class)->isPasswordValid($user, AppHelper::PASSWORD));
    }

    public function anExistingEmailLooksTheSameButItsOwnerIsTold(FunctionalTester $I): void
    {
        $owner = $I->haveUser('owner@example.com');
        $hash = $owner->getPassword();

        $this->register($I, 'OWNER@example.com', 'another long password');

        $I->seeCurrentRouteIs('app_register_done');
        $I->see('Check your email', 'h1');
        $I->dontSee('already');
        $I->assertCount(1, $I->grabEntitiesFromRepository(User::class, ['email' => 'owner@example.com']));
        $I->assertSame($hash, $I->grabEntityFromRepository(User::class, ['email' => 'owner@example.com'])->getPassword());
        $I->assertSame(['You already have a SynCura account'], $I->grabQueuedSubjects('owner@example.com'));
    }

    public function similarAddressWithAnAccentIsAnotherPerson(FunctionalTester $I): void
    {
        $I->haveUser('jose@example.com');
        $I->assertNull($I->grabService(\App\Repository\UserRepository::class)->findOneByEmail('josé@example.com'));
    }

    public function shortPasswordAndWrongEmailAreRefused(FunctionalTester $I): void
    {
        $this->register($I, 'not-an-email', 'short');

        $I->see('valid email address');
        $I->see('at least 12 characters');
        $I->dontSeeInRepository(User::class);
    }

    public function registrationIsLimitedPerAddress(FunctionalTester $I): void
    {
        for ($i = 0; $i < 10; ++$i) {
            $this->register($I, "person$i@example.com");
            $I->seeCurrentRouteIs('app_register_done');
        }
        $this->register($I, 'person10@example.com');
        $I->see('Too many attempts.');
        $I->dontSeeInRepository(User::class, ['email' => 'person10@example.com']);
    }

    private function register(FunctionalTester $I, string $email, string $password = AppHelper::PASSWORD): void
    {
        $I->amOnPage('/register');
        $I->submitForm('form[name=registration]', ['registration[email]' => $email, 'registration[password]' => $password]);
    }
}
