<?php

declare(strict_types=1);

namespace App\Tests\Support\Helper;

use App\Availability\Availability;
use App\Entity\Attempt;
use App\Entity\Challenge;
use App\Entity\City;
use App\Entity\Consent;
use App\Entity\Event;
use App\Entity\HiddenMatch;
use App\Entity\Interest;
use App\Entity\Profile;
use App\Entity\SearchCriteria;
use App\Entity\User;
use App\Entity\UserSide;
use App\Entity\Venue;
use App\Entity\Verification;
use App\Enum\AttemptStatus;
use App\Enum\ChallengeStage;
use App\Enum\ConsentType;
use App\Enum\EventStatus;
use App\Enum\Gender;
use App\Enum\Goal;
use App\Enum\Side;
use Codeception\Module;
use Codeception\Module\Doctrine;
use Codeception\Module\Symfony;
use Codeception\TestInterface;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Fixtures shared by the Unit and Functional suites. */
class AppHelper extends Module
{
    public const PASSWORD = 'correct horse battery';

    /** Every page of a logged-in user without an id in the address. Add new ones here. */
    private const USER_PAGES = ['/dashboard', '/met', '/events', '/notifications', '/settings/account', '/settings/appearance', '/settings/emails', '/settings/challenges', '/soulmate', '/orbit', '/soulmate/criteria', '/orbit/criteria', '/settings/profile', '/settings/sides', '/settings/verification', '/settings/privacy'];

    /** @param array<string, mixed> $settings */
    public function _beforeSuite(array $settings = []): void
    {
        if ('test' !== ($_SERVER['APP_ENV'] ?? null)) {
            throw new \RuntimeException('The tests run only with APP_ENV=test (tests/bootstrap.php).');
        }
    }

    public function _before(TestInterface $test): void
    {
        // Rate limits live in a cache pool that outlives the test's transaction.
        $this->symfony()->grabService('cache.rate_limiter')->clear();
    }

    /**
     * @param list<string>              $roles
     * @param list<\App\Enum\Side>|null $sides the sides that are on; null: not asked yet
     */
    public function haveUser(string $email = 'user@example.com', array $roles = [], string $password = self::PASSWORD, bool $emailVerified = true, ?array $sides = []): User
    {
        $user = (new User($email, new \DateTimeImmutable('1990-05-15'), Clock::get()->now()))->setRoles($roles)->setEmailVerified($emailVerified);
        $user->setPassword($this->symfony()->grabService(UserPasswordHasherInterface::class)->hashPassword($user, $password));
        $this->doctrine()->haveInRepository($user);
        foreach ([ConsentType::Terms, ConsentType::Privacy] as $type) {
            $this->doctrine()->haveInRepository(new Consent($user, $type, $type->currentVersion(), Clock::get()->now()));
        }
        foreach (null === $sides ? [] : Side::cases() as $side) {
            $record = new UserSide($user, $side, Clock::get()->now());
            $record->setEnabled(\in_array($side, $sides, true), Clock::get()->now());
            $this->doctrine()->haveInRepository($record);
        }

        return $user;
    }

    public function haveCity(string $name = 'Ljubljana', bool $open = true): City
    {
        $city = new City($name, 'SI', 'Europe/Ljubljana', 46.0569, 14.5058);
        $city->setOpen($open);
        $this->doctrine()->haveInRepository($city);

        return $city;
    }

    /** @param list<string> $interests */
    public function haveProfile(User $user, City $city, ?Gender $gender = Gender::Woman, array $interests = ['Hiking', 'Cooking', 'Travel']): Profile
    {
        $profile = new Profile($this->managed($user));
        $profile->setDisplayName('Anna');
        $profile->setCity($city);
        $profile->setGender($gender);
        $profile->setLanguages(['sl', 'en']);
        foreach ($interests as $name) {
            $profile->addInterest($this->doctrine()->grabEntityFromRepository(Interest::class, ['name' => $name]));
        }
        $this->doctrine()->haveInRepository($profile);

        return $profile;
    }

    public function haveCriteria(User $user, Side $side): SearchCriteria
    {
        $criteria = new SearchCriteria($this->managed($user), $side, 30, 40);
        $criteria->setGoal(Goal::for($side)[0]);
        $criteria->setGenders(Side::Soulmate === $side ? [Gender::Man] : []);
        $this->doctrine()->haveInRepository($criteria);

        return $criteria;
    }

    /** Somebody who meets every condition for a match on this side but hasn't switched it on. */
    public function haveReadyUser(Side $side, string $email = 'ready@example.com'): User
    {
        $user = $this->haveUser($email, sides: [$side]);
        $this->haveProfile($user, $this->doctrine()->grabEntitiesFromRepository(City::class, ['name' => 'Ljubljana'])[0] ?? $this->haveCity());
        $this->haveCriteria($user, $side);
        $this->haveVerification($user);
        if (Side::Soulmate === $side) {
            $this->haveConsent($user, ConsentType::SensitiveData);
        }

        return $this->managed($user);
    }

    /** Ready and switched on. Everybody made like this fits everybody else on the side. */
    public function haveAvailableUser(Side $side, string $email = 'ready@example.com', ?Gender $gender = Gender::Woman): User
    {
        $user = $this->haveReadyUser($side, $email);
        if (Side::Soulmate === $side) {
            $this->doctrine()->grabEntityFromRepository(Profile::class, ['user' => $user->getId()])->setGender($gender);
            $this->doctrine()->grabEntityFromRepository(SearchCriteria::class, ['user' => $user->getId()])->setGenders([Gender::Man === $gender ? Gender::Woman : Gender::Man]);
        }
        $this->assertTrue($this->symfony()->grabService(Availability::class)->switchOn($user, $side));

        return $user;
    }

    /**
     * A published event in Ljubljana for both sides, one hour long.
     *
     * @param string       $start     local time in the city, e.g. "+5 days 19:00"
     * @param list<string> $interests
     */
    public function haveEvent(string $title = 'Concert', string $start = '+5 days 19:00', ?Side $side = null, array $interests = [], EventStatus $status = EventStatus::Published, ?City $city = null): Event
    {
        $city ??= $this->doctrine()->grabEntitiesFromRepository(City::class, ['name' => 'Ljubljana'])[0] ?? $this->haveCity();
        $venue = $this->doctrine()->grabEntitiesFromRepository(Venue::class, ['city' => $city->getId(), 'public' => true])[0] ?? $this->haveVenue($city);
        $local = new \DateTimeImmutable(Clock::get()->now()->setTimezone(new \DateTimeZone($city->getTimezone()))->modify($start)->format('Y-m-d H:i:s'));
        $event = new Event();
        $event->setTitle($title);
        $event->setDescription('Something nice.');
        $event->setVenue($venue);
        $event->setLocalStart($local);
        $event->setLocalEnd($local->modify('+1 hour'));
        $event->setSide($side);
        $event->setStatus($status);
        foreach ($interests as $name) {
            $event->addInterest($this->doctrine()->grabEntityFromRepository(Interest::class, ['name' => $name]));
        }
        $this->doctrine()->haveInRepository($event);

        return $event;
    }

    public function haveVenue(City $city, string $name = 'Town hall', bool $public = true): Venue
    {
        $venue = new Venue();
        $venue->setName($name);
        $venue->setAddress('Main street 1');
        $venue->setCity($city);
        $venue->setPublic($public);
        $this->doctrine()->haveInRepository($venue);

        return $venue;
    }

    public function haveChallenge(string $text, ChallengeStage $stage, ?Side $side = null, int $difficulty = 1, bool $active = true): Challenge
    {
        $challenge = new Challenge();
        $challenge->setText($text);
        $challenge->setTranslations(['sl' => $text.' (sl)']);
        $challenge->setStage($stage);
        $challenge->setSide($side);
        $challenge->setDifficulty($difficulty);
        $challenge->setActive($active);
        $this->doctrine()->haveInRepository($challenge);

        return $challenge;
    }

    /** The clock of the app stands still at this moment until the end of the test. */
    public function haveTime(string $time): \DateTimeImmutable
    {
        $now = new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
        Clock::set(new MockClock($now));

        return $now;
    }

    public function _after(TestInterface $test): void
    {
        Clock::set(new NativeClock());
    }

    /** Two available people and their hidden match. */
    public function haveMatch(Side $side = Side::Orbit, string $emailA = 'a@example.com', string $emailB = 'b@example.com', string $found = 'now'): HiddenMatch
    {
        $a = $this->haveAvailableUser($side, $emailA);
        $b = $this->haveAvailableUser($side, $emailB, Gender::Man);
        $match = new HiddenMatch($a, $b, $side, $this->doctrine()->grabEntityFromRepository(City::class, ['name' => 'Ljubljana']), 80, \DateTimeImmutable::createFromInterface(Clock::get()->now()->modify($found)));
        $this->doctrine()->haveInRepository($match);

        return $match;
    }

    /** Both went to an event yesterday and want to see each other again. Confirmed now. */
    public function haveConfirmedMatch(string $emailA, string $emailB, Side $side = Side::Orbit): HiddenMatch
    {
        $match = $this->haveMatch($side, $emailA, $emailB);
        $now = \DateTimeImmutable::createFromInterface(Clock::get()->now());
        $attempt = new Attempt($match, $this->haveEvent('Where they met', '-2 days 19:00'), $now->modify('-5 days'));
        $attempt->send($now->modify('-5 days'));
        $attempt->finish(AttemptStatus::Confirmed, $now);
        $this->doctrine()->haveInRepository($attempt);
        $match->confirm($now);
        $this->doctrine()->haveInRepository($match);

        return $match;
    }

    /**
     * The visible part of every page a user can open, to compare before and after something they must not notice.
     *
     * @return array<string, string> by address
     */
    public function grabUserPages(?User $user = null): array
    {
        if ($user) {
            $this->symfony()->amLoggedInAs($user);
        }
        $pages = [];
        foreach (self::USER_PAGES as $page) {
            $this->symfony()->amOnPage($page);
            $this->symfony()->seeResponseCodeIsSuccessful();
            $pages[$page] = preg_replace('/(value|content|nonce)="[^"]{20,}"/', '', $this->symfony()->grabPageSource());
        }

        return $pages;
    }

    public function haveConsent(User $user, ConsentType $type): void
    {
        $this->doctrine()->haveInRepository(new Consent($this->managed($user), $type, $type->currentVersion(), Clock::get()->now()));
    }

    /** Makes the user verified, valid for a year unless another date is given. */
    public function haveVerification(User $user, string $validUntil = '+1 year'): Verification
    {
        $now = Clock::get()->now();
        $verification = new Verification($this->managed($user), bin2hex(random_bytes(16)), $now->modify('-1 month'));
        $verification->verify($now->modify('-1 month'), $now->modify($validUntil));
        $this->doctrine()->haveInRepository($verification);

        return $verification;
    }

    public function amLoggedInAsUser(string $email = 'user@example.com'): User
    {
        $user = $this->haveUser($email);
        $this->symfony()->amLoggedInAs($user);

        return $user;
    }

    public function amLoggedInAsAdmin(string $email = 'admin@example.com'): User
    {
        $admin = $this->haveUser($email, ['ROLE_ADMIN']);
        $this->symfony()->amLoggedInAs($admin);

        return $admin;
    }

    /** Any request, also one that no form or link of a page would send. */
    public function grabAnswerTo(string $method, string $address): \Symfony\Component\HttpFoundation\Response
    {
        $client = $this->symfony()->client;
        \assert($client instanceof \Symfony\Component\HttpKernel\HttpKernelBrowser);
        $client->request($method, $address);

        return $client->getResponse();
    }

    public function grabHeader(string $name): string
    {
        return (string) $this->symfony()->client?->getInternalResponse()->getHeader($name);
    }

    /**
     * Sends JSON, as our scripts do, and gives the answer.
     *
     * @param array<string, mixed> $data
     */
    public function postJson(string $url, array $data = []): string
    {
        $module = $this->symfony();
        $module->_loadPage('POST', $url, [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode($data, \JSON_THROW_ON_ERROR));

        return $module->_getResponseContent();
    }

    /**
     * The emails waiting in the queue for this address, oldest first (they are queued, not sent).
     *
     * @return list<\Symfony\Component\Mime\Email>
     */
    public function grabQueuedEmails(string $to): array
    {
        $transport = $this->symfony()->grabService('messenger.transport.async');
        $emails = [];
        foreach ($transport->all() as $envelope) {
            $message = $envelope->getMessage();
            $email = $message instanceof SendEmailMessage ? $message->getMessage() : null;
            if ($email instanceof Email && $email->getTo()[0]->getAddress() === $to) {
                $emails[] = $email;
            }
        }

        return $emails;
    }

    /** The path and query of the first button in the newest email to this address. */
    public function grabLinkFromEmail(string $to): string
    {
        $emails = $this->grabQueuedEmails($to);
        $this->assertNotEmpty($emails, "an email to $to is queued");
        $this->assertSame(1, preg_match('/<a href="([^"]+)"/', (string) end($emails)->getHtmlBody(), $match));
        $link = html_entity_decode($match[1]);
        $this->assertStringContainsString($link, (string) end($emails)->getTextBody(), 'the text version has the link too');
        $url = parse_url($link);

        return $url['path'].(isset($url['query']) ? '?'.$url['query'] : '');
    }

    /** @return list<string> */
    public function grabQueuedSubjects(string $to): array
    {
        return array_map(static fn (Email $email): string => (string) $email->getSubject(), $this->grabQueuedEmails($to));
    }

    /** The same user as the current entity manager knows it: a request may have cleared it. */
    private function managed(User $user): User
    {
        return $this->doctrine()->grabEntityFromRepository(User::class, ['id' => $user->getId()]);
    }

    protected function symfony(): Symfony
    {
        $module = $this->getModule('Symfony');
        \assert($module instanceof Symfony);

        return $module;
    }

    protected function doctrine(): Doctrine
    {
        $module = $this->getModule('Doctrine');
        \assert($module instanceof Doctrine);

        return $module;
    }
}
