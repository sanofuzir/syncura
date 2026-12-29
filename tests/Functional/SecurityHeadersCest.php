<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Profile;
use App\Enum\Side;
use App\EventListener\SecurityHeadersListener;
use App\Tests\Support\FunctionalTester;
use App\Tests\Support\ProdKernel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;

final class SecurityHeadersCest
{
    public function publicPage(FunctionalTester $I): void
    {
        $I->amOnPage('/login');
        $this->seeHeaders($I);
        $I->assertStringContainsString("style-src 'self';", $I->grabHeader('Content-Security-Policy'));
        $I->assertStringNotContainsString('data:', $I->grabTextFrom('script[type=importmap]')); // blocked, and then no script works
        $nonce = $this->grabNonce($I);
        $I->amOnPage('/login');
        $I->assertNotSame($nonce, $this->grabNonce($I)); // new for every page
    }

    public function pageOfALoggedInUser(FunctionalTester $I): void
    {
        $I->amLoggedInAsUser();
        $I->amOnPage('/dashboard');
        $this->seeHeaders($I);
        $cache = $I->grabHeader('Cache-Control');
        $I->assertStringContainsString('no-store', $cache);
        $I->assertStringContainsString('private', $cache);
    }

    public function adminArea(FunctionalTester $I): void
    {
        $I->amLoggedInAsAdmin();
        foreach (['/admin', '/admin/user', '/admin/city/new'] as $page) {
            $I->amOnPage($page);
            $I->seeResponseCodeIsSuccessful();
            $this->seeHeaders($I);
            $I->assertStringContainsString("style-src 'self' 'unsafe-inline';", $I->grabHeader('Content-Security-Policy'));
        }
    }

    public function errorPage(FunctionalTester $I): void
    {
        $I->amOnPage('/_error/404');
        $this->seeHeaders($I);
    }

    public function onlyProdAsksForHttps(FunctionalTester $I): void
    {
        $I->amOnPage('/');
        $I->assertSame('', $I->grabHeader('Strict-Transport-Security'));
        foreach (['https://syncura.example' => true, 'http://syncura.example' => false] as $url => $expected) {
            $event = new ResponseEvent($I->grabService(KernelInterface::class), Request::create($url), HttpKernelInterface::MAIN_REQUEST, new Response());
            (new SecurityHeadersListener('prod'))->addHeaders($event);
            $I->assertSame($expected, $event->getResponse()->headers->has('Strict-Transport-Security'));
        }
    }

    public function answersAreLimited(FunctionalTester $I): void
    {
        $I->grabService('cache.rate_limiter')->clear();
        $user = $I->haveAvailableUser(Side::Orbit);
        $event = $I->haveEvent(city: $I->grabEntityFromRepository(Profile::class, ['user' => $user])->getCity());
        $I->amLoggedInAs($user);
        $I->amOnPage('/events/'.$event->getId());
        $token = $I->grabAttributeFrom('form[action$="/answer"] input[name=_token]', 'value');
        for ($i = 0; $i < 60; ++$i) {
            $I->sendAjaxPostRequest('/events/'.$event->getId().'/answer', ['_token' => $token, 'going' => $i % 2]);
        }
        $I->seeResponseCodeIsSuccessful();
        $I->sendAjaxPostRequest('/events/'.$event->getId().'/answer', ['_token' => $token, 'going' => 1]);
        $I->seeResponseCodeIs(429);
        $I->grabService('cache.rate_limiter')->clear();
    }

    /** The test log uses the same clean-up as the one in prod. */
    public function aLoggedErrorHasNoPersonalData(FunctionalTester $I): void
    {
        $file = $I->grabParameter('kernel.logs_dir').'/test.log';
        $start = is_file($file) ? filesize($file) : 0;
        $logger = $I->grabService(LoggerInterface::class);
        $logger->info('Looking for hana@example.com');
        $logger->error('Marker for {email}', ['email' => 'hana@example.com', 'exception' => new \RuntimeException("Duplicate entry 'Hana 1990-05-15' for key 'x'")]);
        $log = (string) file_get_contents($file, offset: $start);
        $I->assertStringContainsString('RuntimeException', $log);
        $I->assertStringNotContainsStringIgnoringCase('hana', $log);
        $I->assertStringNotContainsString('1990-05-15', $log);
    }

    public function prodUsesIt(FunctionalTester $I): void
    {
        foreach (['Nested', 'Console'] as $handler) { // the log and the console
            $code = '';
            foreach ((new Finder())->files()->in(ProdKernel::get()->getCacheDir())->name('*Handler_'.$handler.'*.php')->name('*Container.php') as $file) {
                $code .= $file->getContents();
            }
            $I->assertMatchesRegularExpression('/pushProcessor\([^;]*PersonalDataRemover/s', $code, $handler);
        }
    }

    private function seeHeaders(FunctionalTester $I): void
    {
        $I->assertSame('nosniff', $I->grabHeader('X-Content-Type-Options'));
        $I->assertSame('DENY', $I->grabHeader('X-Frame-Options'));
        $I->assertSame('same-origin', $I->grabHeader('Referrer-Policy'));
        $I->assertNotSame('', $I->grabHeader('Permissions-Policy'));
        $policy = $I->grabHeader('Content-Security-Policy');
        $I->assertStringContainsString("frame-ancestors 'none'", $policy);
        $scripts = explode('; ', $policy)[1];
        $I->assertStringStartsWith("script-src 'self' 'nonce-", $scripts);
        $I->assertStringNotContainsString('unsafe', $scripts);
        // Every script in the page may run, and nothing is written in attributes.
        $I->assertSame([], array_diff($I->grabMultiple('script:not([src])', 'nonce'), [$this->grabNonce($I)]));
        $I->dontSeeElement('[onclick], [onsubmit], [onload], [onchange]');
    }

    private function grabNonce(FunctionalTester $I): string
    {
        preg_match("/'nonce-([^']+)'/", $I->grabHeader('Content-Security-Policy'), $match);

        return $match[1];
    }
}
