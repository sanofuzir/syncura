<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\City;
use App\Entity\Consent;
use App\Entity\Interest;
use App\Entity\User;
use App\Enum\NotificationType;
use App\Enum\Side;
use App\Message\CityOpened;
use App\MessageHandler\CityOpenedHandler;
use App\Notification\Notifier;
use App\Routing\TranslatedPages;
use App\Tests\Support\FunctionalTester;
use App\Tests\Support\Helper\AppHelper;
use Symfony\Component\Yaml\Yaml;

/** A missing translation makes every test fail that shows the text (App\Tests\Support\StrictTranslator). */
final class LanguageCest
{
    public function browserDecidesForAGuest(FunctionalTester $I): void
    {
        $I->haveHttpHeader('Accept-Language', 'sl-SI,sl;q=0.9,en;q=0.8');
        $I->amOnPage('/');
        $I->seeCurrentUrlEquals('/sl');
        $I->amOnPage('/login');
        $I->see('Prijava', 'h1');
        $I->seeElement('html[lang=sl]');
        $I->assertStringContainsString('Accept-Language', $I->grabHeader('Vary'));
        // No text in this language: English.
        $I->haveHttpHeader('Accept-Language', 'fr');
        $I->amOnPage('/login');
        $I->see('Log in', 'h1');
        // The address wins: a page in English stays in English.
        $I->haveHttpHeader('Accept-Language', 'sl');
        $I->amOnPage('/how-it-works');
        $I->see('How it works', 'h1');
    }

    public function guestSwitches(FunctionalTester $I): void
    {
        $I->amOnPage('/contact');
        $I->click('Slovenščina', '#language');
        $I->seeCurrentUrlEquals('/sl/contact');
        $I->see('Kontakt', 'h1');
        $I->seeElement('#language button[value=sl][aria-current=true]');
        $I->amOnPage('/login');
        $I->see('Prijava', 'h1');
        $I->click('English', '#language');
        $I->seeCurrentUrlEquals('/login');
        $I->see('Log in', 'h1');
    }

    public function pageInAnotherLanguageIsRemembered(FunctionalTester $I): void
    {
        $I->amOnPage('/sl/how-it-works');
        $I->see('Kako deluje', 'h1');
        $I->amOnPage('/login');
        $I->see('Prijava', 'h1');
    }

    public function switchStaysOnThisSite(FunctionalTester $I): void
    {
        $I->stopFollowingRedirects();
        foreach (['https://example.com/', '//example.com', '/\\example.com', '', "/\nx"] as $back) {
            $I->amOnPage('/login');
            $token = $I->grabValueFrom('#language input[name=_token]');
            $I->sendAjaxPostRequest('/language', ['_token' => $token, 'language' => 'sl', 'page' => 'app_admin', 'back' => $back]);
            $I->assertSame('/sl', $I->grabHeader('Location'));
        }
        $I->sendAjaxPostRequest('/language', ['_token' => $token, 'language' => 'xx', 'back' => '/login']);
        $I->seeResponseCodeIs(404);
    }

    public function publicPagesPointToTheOtherLanguages(FunctionalTester $I): void
    {
        foreach (TranslatedPages::PAGES as $page) {
            $I->amOnRoute($page, ['_locale' => 'sl']);
            $I->seeResponseCodeIsSuccessful();
            $I->seeElement('html[lang=sl]');
            $english = $I->grabAttributeFrom('link[hreflang=en]', 'href');
            $I->assertSame($english, $I->grabAttributeFrom('link[hreflang=x-default]', 'href'));
            $I->assertSame($I->grabAttributeFrom('link[rel=canonical]', 'href'), $I->grabAttributeFrom('link[hreflang=sl]', 'href'));
            $I->amOnPage($english);
            $I->seeElement('html[lang=en]');
        }
    }

    public function userChoosesALanguage(FunctionalTester $I): void
    {
        $I->amLoggedInAsUser();
        $I->amOnPage('/settings/appearance');
        $I->submitForm('main form', ['appearance[locale]' => 'sl']);
        $I->see('Videz in jezik', 'h1');
        $I->seeInRepository(User::class, ['email' => 'user@example.com', 'locale' => 'sl']);
        // The setting wins over the browser.
        $I->haveHttpHeader('Accept-Language', 'en');
        $I->amOnPage('/settings/appearance');
        $I->see('Videz in jezik', 'h1');
        $I->click('English', '#language');
        $I->seeCurrentUrlEquals('/settings/appearance');
        $I->see('Appearance and language', 'h1');
        $I->seeInRepository(User::class, ['email' => 'user@example.com', 'locale' => 'en']);
    }

    public function registrationInSlovenian(FunctionalTester $I): void
    {
        $I->amOnPage('/sl/register');
        $I->submitForm('form[name=registration]', ['registration[email]' => 'nov@example.com', 'registration[password]' => AppHelper::PASSWORD, 'registration[dateOfBirth]' => '1990-05-15', 'registration[agreeTerms]' => '1']);
        $I->seeCurrentRouteIs('app_register_done');
        $I->see('Preveri e-pošto', 'h1');
        $user = $I->grabEntityFromRepository(User::class, ['email' => 'nov@example.com']);
        $I->assertSame('sl', $user->getLocale());
        $I->assertSame(['sl'], array_values(array_unique(array_map(static fn (Consent $consent): string => $consent->getLocale(), $I->grabEntitiesFromRepository(Consent::class, ['user' => $user])))));
        $I->assertSame(['Potrdi svoj e-poštni naslov'], $I->grabQueuedSubjects('nov@example.com'));
        $body = (string) $I->grabQueuedEmails('nov@example.com')[0]->getHtmlBody();
        $I->assertStringContainsString('<html lang="sl">', $body);
        $I->assertStringContainsString('Povezava deluje eno uro.', $body);
    }

    /** The page after the form has no language in its address. */
    public function registrationKeepsTheLanguageOfTheForm(FunctionalTester $I): void
    {
        foreach (['/sl/how-it-works' => ['/register', 'Check your email'], '/how-it-works' => ['/sl/register', 'Preveri e-pošto']] as $before => [$form, $heading]) {
            $I->amOnPage($before);
            $I->amOnPage($form);
            $I->submitForm('form[name=registration]', ['registration[email]' => md5($form).'@example.com', 'registration[password]' => AppHelper::PASSWORD, 'registration[dateOfBirth]' => '1990-05-15', 'registration[agreeTerms]' => '1']);
            $I->seeCurrentRouteIs('app_register_done');
            $I->see($heading, 'h1');
        }
    }

    /** The language of the reader, not of the person or task that caused the email. */
    public function emailsAreInTheLanguageOfTheUser(FunctionalTester $I): void
    {
        $slovenian = $I->haveReadyUser(Side::Orbit, 'sl@example.com');
        $slovenian->setLocale('sl');
        $english = $I->haveUser('en@example.com');
        $city = $I->haveCity('Vienna');
        $city->setTranslations(['sl' => 'Dunaj']);
        $event = $I->haveEvent(start: '2030-06-14 19:00', city: $city);
        $I->flushToDatabase();
        $I->grabService(Notifier::class)->tell(NotificationType::Reminder, $event, [$slovenian, $english]);
        $I->assertSame(['Dogodek zate na SynCuri'], $I->grabQueuedSubjects('sl@example.com'));
        $I->assertSame(['An event for you on SynCura'], $I->grabQueuedSubjects('en@example.com'));
        $body = (string) $I->grabQueuedEmails('sl@example.com')[0]->getHtmlBody();
        $I->assertStringContainsString('petek, 14. junij 2030', $body);
        $I->assertStringContainsString('Dunaj', $body);
        $body = (string) $I->grabQueuedEmails('en@example.com')[0]->getHtmlBody();
        $I->assertStringContainsString('14 June 2030', $body);
        $I->assertStringContainsString('Vienna', $body);
    }

    public function openedCityHasItsNameInTheLanguageOfTheUser(FunctionalTester $I): void
    {
        $city = $I->haveCity('Vienna');
        $city->setTranslations(['sl' => 'Dunaj']);
        $user = $I->haveUser('sl@example.com');
        $user->setLocale('sl');
        $city->setOpen(false);
        $I->haveProfile($user, $city);
        $city->setOpen(true);
        $I->flushToDatabase();
        $I->grabService(CityOpenedHandler::class)(new CityOpened((int) $city->getId()));
        $I->assertSame(['SynCura je odprta: Dunaj'], $I->grabQueuedSubjects('sl@example.com'));
    }

    /** All user pages in Slovenian: names, dates, and no English sentence left. */
    public function nothingInEnglishIsLeft(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $user = $match->getFirst();
        $user->setLocale('sl');
        $event = $I->haveEvent('Koncert', '2030-06-14 19:00');
        $I->flushToDatabase();
        $I->grabService(Notifier::class)->tell(NotificationType::Reminder, $event, [$user]);
        $english = array_filter(array_keys(Yaml::parseFile(codecept_root_dir('translations/messages.sl.yaml'))), static fn (string $id): bool => substr_count($id, ' ') > 1 && !str_contains($id, '{'));
        $I->assertGreaterThan(200, \count($english));
        $pages = $I->grabUserPages($user);
        $I->amOnPage('/events/'.$event->getId());
        $pages['event'] = $I->grabPageSource();
        foreach ($pages as $name => $html) {
            $text = html_entity_decode(strip_tags($html));
            $I->assertSame([], array_values(array_filter($english, static fn (string $id): bool => str_contains($text, $id))), "$name has no English text");
        }
        $I->see('petek, 14. junij 2030');
        $I->amOnRoute('app_profile');
        $I->see('Pohodništvo', 'main');
        $I->dontSee('Hiking', 'main');
    }

    public function adminStaysInEnglishAndTranslatesNames(FunctionalTester $I): void
    {
        $user = $I->amLoggedInAsAdmin();
        $user->setLocale('sl');
        $I->flushToDatabase();
        $interest = $I->grabEntityFromRepository(Interest::class, ['name' => 'Hiking']);
        $I->amOnPage('/admin/interest/'.$interest->getId().'/edit');
        $I->seeElement('html[lang=en]');
        $I->seeInField('Interest[translations][sl]', 'Pohodništvo');
        $I->see('In other languages', 'legend, label');
        $I->dontSee('In other languages', '.required'); // no star: it's optional
        $I->submitForm('#edit-Interest-form', ['Interest[translations][sl]' => 'Hoja v hribe']);
        $I->assertSame('Hoja v hribe', $I->grabEntityFromRepository(Interest::class, ['name' => 'Hiking'])->getNameIn('sl'));
        $I->amOnPage('/admin/interest');
        $I->see('Hoja v hribe', 'table');
        // Without a name in the language it is the English one.
        $I->assertSame('Vienna', (new City('Vienna', 'AT', 'Europe/Vienna', 48.2, 16.37))->getNameIn('sl'));
    }
}
