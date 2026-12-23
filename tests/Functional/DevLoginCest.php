<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Dev\TestAccounts;
use App\Entity\User;
use App\Enum\UserStatus;
use App\Tests\Support\FunctionalTester;
use Doctrine\ORM\EntityManagerInterface;

final class DevLoginCest
{
    public function commandMakesTheAccountsOnce(FunctionalTester $I): void
    {
        $I->assertStringContainsString('made now', $I->runSymfonyConsoleCommand('app:dev:test-accounts'));
        $id = $I->grabEntityFromRepository(User::class, ['email' => 'test-a@example.com'])->getId();
        $I->assertStringNotContainsString('made now', $I->runSymfonyConsoleCommand('app:dev:test-accounts'));
        $I->assertSame($id, $I->grabEntityFromRepository(User::class, ['email' => 'test-a@example.com'])->getId());

        $I->assertStringContainsString('made now', $I->runSymfonyConsoleCommand('app:dev:test-accounts', ['--reset' => true]));
        $I->assertNotSame($id, $I->grabEntityFromRepository(User::class, ['email' => 'test-a@example.com'])->getId());
    }

    public function eachAccountLogsIn(FunctionalTester $I): void
    {
        $I->grabService(TestAccounts::class)->create();

        $I->amOnPage('/_dev/login/test-admin');
        $I->seeCurrentRouteIs('admin');

        // The account that was logged in is logged out first.
        foreach (['test-a', 'test-b'] as $name) {
            $I->amOnPage('/_dev/login/'.$name);
            $I->seeCurrentRouteIs('app_welcome'); // the first login asks which side
            $I->see($name.'@example.com', 'header');
        }
        $I->amOnPage('/admin');
        $I->seeResponseCodeIs(403);
    }

    public function noOtherAccountCanBeOpened(FunctionalTester $I): void
    {
        $I->haveUser('user@example.com');
        foreach (['user', 'user@example.com', 'test-c'] as $name) {
            $I->amOnPage('/_dev/login/'.$name);
            $I->seeResponseCodeIs(404);
        }
    }

    public function onlyFromThisComputer(FunctionalTester $I): void
    {
        $I->grabService(TestAccounts::class)->create();
        foreach ([['syncura.example', '127.0.0.1'], ['localhost', '192.168.1.20']] as [$host, $client]) {
            $I->haveServerParameter('HTTP_HOST', $host);
            $I->haveServerParameter('REMOTE_ADDR', $client);
            $I->amOnPage('/_dev/login/test-a');
            $I->seeResponseCodeIs(404);
        }
    }

    public function blockedAccountStaysOut(FunctionalTester $I): void
    {
        $I->grabService(TestAccounts::class)->create();
        $I->grabService(TestAccounts::class)->find('test-a')->setStatus(UserStatus::Blocked);
        $I->grabService(EntityManagerInterface::class)->flush();

        $I->amOnPage('/_dev/login/test-a');
        $I->dontSee('test-a@example.com');
        $I->amOnPage('/');
        $I->dontSee('test-a@example.com');
    }

    public function withoutAccountsItNamesTheCommand(FunctionalTester $I): void
    {
        $I->amOnPage('/_dev/login/test-a');
        $I->seeResponseCodeIs(404);
        $I->see('app:dev:test-accounts');
    }
}
