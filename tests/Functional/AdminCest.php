<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\AdminLog;
use App\Entity\User;
use App\Enum\AdminAction;
use App\Enum\UserStatus;
use App\Tests\Support\FunctionalTester;

final class AdminCest
{
    public function visitorsHaveToLogIn(FunctionalTester $I): void
    {
        $I->amOnPage('/admin');
        $I->seeCurrentRouteIs('app_login');
    }

    public function normalUsersDontGetIn(FunctionalTester $I): void
    {
        $id = $I->amLoggedInAsUser()->getId();
        foreach (['/admin', '/admin/user', "/admin/user/$id/block", '/admin/admin-log'] as $page) {
            $I->amOnPage($page);
            $I->seeResponseCodeIs(403);
        }
    }

    public function adminSignsOutFromTheAccountMenu(FunctionalTester $I): void
    {
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin');
        $I->click('Sign out');
        $I->seeResponseCodeIsSuccessful();
        $I->seeCurrentRouteIs('app_home');

        $I->amOnPage('/admin');
        $I->seeCurrentRouteIs('app_login');
    }

    /** The sign out link is a GET request, so the CSRF check has to stop links and images on other sites. */
    public function otherSitesCantSignTheAdminOut(FunctionalTester $I): void
    {
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin');
        $link = $I->grabAttributeFrom('a[href*="/logout"]', 'href');

        $I->haveServerParameter('HTTP_SEC_FETCH_SITE', 'cross-site');
        $I->amOnPage($link);
        $I->seeResponseCodeIs(403);

        $I->haveServerParameter('HTTP_SEC_FETCH_SITE', 'same-origin');
        $I->amOnPage('/logout'); // no token
        $I->seeResponseCodeIs(403);

        $I->amOnPage('/admin');
        $I->seeResponseCodeIsSuccessful();
        $I->seeCurrentRouteIs('admin');
    }

    public function menuLeadsBackToTheSite(FunctionalTester $I): void
    {
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin');
        $I->click('Back to SynCura');
        $I->seeCurrentUrlEquals('/dashboard');
        $I->seeCurrentRouteIs('app_dashboard');
    }

    public function adminSearchesUsers(FunctionalTester $I): void
    {
        $I->haveUser('anna@example.com');
        $I->haveUser('boris@example.com');
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin');
        $I->seeResponseCodeIsSuccessful();
        $I->see('Email not confirmed');

        $I->amOnPage('/admin/user?query=anna');
        $I->see('anna@example.com', 'table');
        $I->dontSee('boris@example.com', 'table');
        $I->dontSeeElement('.action-new, .action-edit, .action-delete');
    }

    public function adminBlocksAndUnblocks(FunctionalTester $I): void
    {
        $user = $I->haveUser('anna@example.com');
        $admin = $I->amLoggedInAsAdmin();
        $id = $user->getId();

        $I->amOnPage("/admin/user/$id/block");
        $I->submitForm('#admin-action', []);
        $I->see('Please enter a reason.');
        $I->submitForm('#admin-action', ['block_user[reason]' => 'Asked people for money']);
        $I->see('The account is blocked.');
        $I->seeInRepository(User::class, ['id' => $id, 'status' => UserStatus::Blocked]);
        $entry = $I->grabEntityFromRepository(AdminLog::class, ['user' => $id, 'action' => AdminAction::Block]);
        $I->assertSame('Asked people for money', $entry->getReason());
        $I->assertSame($admin->getId(), $entry->getAdmin()?->getId());

        $I->amOnPage("/admin/user/$id/unblock");
        $I->submitForm('#admin-action', []);
        $I->seeInRepository(User::class, ['id' => $id, 'status' => UserStatus::Active]);

        $I->amOnPage('/admin/admin-log');
        $I->see('Asked people for money', 'table');
        $I->see('Unblocked', 'table');
        $I->dontSee('Null', 'table'); // unblocking has no reason: empty cell
    }

    public function adminCantBlockThemselves(FunctionalTester $I): void
    {
        $admin = $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/user/'.$admin->getId());
        $I->seeResponseCodeIsSuccessful();
        $I->dontSeeElement('.action-block');
        $I->amOnPage('/admin/user/'.$admin->getId().'/block');
        $I->seeResponseCodeIs(403);
    }

    public function adminCorrectsTheDateOfBirth(FunctionalTester $I): void
    {
        $id = $I->haveUser('anna@example.com')->getId();
        $I->amLoggedInAsAdmin();

        $I->amOnPage("/admin/user/$id/date-of-birth");
        $I->submitForm('#admin-action', ['date_of_birth[dateOfBirth]' => (new \DateTimeImmutable('-17 years'))->format('Y-m-d')]);
        $I->see('SynCura is only for people aged 18 or over.');
        $I->dontSeeInRepository(AdminLog::class);

        $I->submitForm('#admin-action', ['date_of_birth[dateOfBirth]' => '1985-02-03']);
        $I->see('The date of birth is changed.');
        $I->assertSame('1985-02-03', $I->grabEntityFromRepository(User::class, ['id' => $id])->getDateOfBirth()->format('Y-m-d'));
        $I->seeInRepository(AdminLog::class, ['user' => $id, 'action' => AdminAction::ChangeDateOfBirth]);
    }

    public function commandMakesAnAdmin(FunctionalTester $I): void
    {
        $I->haveUser('anna@example.com');
        $I->runSymfonyConsoleCommand('app:user:promote', ['email' => 'Anna@example.com']);
        $I->assertTrue($I->grabEntityFromRepository(User::class, ['email' => 'anna@example.com'])->isAdmin());

        $output = $I->runSymfonyConsoleCommand('app:user:promote', ['email' => 'nobody@example.com'], [], 1);
        $I->assertStringContainsString('no account', $output);
    }
}
