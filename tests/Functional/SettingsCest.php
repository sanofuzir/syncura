<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Account\AccountDeleter;
use App\Entity\AdminLog;
use App\Entity\BlockedEmail;
use App\Entity\Consent;
use App\Entity\EventAnswer;
use App\Entity\HiddenMatch;
use App\Entity\Profile;
use App\Entity\Report;
use App\Entity\SearchCriteria;
use App\Entity\User;
use App\Enum\AdminAction;
use App\Enum\ReportReason;
use App\Enum\Side;
use App\Enum\Theme;
use App\Enum\UserStatus;
use App\Retention\DataCleaner;
use App\Tests\Support\FunctionalTester;
use App\Tests\Support\Helper\AppHelper;

final class SettingsCest
{
    public function passwordIsAskedForFirstAndAgainLater(FunctionalTester $I): void
    {
        $I->haveTime('2030-01-10 10:00');
        $I->amLoggedInAsUser();
        foreach (['/settings/email', '/settings/password', '/settings/data', '/settings/delete'] as $page) {
            $I->amOnPage($page);
            $I->seeCurrentUrlEquals('/settings/confirm-password');
        }
        $this->confirm($I, 'wrong password');
        $I->see('This password is wrong.');
        $this->confirm($I);
        $I->seeCurrentUrlEquals('/settings/delete');
        $I->haveTime('2030-01-10 10:14');
        $I->amOnPage('/settings/email');
        $I->seeCurrentUrlEquals('/settings/email');
        $I->haveTime('2030-01-10 10:16');
        $I->amOnPage('/settings/email');
        $I->seeCurrentUrlEquals('/settings/confirm-password');
    }

    public function passwordGuessesAreLimited(FunctionalTester $I): void
    {
        $I->amLoggedInAsUser();
        $I->amOnPage('/settings/confirm-password');
        for ($i = 0; $i < 5; ++$i) {
            $this->confirm($I, 'wrong password');
        }
        $this->confirm($I);
        $I->see('Too many attempts.');
        $I->amOnPage('/settings/delete');
        $I->seeCurrentUrlEquals('/settings/confirm-password');
    }

    public function otherAccountsInTheSameBrowserHaveToConfirmToo(FunctionalTester $I): void
    {
        $this->open($I, '/settings/delete');
        $I->amLoggedInAsUser('other@example.com');
        $I->amOnPage('/settings/delete');
        $I->seeCurrentUrlEquals('/settings/confirm-password');
    }

    public function newEmailCountsOnlyAfterTheLink(FunctionalTester $I): void
    {
        $this->open($I, '/settings/email');
        $I->submitForm('main form', ['new_email[email]' => 'User@example.com']);
        $I->see('This is already your email address.');
        $I->submitForm('main form', ['new_email[email]' => 'New@Example.com']);
        $I->see('new@example.com', '#new-email');
        $I->see('user@example.com', '#email');
        $I->assertSame([], $I->grabQueuedSubjects('user@example.com'));
        $link = $I->grabLinkFromEmail('new@example.com');
        $I->assertStringNotContainsString('example.com', $link);

        $I->amOnPage(str_replace('address=', 'address=0', $link));
        $I->see('This link is not valid');
        $I->amOnPage($link);
        $I->see('Your email address is changed.');
        $I->see('new@example.com', '#email');
        $I->dontSeeElement('#new-email');
        $I->assertSame(['Your email address was changed'], $I->grabQueuedSubjects('user@example.com'));
        $I->assertStringNotContainsString('new@example.com', (string) $I->grabQueuedEmails('user@example.com')[0]->getHtmlBody());
        $I->amOnPage('/settings/account'); // this session goes on
        $I->see('new@example.com', '#email');
        $I->amOnPage($link);
        $I->see('This link is not valid');
    }

    public function linkAlsoWorksInAnotherBrowser(FunctionalTester $I): void
    {
        $this->open($I, '/settings/email');
        $I->submitForm('main form', ['new_email[email]' => 'new@example.com']);
        $link = $I->grabLinkFromEmail('new@example.com');
        $this->forgetSession($I);
        $I->amOnPage($link);
        $I->seeCurrentUrlEquals('/login');
        $I->seeInRepository(User::class, ['email' => 'new@example.com', 'newEmail' => null]);
    }

    /** Somebody who got into the account asked for a new address: the owner's new password has to stop that too. */
    public function newPasswordCancelsTheNewAddress(FunctionalTester $I): void
    {
        $this->open($I, '/settings/email');
        $I->submitForm('main form', ['new_email[email]' => 'intruder@example.com']);
        $link = $I->grabLinkFromEmail('intruder@example.com');
        $this->forgetSession($I);
        $I->amOnPage('/reset-password');
        $I->submitForm('main form', ['forgotten_password[email]' => 'user@example.com']);
        $I->amOnPage($I->grabLinkFromEmail('user@example.com'));
        $I->submitForm('main form', ['new_password[password]' => 'a completely new one']);
        $I->see('Your password has been changed.');
        $I->amOnPage($link);
        $I->see('This link is not valid');
        $I->seeInRepository(User::class, ['email' => 'user@example.com', 'newEmail' => null]);
    }

    public function newPasswordInSettingsCancelsTheNewAddressToo(FunctionalTester $I): void
    {
        $this->open($I, '/settings/email');
        $I->submitForm('main form', ['new_email[email]' => 'intruder@example.com']);
        $I->amOnPage('/settings/password');
        $I->submitForm('main form', ['new_password[password]' => 'a completely new one']);
        $I->seeInRepository(User::class, ['email' => 'user@example.com', 'newEmail' => null]);
    }

    public function nobodyLearnsThatAnAddressIsTaken(FunctionalTester $I): void
    {
        $I->haveUser('taken@example.com');
        $this->open($I, '/settings/email');
        $I->submitForm('main form', ['new_email[email]' => 'taken@example.com']);
        $I->see('We sent a link to the new address.');
        $I->assertSame(['You already have a SynCura account'], $I->grabQueuedSubjects('taken@example.com'));
    }

    public function newPasswordEndsOtherSessions(FunctionalTester $I): void
    {
        $this->open($I, '/settings/password');
        $I->submitForm('main form', ['new_password[password]' => 'short']);
        $I->see('at least 12 characters');
        $user = $I->grabEntityFromRepository(User::class, ['email' => 'user@example.com']);
        $before = $user->getPassword();
        $I->submitForm('main form', ['new_password[password]' => 'a completely new one']);
        $I->see('Your password is changed.');
        $I->amOnPage('/settings/account'); // this session goes on
        $I->seeCurrentUrlEquals('/settings/account');

        $I->assertNotSame($before, $I->grabEntityFromRepository(User::class, ['email' => 'user@example.com'])->getPassword());
        $old = clone $user;
        $old->setPassword($before); // what another session still has
        $this->forgetSession($I);
        $I->amLoggedInAs($old);
        $I->amOnPage('/settings/account');
        $I->seeCurrentUrlEquals('/login');
    }

    /** The same email after a reset link: PasswordResetCest. */
    public function newPasswordIsAlwaysToldByEmail(FunctionalTester $I): void
    {
        foreach (['en' => ['Your password was changed', 'If it wasn’t you'], 'sl' => ['Tvoje geslo je bilo spremenjeno', 'Če to nisi bil(a) ti']] as $locale => [$subject, $text]) {
            $this->forgetSession($I);
            $user = $I->haveUser("$locale@example.com");
            $user->setLocale($locale);
            $user->setEventEmails(false); // makes no difference
            $I->flushToDatabase();
            $I->amLoggedInAs($user);
            $I->amOnPage('/settings/password');
            $this->confirm($I);
            $I->submitForm('main form', ['new_password[password]' => 'short']);
            $I->assertSame([], $I->grabQueuedEmails("$locale@example.com"));
            $I->submitForm('main form', ['new_password[password]' => 'a completely new one']);
            $I->assertSame([$subject], $I->grabQueuedSubjects("$locale@example.com"));
            $email = $I->grabQueuedEmails("$locale@example.com")[0];
            foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $body) {
                $I->assertStringContainsString($text, $body);
                $I->assertStringNotContainsString('a completely new one', $body);
                $I->assertStringNotContainsString('href', $body);
                $I->assertStringNotContainsString('http', $body);
            }
        }
    }

    public function appearance(FunctionalTester $I): void
    {
        $I->amLoggedInAsUser();
        $I->amOnPage('/settings/appearance');
        $I->seeInSource("const theme = 'device'");
        $I->submitForm('main form', ['appearance[theme]' => 'dark']);
        $I->seeInSource("const theme = 'dark'");
        $I->seeInRepository(User::class, ['email' => 'user@example.com', 'theme' => Theme::Dark]);
    }

    public function dataHasNothingAboutOthers(FunctionalTester $I): void
    {
        $match = $I->haveMatch(Side::Soulmate, 'a@example.com', 'b@example.com');
        $user = $match->getFirst();
        $event = $I->haveEvent('Jazz night');
        $I->haveInRepository(new EventAnswer($user, $event, true, new \DateTimeImmutable()));
        $I->haveInRepository(new Report($user, ReportReason::cases()[0], 'b was rude', new \DateTimeImmutable(), $event, $match->getSecond(), 'ABC234'));
        $I->amLoggedInAs($user);
        $I->amOnPage('/settings/data');
        $this->confirm($I);
        $I->submitForm('#download', []);
        $I->seeResponseCodeIsSuccessful();
        $source = $I->grabPageSource();
        $data = json_decode($source, true, flags: \JSON_THROW_ON_ERROR);
        $I->assertSame('a@example.com', $data['account']['email']);
        $I->assertSame('Anna', $data['profile']['name']);
        $I->assertSame('Jazz night', $data['event_answers'][0]['event']);
        $I->assertCount(1, $data['criteria']);
        $I->assertCount(3, $data['consents']);
        $I->assertStringContainsString('possible matches', $data['about_this_file']);
        $I->assertSame(['about_this_file', 'created', 'account', 'profile', 'sides', 'criteria', 'consents', 'passkeys', 'verifications', 'event_answers', 'challenges', 'notifications'], array_keys($data));
        foreach (['b@example.com', 'b was rude', 'ABC234', $match->getFirst()->getPassword()] as $secret) {
            $I->assertStringNotContainsString($secret, $source);
        }
    }

    public function deletedAccountLeavesNothingThatPointsToThePerson(FunctionalTester $I): void
    {
        $match = $I->haveMatch(Side::Orbit, 'a@example.com', 'b@example.com');
        [$user, $other] = $match->getUsers();
        $id = $user->getId();
        $event = $I->haveEvent();
        $now = new \DateTimeImmutable();
        $I->haveInRepository(new EventAnswer($user, $event, true, $now));
        $I->haveInRepository(new AdminLog($user, null, AdminAction::PauseMatching, $now, 'Wrote about a@example.com'));
        $by = new Report($user, ReportReason::cases()[0], 'I am a@example.com', $now, $event, $other, 'ABC234');
        $about = new Report($other, ReportReason::cases()[0], 'Anna from Ljubljana', $now, $event, $user, 'ABC235');
        $about->setNote('Called Anna');
        $I->haveInRepository($by);
        $I->haveInRepository($about);
        $consents = \count($I->grabEntitiesFromRepository(Consent::class, ['user' => $id]));

        $I->amLoggedInAs($user);
        $I->amOnPage('/settings/delete');
        $this->confirm($I);
        $I->submitForm('#delete', []);
        $I->see('Your account and your data are deleted.');
        $I->see('Log in');

        $I->dontSeeInRepository(User::class, ['email' => 'a@example.com']);
        foreach ([Profile::class, SearchCriteria::class, EventAnswer::class] as $class) {
            $I->dontSeeInRepository($class, ['user' => $id]);
        }
        $I->assertCount(0, $I->grabEntitiesFromRepository(HiddenMatch::class));
        $I->assertCount($consents, $I->grabEntitiesFromRepository(Consent::class, ['user' => null]));
        $I->seeInRepository(AdminLog::class, ['user' => null, 'action' => AdminAction::PauseMatching, 'reason' => null]);
        $I->seeInRepository(Report::class, ['reporter' => null, 'reported' => $other->getId(), 'text' => null, 'code' => null]);
        $I->seeInRepository(Report::class, ['reporter' => $other->getId(), 'reported' => null, 'text' => null, 'note' => null, 'code' => null]);
        $I->assertSame(['Your account is deleted'], $I->grabQueuedSubjects('a@example.com'));
        $I->assertSame([], $I->grabQueuedSubjects('b@example.com'));
        $I->assertCount(0, $I->grabEntitiesFromRepository(BlockedEmail::class));

        $I->amLoggedInAsAdmin();
        foreach (['/admin/report', '/admin/admin-log'] as $page) { // records without a user don't break the lists
            $I->amOnPage($page);
            $I->seeResponseCodeIsSuccessful();
        }
    }

    public function blockedPersonCannotRegisterAgainForAYear(FunctionalTester $I): void
    {
        $I->haveTime('2030-01-10 10:00');
        $user = $I->haveUser('bad@example.com');
        $user->setStatus(UserStatus::Blocked);
        $I->grabService(AccountDeleter::class)->delete($user);
        $I->assertCount(1, $I->grabEntitiesFromRepository(BlockedEmail::class));
        $I->assertStringNotContainsString('bad', $I->grabEntitiesFromRepository(BlockedEmail::class)[0]->getHash());

        $this->register($I);
        $I->dontSeeInRepository(User::class, ['email' => 'bad@example.com']);
        $this->forgetSession($I);
        $this->open($I, '/settings/email');
        $I->submitForm('main form', ['new_email[email]' => 'BAD@example.com']);
        $I->see('We sent a link to the new address.');
        $I->assertSame(['Your account is deleted'], $I->grabQueuedSubjects('bad@example.com'));

        $I->haveTime('2031-01-10 10:01');
        $I->grabService(DataCleaner::class)->clean();
        $I->assertCount(0, $I->grabEntitiesFromRepository(BlockedEmail::class));
        $I->amOnPage('/settings/account');
        $I->submitForm('#logout', []);
        $this->register($I);
        $I->seeInRepository(User::class, ['email' => 'bad@example.com']);
    }

    private function forgetSession(FunctionalTester $I): void
    {
        $I->resetCookie($I->grabService('session.factory')->createSession()->getName());
    }

    private function register(FunctionalTester $I): void
    {
        $I->amOnPage('/register');
        $I->submitForm('main form', [
            'registration[email]' => 'bad@example.com', 'registration[password]' => AppHelper::PASSWORD,
            'registration[dateOfBirth]' => '1990-05-15', 'registration[agreeTerms]' => '1',
        ]);
        $I->seeCurrentUrlEquals('/register/done');
    }

    private function open(FunctionalTester $I, string $page): void
    {
        $I->amLoggedInAsUser();
        $I->amOnPage($page);
        $this->confirm($I);
        $I->seeCurrentUrlEquals($page);
    }

    private function confirm(FunctionalTester $I, string $password = AppHelper::PASSWORD): void
    {
        $I->submitForm('main form', ['confirm_password[password]' => $password]);
    }
}
