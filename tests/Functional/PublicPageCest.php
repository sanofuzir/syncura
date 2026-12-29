<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\Side;
use App\Tests\Support\FunctionalTester;
use Codeception\Attribute\DataProvider;
use Codeception\Example;

final class PublicPageCest
{
    public function _before(FunctionalTester $I): void
    {
        $I->grabService('cache.rate_limiter')->clear();
    }

    #[DataProvider('pages')]
    public function everybodyCanOpenIt(FunctionalTester $I, Example $page): void
    {
        [$url, $title, $forGuests] = [$page[0], $page[1], $page[2] ?? false];
        $I->amOnPage($url);
        $this->seePublicPage($I, $title);
        $I->seeElement('link[rel=canonical][href="http://localhost'.$url.'"]');
        $I->amLoggedInAsUser();
        $I->amOnPage($url);
        if ($forGuests) {
            $I->seeCurrentUrlEquals('/dashboard');
            $I->seeElement('meta[name=robots][content=noindex]');
        } else {
            $this->seePublicPage($I, $title);
        }
    }

    /** @return iterable<array{0: string, 1: string, 2?: bool}> */
    protected function pages(): iterable
    {
        yield ['/', 'SynCura', true];
        yield ['/how-it-works', 'How it works'];
        yield ['/safety', 'Meeting safely'];
        yield ['/contact', 'Contact'];
        yield ['/terms', 'Terms'];
        yield ['/privacy', 'Privacy'];
        yield ['/register', 'Create an account', true];
    }

    public function homePageSaysWhatItIs(FunctionalTester $I): void
    {
        $I->amOnPage('/');
        foreach (['Soulmate', 'Orbit', 'No swiping', 'Only verified people', 'For adults'] as $title) {
            $I->see($title, 'h2');
        }
        $I->seeElement('header .navbar-brand img');
        $I->seeElement('header nav#main-menu');
        $I->click('main a.btn-primary');
        $I->seeCurrentUrlEquals('/register');
    }

    public function howItWorksExplainsTheSecret(FunctionalTester $I): void
    {
        $I->amOnPage('/how-it-works');
        $I->see('We never show you a match');
        $I->see('Our events are only in public places.');
        $I->seeLink('More about meeting safely', '/safety');
    }

    public function privatePagesAreNotIndexed(FunctionalTester $I): void
    {
        foreach (['/login', '/reset-password', '/_error/404'] as $url) {
            $I->amOnPage($url);
            $I->seeElement('meta[name=robots][content=noindex]');
        }
        $user = $I->haveAvailableUser(Side::Orbit);
        foreach ($I->grabUserPages($user) as $url => $source) {
            $I->assertStringContainsString('<meta name="robots" content="noindex">', $source, $url);
        }
        $I->amLoggedInAsAdmin();
        foreach (['/admin', '/admin/user'] as $url) {
            $I->amOnPage($url);
            $I->assertMatchesRegularExpression('/<meta name="robots" content="noindex/', $I->grabPageSource());
        }
    }

    public function searchEnginesGetAListOfPublicPages(FunctionalTester $I): void
    {
        $I->amOnPage('/robots.txt');
        $I->assertStringContainsString('Sitemap: http://localhost/sitemap.xml', $I->grabPageSource());
        $I->amOnPage('/sitemap.xml');
        $I->assertStringContainsString('xml', $I->grabHeader('Content-Type'));
        $urls = [];
        foreach (new \SimpleXMLElement($I->grabPageSource())->url as $entry) {
            $urls[] = (string) $entry->loc;
        }
        $I->assertCount(14, $urls); // 7 in 2 languages;
        foreach ($urls as $url) {
            $I->amOnPage((string) parse_url($url, \PHP_URL_PATH));
            $I->seeResponseCodeIsSuccessful();
            $I->dontSeeElement('meta[name=robots]');
        }
    }

    public function aMessageReachesUs(FunctionalTester $I): void
    {
        $this->send($I, ['contact[message]' => "First line\n<b>Second</b>"]);
        $I->see('Thank you! We’ll answer by email.');
        $email = $I->grabQueuedEmails('contact@example.com')[0];
        $I->assertSame('ana@example.com', $email->getReplyTo()[0]->getAddress());
        $I->assertStringContainsString("First line<br />\n&lt;b&gt;Second", (string) $email->getHtmlBody());
        $I->assertStringContainsString('My data and privacy', (string) $email->getHtmlBody());
    }

    public function mistakesAreExplained(FunctionalTester $I): void
    {
        $this->send($I, ['contact[name]' => '', 'contact[email]' => 'ana@', 'contact[message]' => '']);
        $I->see('Please enter your name.');
        $I->see('Please write your message.');
        $I->see('This value is not a valid email address.');
        $I->assertSame([], $I->grabQueuedEmails('contact@example.com'));
    }

    public function spamIsDroppedQuietly(FunctionalTester $I): void
    {
        $this->send($I, ['contact[website]' => 'https://spam.example']);
        $I->see('Thank you! We’ll answer by email.');
        $I->assertSame([], $I->grabQueuedEmails('contact@example.com'));
    }

    public function messagesAreLimited(FunctionalTester $I): void
    {
        for ($i = 0; $i < 6; ++$i) {
            $this->send($I);
        }
        $I->see('That was a lot of messages.');
        $I->assertCount(5, $I->grabQueuedEmails('contact@example.com'));
    }

    public function theEmailAddressIsFilledIn(FunctionalTester $I): void
    {
        $I->amLoggedInAsUser('ana@example.com');
        $I->amOnPage('/contact');
        $I->seeInField('contact[email]', 'ana@example.com');
    }

    /** @param array<string, string> $data */
    private function send(FunctionalTester $I, array $data = []): void
    {
        $I->amOnPage('/contact');
        $I->submitForm('main form', $data + ['contact[name]' => 'Ana', 'contact[email]' => 'ana@example.com', 'contact[topic]' => 'privacy', 'contact[message]' => 'Hello']);
    }

    private function seePublicPage(FunctionalTester $I, string $title): void
    {
        $I->seeResponseCodeIsSuccessful();
        $I->see($title, 'h1');
        $I->assertStringContainsString('SynCura', $I->grabTextFrom('title'));
        $I->assertGreaterThan(20, \strlen((string) $I->grabAttributeFrom('meta[name=description]', 'content')));
        $I->dontSeeElement('meta[name=robots]');
        $I->seeLink('Contact', '/contact');
    }
}
