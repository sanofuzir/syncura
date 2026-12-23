<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\UserStatus;
use App\Repository\ConsentRepository;
use App\Tests\Support\FunctionalTester;
use App\Tests\Support\Helper\AppHelper;
use Codeception\Attribute\Examples;
use Codeception\Example;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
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
        $I->assertSame('1990-05-15', $user->getDateOfBirth()->format('Y-m-d'));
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

    public function theTermsAreRequiredAndRecorded(FunctionalTester $I): void
    {
        $I->amOnPage('/register');
        $I->dontSeeCheckboxIsChecked('registration[agreeTerms]');
        $this->register($I, 'person@example.com', agree: false);
        $I->see('Please tick the box to continue.');
        $I->dontSeeInRepository(User::class);

        $this->register($I, 'person@example.com');
        $user = $I->grabEntityFromRepository(User::class, ['email' => 'person@example.com']);
        $consents = $I->grabService(ConsentRepository::class)->findCurrent($user);
        $I->assertSame(['terms', 'privacy'], array_keys($consents));
        $I->assertSame('draft-1', $consents['terms']->getVersion());
    }

    /** Noon in Ljubljana on 22 December 2026. */
    #[Examples('2008-12-22', null)]
    #[Examples('2008-12-23', 'SynCura is only for people aged 18 or over.')]
    #[Examples('2009-06-01', 'SynCura is only for people aged 18 or over.')]
    #[Examples('2027-01-01', 'Please enter a valid date of birth.')]
    #[Examples('1900-01-01', 'Please enter a valid date of birth.')]
    #[Examples('', 'Please enter your date of birth.')]
    public function onlyAdultsGetAnAccount(FunctionalTester $I, Example $example): void
    {
        Clock::set(new MockClock('2026-12-22 12:00:00', 'Europe/Ljubljana'));
        try {
            $this->register($I, 'person@example.com', dateOfBirth: $example[0]);
        } finally {
            Clock::set(new NativeClock());
        }

        if (null === $example[1]) {
            $I->seeCurrentRouteIs('app_register_done');
            $I->seeInRepository(User::class, ['email' => 'person@example.com']);
        } else {
            $I->see($example[1], '.invalid-feedback');
            $I->dontSeeInRepository(User::class);
            $I->assertSame([], $I->grabQueuedEmails('person@example.com'));
        }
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

    private function register(FunctionalTester $I, string $email, string $password = AppHelper::PASSWORD, string $dateOfBirth = '1990-05-15', bool $agree = true): void
    {
        $I->amOnPage('/register');
        $I->submitForm('form[name=registration]', ['registration[email]' => $email, 'registration[password]' => $password, 'registration[dateOfBirth]' => $dateOfBirth] + ($agree ? ['registration[agreeTerms]' => '1'] : []));
    }
}
