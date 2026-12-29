<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Passkey;
use App\Entity\User;
use App\Enum\UserStatus;
use App\Repository\PasskeyRepository;
use App\Tests\Support\FunctionalTester;
use App\Tests\Support\Helper\AppHelper;
use App\Tests\Support\Helper\SoftAuthenticator;
use App\TwoFactor\AuthenticatorApp;
use Doctrine\ORM\EntityManagerInterface;

final class PasskeyCest
{
    public function _before(FunctionalTester $I): void
    {
        $I->haveTime('2030-01-10 10:00');
    }

    public function addLogInAndRemove(FunctionalTester $I): void
    {
        $I->amLoggedInAsUser();
        $device = $this->add($I, '  My <b>phone</b> ');
        $I->see('My <b>phone</b>', '#passkeys');
        $I->see('Added on 10 January 2030');
        $I->submitForm('#logout', []);

        $I->amOnPage('/login');
        $I->seeElement('#passkey[hidden]'); // the script shows it
        $answer = $this->logIn($I, $device);
        $I->seeResponseCodeIs(200);
        $I->assertSame('/dashboard', $answer['url']);
        $I->amOnPage('/settings/account');
        $I->see('user@example.com', 'header');
        $I->assertNotNull($this->user($I)->getLastLoginAt());

        $I->amOnPage('/settings/passkeys');
        $I->seeCurrentUrlEquals('/settings/confirm-password'); // a new login has to confirm again
        $I->submitForm('main form', ['confirm_password[password]' => AppHelper::PASSWORD]);
        $I->seeCurrentUrlEquals('/settings/passkeys');
        $I->see('Last used on 10 January 2030');
        $I->submitForm('#passkeys form', []);
        $I->see('The passkey is removed.');
        $I->dontSeeElement('#passkeys');
        $I->submitForm('#logout', []);
        $this->logIn($I, $device);
        $this->seeRefused($I);
    }

    public function aPasskeyReplacesTheCode(FunctionalTester $I): void
    {
        $I->amLoggedInAsUser();
        $device = $this->add($I);
        $app = $I->grabService(AuthenticatorApp::class);
        $app->switchOn($this->user($I), $app->createSecret());
        $I->grabService(EntityManagerInterface::class)->flush();
        $I->submitForm('#logout', []);
        $this->logIn($I, $device);
        $I->amOnPage('/dashboard');
        $I->seeCurrentUrlEquals('/dashboard');
        $I->see('user@example.com', 'header');
    }

    public function wrongAnswersAreRefused(FunctionalTester $I): void
    {
        $I->amLoggedInAsUser();
        $device = $this->add($I);
        $I->submitForm('#logout', []);

        $device->origin = 'https://syncura.example.org'; // a copy of the site
        $this->logIn($I, $device);
        $this->seeRefused($I);
        $device->origin = 'http://localhost';

        $device->personChecked = false; // no fingerprint, face or PIN
        $this->logIn($I, $device);
        $this->seeRefused($I);
        $device->personChecked = true;

        $this->logIn($I, new SoftAuthenticator()); // never added
        $this->seeRefused($I);

        $answer = $device->get($this->post($I, '/login/passkey/options'));
        $changed = $answer;
        $changed['response']['signature'] = $device->get(['challenge' => 'x', 'rpId' => 'localhost'])['response']['signature'];
        $this->post($I, '/login/passkey', $changed);
        $this->seeRefused($I);
        $this->post($I, '/login/passkey', $answer); // each challenge works once
        $this->seeRefused($I);
        $this->post($I, '/login/passkey', ['id' => 'nonsense']);
        $this->seeRefused($I);

        $this->logIn($I, $device);
        $I->seeResponseCodeIs(200);
    }

    public function blockedPersonStaysOut(FunctionalTester $I): void
    {
        $I->amLoggedInAsUser();
        $device = $this->add($I);
        $I->submitForm('#logout', []);
        $this->user($I)->setStatus(UserStatus::Blocked);
        $I->grabService(EntityManagerInterface::class)->flush();
        $this->logIn($I, $device);
        $I->seeResponseCodeIs(401);
        $I->amOnPage('/dashboard');
        $I->seeCurrentUrlEquals('/login');
    }

    public function onlyAfterThePasswordAndUpToTen(FunctionalTester $I): void
    {
        $this->post($I, '/settings/passkeys/options');
        $I->seeCurrentUrlEquals('/login');
        $I->amLoggedInAsUser();
        $this->post($I, '/settings/passkeys/options');
        $I->seeCurrentUrlEquals('/settings/confirm-password');

        $device = $this->add($I);
        $options = $this->post($I, '/settings/passkeys/options');
        $I->assertEquals(['id' => 'localhost', 'name' => 'localhost'], $options['rp']);
        $I->assertCount(1, $options['excludeCredentials']); // the device says it has one
        $this->post($I, '/settings/passkeys', $device->create($options)); // the same one again
        $I->seeResponseCodeIs(400);
        for ($i = 2; $i <= Passkey::MAX; ++$i) {
            $this->add($I, 'Passkey '.$i);
        }
        $I->assertCount(1, array_unique(array_map(static fn (Passkey $passkey): string => $passkey->getUserHandle(), $I->grabService(PasskeyRepository::class)->findAll())));
        $I->assertStringContainsString('up to 10 passkeys', $this->post($I, '/settings/passkeys/options')['error']);
        $this->post($I, '/settings/passkeys', []);
        $I->seeResponseCodeIs(400);
        $I->amOnPage('/settings/passkeys');
        $I->see('Remove one to add another.');
        $I->dontSeeElement('#add-passkey');
    }

    public function somebodyElsesPasskeyCantBeRemoved(FunctionalTester $I): void
    {
        $I->amLoggedInAsUser();
        $this->add($I);
        $id = $I->grabService(PasskeyRepository::class)->findOneBy([])?->getId();
        $I->submitForm('#logout', []);
        $I->resetCookie($I->grabService('session.factory')->createSession()->getName());
        $I->amLoggedInAs($I->haveUser('other@example.com'));
        $this->add($I);
        $I->amOnPage('/settings/passkeys');
        $token = $I->grabAttributeFrom('#passkeys [name=_token]', 'value');
        $I->sendAjaxPostRequest('/settings/passkeys/'.$id.'/remove', ['_token' => $token]);
        $I->seeResponseCodeIs(404);
        $I->assertSame(2, $I->grabService(PasskeyRepository::class)->count([]));
    }

    private function add(FunctionalTester $I, string $name = ''): SoftAuthenticator
    {
        $I->amOnPage('/settings/passkeys');
        if ($I->grabFromCurrentUrl() === '/settings/confirm-password') {
            $I->submitForm('main form', ['confirm_password[password]' => AppHelper::PASSWORD]);
        }
        $device = new SoftAuthenticator();
        $answer = $this->post($I, '/settings/passkeys', [...$device->create($this->post($I, '/settings/passkeys/options')), 'name' => $name]);
        $I->seeResponseCodeIs(200);
        $I->assertSame('/settings/passkeys', $answer['url']);
        $I->amOnPage($answer['url']); // as the script does
        $I->see('Your passkey is added.');

        return $device;
    }

    /** @return array<string, mixed> */
    private function logIn(FunctionalTester $I, SoftAuthenticator $device): array
    {
        return $this->post($I, '/login/passkey', $device->get($this->post($I, '/login/passkey/options')));
    }

    private function seeRefused(FunctionalTester $I): void
    {
        $I->seeResponseCodeIs(401);
        $I->see('Try again or use your password.');
        $I->amOnPage('/dashboard');
        $I->seeCurrentUrlEquals('/login');
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function post(FunctionalTester $I, string $url, array $data = []): array
    {
        $answer = $I->postJson($url, $data);

        return json_decode($answer, true) ?? [];
    }

    private function user(FunctionalTester $I): User
    {
        $entityManager = $I->grabService(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->getRepository(User::class)->findOneBy(['email' => 'user@example.com']);
    }
}
