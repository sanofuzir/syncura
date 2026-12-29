<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Event;
use App\Enum\Side;
use App\Tests\Support\FunctionalTester;
use App\Tests\Support\Helper\AppHelper;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Route;

/** Goes through every address of the app, so a new one that somebody forgot to protect is found here. */
final class AccessCest
{
    /** For guests on purpose. Think twice before adding one. */
    private const PUBLIC = [
        'app_home', 'app_how_it_works', 'app_safety', 'app_contact', 'app_terms', 'app_privacy', 'app_sitemap', 'app_robots', 'app_health', 'app_language',
        'app_register', 'app_register_done', 'app_login', 'app_login_passkey', 'app_login_passkey_options', 'app_logout',
        'app_forgotten_password', 'app_forgotten_password_sent', 'app_reset_password', 'app_verify_email', 'app_settings_email_confirm',
    ];
    /** Protected by a challenge in the session instead of a token (App\Controller\PasskeyController). */
    private const WITHOUT_TOKEN = ['app_login_passkey', 'app_login_passkey_options', 'app_settings_passkeys_options', 'app_settings_passkeys_add'];

    public function guestsOnlySeePublicPages(FunctionalTester $I): void
    {
        $I->stopFollowingRedirects();
        $event = $I->haveEvent();
        $checked = 0;
        foreach ($this->routes($I) as $name => $route) {
            if (\in_array(explode('.', $name)[0], self::PUBLIC, true)) {
                continue;
            }
            $response = $I->grabAnswerTo($route->getMethods()[0] ?? 'GET', $this->address($route, $event));
            if ([404, ''] === $this->answer($response) && str_contains($route->getPath(), '/passkeys/{id}')) {
                continue; // there is no such passkey, and that is all a guest learns
            }
            $I->assertSame([302, '/login'], $this->answer($response), $name);
            ++$checked;
        }
        $I->assertGreaterThan(60, $checked);
    }

    /** One rule for everything under /admin (security.yaml), so all of it has to be there. A few are opened to see that it works. */
    public function normalUsersNeverGetIntoTheAdminArea(FunctionalTester $I): void
    {
        $admin = array_filter($this->routes($I), static fn (Route $route): bool => str_starts_with((string) $route->getDefault('_controller'), 'App\\Controller\\Admin\\'));
        $I->assertGreaterThan(40, \count($admin));
        foreach ($admin as $name => $route) {
            $I->assertMatchesRegularExpression('#^/admin(/|$)#', $route->getPath(), $name);
        }
        $I->amLoggedInAs($I->haveUser(sides: [Side::Orbit]));
        foreach (['admin', 'admin_user_index', 'admin_user_block', 'admin_hidden_match_index', 'admin_report_detail', 'admin_event_publish', 'admin_system'] as $name) {
            foreach ($admin[$name]->getMethods() ?: ['GET'] as $method) {
                $response = $I->grabAnswerTo($method, $this->address($admin[$name]));
                $I->assertSame(403, $this->answer($response)[0], "$method $name");
            }
        }
    }

    /** Pages with a form of their own check the token themselves. */
    public function actionsNeedAToken(FunctionalTester $I): void
    {
        $user = $I->haveAvailableUser(Side::Orbit);
        $event = $I->haveEvent();
        $I->amLoggedInAs($user);
        $I->amOnPage('/settings/data');
        $I->submitForm('main form', ['confirm_password[password]' => AppHelper::PASSWORD]);
        $I->stopFollowingRedirects();
        $checked = 0;
        foreach ($this->routes($I) as $name => $route) {
            if (['POST'] !== $route->getMethods() || str_starts_with($route->getPath(), '/admin') || \in_array($name, self::WITHOUT_TOKEN, true)) {
                continue;
            }
            $response = $I->grabAnswerTo('POST', $this->address($route, $event));
            $I->assertContains($this->answer($response)[0], [403, 404], $name);
            ++$checked;
        }
        $I->assertGreaterThan(12, $checked);
        $I->amOnPage('/orbit');
        $I->see('On', '.badge');
    }

    /** @return array<string, Route> without the ones that exist only in dev and test, and EasyAdmin's own under /admin */
    private function routes(FunctionalTester $I): array
    {
        return array_filter($I->grabService('router')->getRouteCollection()->all(), static fn (string $name): bool => 1 === preg_match('/^(app_|admin(?!_ea_))/', $name), \ARRAY_FILTER_USE_KEY);
    }

    private function address(Route $route, ?Event $event = null): string
    {
        return strtr($route->getPath(), ['{side}' => 'orbit', '{reference}' => str_repeat('a', 32), '{token}' => 'x', '{id}' => (string) (str_contains($route->getPath(), '/events/') ? $event?->getId() : 1), '{entityId}' => '1']);
    }

    /** @return array{int, string} */
    private function answer(Response $response): array
    {
        return [$response->getStatusCode(), (string) parse_url((string) $response->headers->get('Location'), \PHP_URL_PATH)];
    }
}
