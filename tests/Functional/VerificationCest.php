<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\AdminLog;
use App\Entity\User;
use App\Entity\Verification;
use App\Enum\AdminAction;
use App\Enum\VerificationStatus;
use App\Tests\Support\FunctionalTester;
use App\Verification\VerificationManager;
use Doctrine\ORM\EntityManagerInterface;

final class VerificationCest
{
    public function unverifiedUserIsKeptOutAndGetsInAfterwards(FunctionalTester $I): void
    {
        $user = $I->amLoggedInAsUser();
        $I->amOnPage('/_dev/verified-only');
        $I->seeCurrentRouteIs('app_verification');
        $I->see('Not started', '#verification-status');

        $I->submitForm('#start-verification', []);
        $I->seeCurrentRouteIs('_dev_verification');
        $I->submitForm('#fake-verified', []);
        $I->seeCurrentRouteIs('app_verification');
        $I->see('Verified', '#verification-status');
        $I->dontSeeElement('#start-verification');

        $I->amOnPage('/_dev/verified-only');
        $I->see('Only for verified adults.');
        $saved = $I->grabEntityFromRepository(Verification::class, ['user' => $user->getId()]);
        $I->assertSame((new \DateTimeImmutable('+12 months'))->format('Y-m-d'), $saved->getValidUntil()->format('Y-m-d'));
    }

    public function visitorsHaveToLogIn(FunctionalTester $I): void
    {
        foreach (['/_dev/verified-only', '/settings/verification'] as $page) {
            $I->amOnPage($page);
            $I->seeCurrentRouteIs('app_login');
        }
    }

    public function expiredVerificationAndMinorsAreKeptOut(FunctionalTester $I): void
    {
        $user = $I->amLoggedInAsUser();
        $I->haveVerification($user, '-1 minute');
        $I->amOnPage('/_dev/verified-only');
        $I->seeCurrentRouteIs('app_verification');
        $I->see('Expired', '#verification-status');

        $I->haveVerification($user);
        $I->amOnPage('/_dev/verified-only');
        $I->see('Only for verified adults.');
        $I->grabEntityFromRepository(User::class, ['id' => $user->getId()])->changeDateOfBirth(new \DateTimeImmutable('-17 years'));
        $I->grabService(EntityManagerInterface::class)->flush();
        $I->amOnPage('/_dev/verified-only');
        $I->seeCurrentRouteIs('app_verification');
    }

    public function rejectedUserWaitsADay(FunctionalTester $I): void
    {
        $I->amLoggedInAsUser();
        $I->amOnPage('/settings/verification');
        $token = $I->grabValueFrom('#start-verification input[name=_token]');
        $I->submitForm('#start-verification', []);
        $I->submitForm('#fake-rejected', []);
        $I->see('Not verified', '#verification-status');
        $I->see('You can try again after');
        $I->dontSeeElement('#start-verification');

        // Not only the button is gone.
        $I->sendAjaxPostRequest('/settings/verification', ['_token' => $token]);
        $I->assertCount(1, $I->grabEntitiesFromRepository(Verification::class));
    }

    public function nobodyUsesTheVerificationOfAnotherUser(FunctionalTester $I): void
    {
        $other = $I->haveUser('other@example.com');
        $verification = new Verification($other, 'other-reference', new \DateTimeImmutable());
        $I->haveInRepository($verification);
        $I->amLoggedInAsUser();
        $I->amOnPage('/_dev/verification/other-reference');
        $I->seeResponseCodeIs(404);
    }

    public function adminDecidesAfterThreeRejections(FunctionalTester $I): void
    {
        $user = $I->haveUser('anna@example.com');
        foreach ([3, 2, 1] as $days) {
            $verification = new Verification($user, "try-$days", new \DateTimeImmutable("-$days weeks"));
            $verification->reject(new \DateTimeImmutable("-$days weeks"));
            $I->haveInRepository($verification);
        }
        $manager = $I->grabService(VerificationManager::class);
        $I->assertFalse($manager->canStart($user));
        $id = $user->getId();

        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/verification');
        $I->seeResponseCodeIsSuccessful();
        $I->see('Not verified', 'table');
        $I->dontSeeElement('.action-new, .action-edit, .action-delete');

        $I->amOnPage("/admin/user/$id");
        $I->see('Not verified');
        $I->click('Allow another verification');
        $I->submitForm('#admin-action', []);
        $I->see('The user can try again.');
        $I->seeInRepository(AdminLog::class, ['user' => $id, 'action' => AdminAction::AllowVerification]);
        $manager = $I->grabService(VerificationManager::class);
        $user = $I->grabEntityFromRepository(User::class, ['id' => $id]);
        $I->assertTrue($manager->canStart($user));
        $I->assertSame(VerificationStatus::Rejected, $manager->getStatus($user), 'an admin can’t verify anybody');
    }
}
