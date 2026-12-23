<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Account\AccountModerator;
use App\Availability\Availability;
use App\Entity\City;
use App\Entity\User;
use App\Enum\Side;
use App\Message\CheckAvailability;
use App\MessageHandler\CheckAvailabilityHandler;
use App\Repository\VerificationRepository;
use App\Tests\Support\FunctionalTester;
use Doctrine\ORM\EntityManagerInterface;

final class AvailabilityCest
{
    private const OFF = 'You’re not available for a match any more';

    public function switchesOnAndOff(FunctionalTester $I): void
    {
        $user = $I->haveReadyUser(Side::Orbit);
        $I->amLoggedInAs($user);
        $I->amOnPage('/');
        $I->click('Orbit', 'header');
        $I->see('I’m available for a match');
        $I->see('Off', '#availability .badge');
        $I->dontSeeElement('header a[href="/soulmate"]');

        $I->submitForm('#availability form', []);
        $I->see('You’re available for a match.', '.alert-success');
        $I->see('On', '#availability .badge');
        $this->seeAvailable($I, $user, Side::Orbit);

        $I->submitForm('#availability form', []);
        $I->see('Off', '#availability .badge');
        $this->seeAvailable($I, $user);
        $I->assertSame([], $I->grabQueuedEmails($user->getEmail()), 'no email when the user does it');
    }

    public function newUserSeesWhatIsMissing(FunctionalTester $I): void
    {
        $user = $I->haveUser(sides: [Side::Soulmate]);
        $I->amLoggedInAs($user);
        $I->amOnPage('/soulmate');
        foreach (['Get verified', 'Agree that we save your sensitive answers', 'Complete your profile', 'Say who you’re looking for'] as $todo) {
            $I->seeLink($todo);
        }
        $I->dontSeeElement('#availability form');
    }

    public function closedCityKeepsTheSwitchOff(FunctionalTester $I): void
    {
        $user = $I->haveReadyUser(Side::Orbit);
        $I->amLoggedInAs($user);
        $I->amOnPage('/orbit');
        $I->grabEntityFromRepository(City::class, ['name' => 'Ljubljana'])->setOpen(false);
        $I->grabService(EntityManagerInterface::class)->flush();
        $I->submitForm('#availability form', []); // the page was opened before the city closed
        $I->see('Something is still missing.', '.alert-warning');
        $I->see('Wait until SynCura opens in your city');
        $this->seeAvailable($I, $user);
    }

    public function sideOffAlsoSwitchesTheAvailabilityOff(FunctionalTester $I): void
    {
        $user = $this->haveAvailable($I, Side::Orbit);
        $I->amLoggedInAs($user);
        $I->amOnPage('/settings/sides');
        $I->submitForm('#side-orbit form', []);
        $I->submitForm('#side-orbit form', []); // on again
        $this->seeAvailable($I, $user);
        $I->amOnPage('/orbit');
        $I->see('Off', '#availability .badge');
    }

    public function withdrawnConsentSwitchesOffAtOnce(FunctionalTester $I): void
    {
        $user = $this->haveAvailable($I, Side::Soulmate);
        $I->amLoggedInAs($user);
        $I->amOnPage('/settings/privacy/withdraw');
        $I->submitForm('#withdraw', []);
        $I->see('Matching has stopped');
        $this->seeAvailable($I, $user);
        $I->assertFalse($I->grabService(Availability::class)->isSwitchedOn($this->reload($I, $user), Side::Soulmate), 'not only blocked, really off');
    }

    public function blockedUserGetsOneEmail(FunctionalTester $I): void
    {
        $user = $this->haveAvailable($I, Side::Orbit);
        $admin = $I->haveUser('admin@example.com', ['ROLE_ADMIN']);
        $I->grabService(AccountModerator::class)->block($user, $admin, 'Test');
        $I->assertSame([self::OFF], $I->grabQueuedSubjects($user->getEmail()));
        $I->grabService(AccountModerator::class)->unblock($user, $admin);
        $this->seeAvailable($I, $user);
    }

    public function changedProfileIsCheckedAtOnce(FunctionalTester $I): void
    {
        $user = $this->haveAvailable($I, Side::Orbit);
        $closed = $I->haveCity('Berlin', open: false);
        $I->amLoggedInAs($user);
        $I->amOnPage('/settings/profile');
        $I->submitForm('main form', ['profile[city]' => (string) $closed->getId()]);
        $this->seeAvailable($I, $user);
        $emails = $I->grabQueuedEmails($user->getEmail());
        $I->assertCount(1, $emails);
        $I->assertStringContainsString('isn’t open in your city', html_entity_decode((string) $emails[0]->getHtmlBody(), \ENT_QUOTES | \ENT_HTML5));
    }

    public function hourlyCheckFindsAnExpiredVerification(FunctionalTester $I): void
    {
        $user = $this->haveAvailable($I, Side::Orbit);
        $other = $I->haveUser('other@example.com');
        $check = $I->grabService(CheckAvailabilityHandler::class);
        $check(new CheckAvailability());
        $this->seeAvailable($I, $user, Side::Orbit);
        $I->assertSame([], $I->grabQueuedEmails($user->getEmail()));

        $I->grabService(VerificationRepository::class)->findLatest($user)->expire(new \DateTimeImmutable('-1 minute'));
        $I->grabService(EntityManagerInterface::class)->flush();
        $this->seeAvailable($I, $user); // matching stops even before the check
        $check(new CheckAvailability());
        $check(new CheckAvailability());
        $I->assertSame([self::OFF], $I->grabQueuedSubjects($user->getEmail()));
        $I->assertSame([], $I->grabQueuedEmails($other->getEmail()));
    }

    private function haveAvailable(FunctionalTester $I, Side $side): User
    {
        $user = $I->haveReadyUser($side);
        $I->assertTrue($I->grabService(Availability::class)->switchOn($user, $side));

        return $user;
    }

    private function reload(FunctionalTester $I, User $user): User
    {
        return $I->grabEntityFromRepository(User::class, ['id' => $user->getId()]);
    }

    private function seeAvailable(FunctionalTester $I, User $user, Side ...$sides): void
    {
        $user = $this->reload($I, $user);
        $available = array_filter(Side::cases(), static fn (Side $side): bool => $I->grabService(Availability::class)->isAvailable($user, $side));
        $I->assertSame($sides, array_values($available));
    }
}
