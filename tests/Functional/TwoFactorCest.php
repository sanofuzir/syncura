<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Consent\ConsentManager;
use App\Entity\User;
use App\EventListener\AccountGateListener;
use App\Side\SideManager;
use App\Tests\Support\FunctionalTester;
use App\Tests\Support\Helper\AppHelper;
use App\TwoFactor\AuthenticatorApp;
use App\TwoFactor\SecretCipher;
use Doctrine\ORM\EntityManagerInterface;
use OTPHP\TOTP;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\Clock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class TwoFactorCest
{
    public function _before(FunctionalTester $I): void
    {
        $I->haveTime('2030-01-10 10:00');
    }

    public function switchOnAndLogInWithACode(FunctionalTester $I): void
    {
        $I->amLoggedInAsUser();
        $I->amOnPage('/settings/two-factor');
        $I->submitForm('main form', ['confirm_password[password]' => AppHelper::PASSWORD]);
        $I->seeCurrentUrlEquals('/settings/two-factor');
        $I->seeElement('#qr svg');
        $key = str_replace(' ', '', $I->grabTextFrom('#key'));
        $I->submitForm('main form', ['two_factor_code[code]' => '000000' === $this->code($key) ? '000001' : '000000']);
        $I->see('This code is wrong.');
        $I->assertSame($key, str_replace(' ', '', $I->grabTextFrom('#key')));
        $I->assertFalse($this->user($I)->hasTwoFactor());

        $I->submitForm('main form', ['two_factor_code[code]' => $this->code($key)]);
        $I->see('Two-step login is on.');
        $codes = explode(" ", $I->grabTextFrom('#codes'));
        $I->assertCount(10, array_unique($codes));
        $I->seeElement('#download[download]');
        $I->amOnPage('/settings/two-factor/codes'); // only once
        $I->dontSeeElement('#codes');
        $I->see('You have 10 recovery codes left');

        $user = $this->user($I);
        $I->assertStringNotContainsString($key, (string) $user->getTwoFactorSecret());
        $I->assertStringNotContainsString($codes[0], implode(' ', $user->getRecoveryCodes()));

        $I->submitForm('#logout', []);
        $this->logIn($I);
        $I->seeCurrentUrlEquals('/2fa');
        $I->dontSee('user@example.com');
        $I->assertNull($this->user($I)->getLastLoginAt());
        foreach (['/dashboard', '/settings/account', '/notifications', '/settings/two-factor'] as $page) { // the password alone opens nothing
            $I->amOnPage($page);
            $I->seeCurrentUrlEquals('/2fa');
        }
        $I->submitForm('main form', ['_auth_code' => '12']);
        $I->see('The verification code is not valid.');
        $I->haveTime('2030-01-10 10:04');
        $code = $this->code($key);
        $I->submitForm('main form', ['_auth_code' => $code]);
        $I->see('user@example.com', 'header');
        $I->assertNotNull($this->user($I)->getLastLoginAt());

        $I->submitForm('#logout', []);
        $this->logIn($I);
        $I->submitForm('main form', ['_auth_code' => $code]);
        $I->see('This 2FA code has already been used.');
        $I->submitForm('main form', ['_auth_code' => strtolower(str_replace('-', ' ', $codes[3]))]);
        $I->see('user@example.com', 'header');
        $I->assertCount(9, $this->user($I)->getRecoveryCodes());
        $I->submitForm('#logout', []);
        $this->logIn($I);
        $I->submitForm('main form', ['_auth_code' => $codes[3]]); // each works once
        $I->see('The verification code is not valid.');
        $I->submitForm('#cancel', []);
        $I->see('Log in', 'header');
    }

    public function newCodesAndSwitchOff(FunctionalTester $I): void
    {
        [, $old] = $this->haveTwoFactor($I, $I->haveUser());
        $I->amLoggedInAs($this->user($I));
        $I->amOnPage('/settings/two-factor');
        $I->submitForm('main form', ['confirm_password[password]' => AppHelper::PASSWORD]);
        $I->submitForm('#new-codes', []);
        $new = explode(" ", $I->grabTextFrom('#codes'));
        $I->assertCount(10, $new);
        $I->assertSame([], array_intersect($old, $new));
        $I->amOnPage('/settings/two-factor');
        $I->submitForm('#switch-off', []);
        $I->see('Off', '#two-factor');
        $I->assertNull($this->user($I)->getTwoFactorSecret());
        $I->assertSame([], $this->user($I)->getRecoveryCodes());
        $I->submitForm('#logout', []);
        $this->logIn($I);
        $I->seeCurrentUrlEquals('/dashboard');
    }

    public function codeTriesAreLimitedAndRememberMeWaitsForTheCode(FunctionalTester $I): void
    {
        [$key] = $this->haveTwoFactor($I, $I->haveUser());
        $this->logIn($I, true);
        $I->dontSeeCookie('SYNCURA_REMEMBERME');
        for ($i = 0; $i < 10; ++$i) {
            $I->submitForm('main form', ['_auth_code' => 'wrong']);
        }
        $I->submitForm('main form', ['_auth_code' => $this->code($key)]);
        $I->see('Too many attempts.');
        $I->grabService('cache.rate_limiter')->clear(); // an hour later
        $I->submitForm('main form', ['_auth_code' => $this->code($key)]);
        $I->see('user@example.com', 'header');
        $I->seeCookie('SYNCURA_REMEMBERME');
    }

    public function keyIsUselessWithoutTheAppSecret(FunctionalTester $I): void
    {
        $encrypted = (new SecretCipher('one'))->encrypt('KEY');
        $I->assertSame('KEY', (new SecretCipher('one'))->decrypt($encrypted));
        $I->assertNull((new SecretCipher('two'))->decrypt($encrypted));
        $I->assertNull((new SecretCipher('one'))->decrypt('rubbish'));
    }

    /** Off in dev and test, always on in prod (services.yaml). */
    public function adminsNeedItInProduction(FunctionalTester $I): void
    {
        $admin = $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin');
        $I->seeCurrentUrlEquals('/admin');
        $I->assertStringEndsWith('/settings/two-factor', (string) $this->gate($I, '/admin/user', 'admin_user_index'));
        $I->assertNull($this->gate($I, '/dashboard', 'app_dashboard'));
        $this->haveTwoFactor($I, $admin);
        $I->amLoggedInAs($this->user($I, 'admin@example.com'));
        $I->assertNull($this->gate($I, '/admin/user', 'admin_user_index'));
    }

    /** Where the listener sends the request when the setting is on, as in prod. */
    private function gate(FunctionalTester $I, string $path, string $route): ?string
    {
        $listener = new AccountGateListener($I->grabService(Security::class), $I->grabService(ConsentManager::class), $I->grabService(SideManager::class), $I->grabService(UrlGeneratorInterface::class), true);
        $request = Request::create($path);
        $request->attributes->set('_route', $route);
        $event = new RequestEvent($I->grabService(KernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);
        $listener($event);

        return $event->getResponse()?->headers->get('Location');
    }

    /** @return array{string, list<string>} the key and the recovery codes */
    private function haveTwoFactor(FunctionalTester $I, User $user): array
    {
        $app = $I->grabService(AuthenticatorApp::class);
        $secret = $app->createSecret();
        $codes = $app->switchOn($I->grabEntityFromRepository(User::class, ['id' => $user->getId()]), $secret);
        $I->grabService(EntityManagerInterface::class)->flush();

        return [(string) $I->grabService(SecretCipher::class)->decrypt($secret), $codes];
    }

    private function logIn(FunctionalTester $I, bool $remember = false): void
    {
        $I->amOnPage('/login');
        if (!str_ends_with($I->grabFromCurrentUrl(), '/login')) {
            return; // the password was right already
        }
        $I->submitForm('main form', ['_username' => 'user@example.com', '_password' => AppHelper::PASSWORD] + ($remember ? ['_remember_me' => 'on'] : []));
    }

    private function code(string $key): string
    {
        return TOTP::create($key, clock: Clock::get())->now();
    }

    private function user(FunctionalTester $I, string $email = 'user@example.com'): User
    {
        return $I->grabEntityFromRepository(User::class, ['email' => $email]);
    }
}
