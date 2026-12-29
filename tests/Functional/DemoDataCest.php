<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Availability\Availability;
use App\Entity\Challenge;
use App\Entity\ChallengeSuggestion;
use App\Entity\City;
use App\Entity\Event;
use App\Entity\User;
use App\Enum\ChallengeStage;
use App\Enum\Side;
use App\Enum\VerificationStatus;
use App\Event\EventAnswers;
use App\Side\SideManager;
use App\Tests\Support\FunctionalTester;
use App\Verification\VerificationManager;

final class DemoDataCest
{
    public function eventsCanBeOver(FunctionalTester $I): void
    {
        $user = $I->haveReadyUser(Side::Orbit);
        $event = $I->haveEvent();
        $event->setDemo(true);
        $I->haveEvent('Not a demo event');
        $I->grabService(EventAnswers::class)->answer($user, $event, true);
        $I->assertStringContainsString('1 events are over now', $I->runSymfonyConsoleCommand('app:demo-data', ['--events-over' => true]));
        $I->amLoggedInAs($user);
        $I->amOnPage('/events/'.$event->getId().'/met');
        $I->seeResponseCodeIsSuccessful();
    }

    public function challengesCanBeTestedAtOnce(FunctionalTester $I): void
    {
        $user = $I->haveReadyUser(Side::Orbit);
        $event = $I->haveEvent();
        $event->setDemo(true);
        $I->haveChallenge('Before', ChallengeStage::BeforeEvent);
        $I->haveChallenge('At', ChallengeStage::AtEvent);
        $I->grabService(EventAnswers::class)->answer($user, $event, true);
        foreach (['before' => ['Before'], 'at' => ['Before', 'At'], 'after' => ['Before', 'At']] as $option => $expected) {
            $I->assertStringContainsString('The challenges are given', $I->runSymfonyConsoleCommand('app:demo-data', ['--challenges' => $option]));
            $I->assertSame($expected, array_map(static fn (ChallengeSuggestion $suggestion): string => (string) $suggestion->getChallenge(), $I->grabEntitiesFromRepository(ChallengeSuggestion::class)));
        }
        $I->runSymfonyConsoleCommand('app:demo-data', ['--challenges' => 'x'], [], 2);
    }

    public function commandFillsTheDatabase(FunctionalTester $I): void
    {
        $I->haveUser('real@example.com');
        $I->haveUser('demo05@example.com'); // somebody's own account with a demo address
        $I->haveCity('Ljubljana')->setTranslations(['sl' => 'Lublana']); // an admin's own choice
        $I->flushToDatabase();
        $output = $I->runSymfonyConsoleCommand('app:demo-data');
        $I->assertStringContainsString('Left alone', $output);
        $I->assertFalse($I->grabEntityFromRepository(User::class, ['email' => 'demo05@example.com'])->isDemo());

        $sides = $statuses = $available = [];
        foreach ($I->grabEntitiesFromRepository(User::class, ['demo' => true]) as $user) {
            if (!str_starts_with($user->getEmail(), 'demo')) {
                continue;
            }
            $sides[] = implode('+', array_map(static fn (Side $side): string => $side->value, $I->grabService(SideManager::class)->getActive($user)));
            $status = $I->grabService(VerificationManager::class)->getStatus($user);
            $statuses[$status->value] = true;
            foreach (Side::cases() as $side) {
                if ($I->grabService(Availability::class)->isAvailable($user, $side)) {
                    $available[$user->getEmail()] = true;
                    $I->assertSame(VerificationStatus::Verified, $status);
                }
            }
        }
        $I->assertEquals(['soulmate' => 14, 'orbit' => 15, 'soulmate+orbit' => 10], array_count_values($sides)); // demo05 is left out
        $I->assertEqualsCanonicalizing(['verified', 'expired', 'not_started'], array_keys($statuses));
        foreach (['01', '02', '03', '04', '16', '17', '18', '19'] as $number) {
            $I->assertArrayHasKey("demo$number@example.com", $available, 'the pairs are ready for matching');
        }
        $I->assertLessThan(39, \count($available));
        $I->assertSame(['Berlin', 'Zagreb'], array_map(static fn (City $city): string => $city->getName(), $I->grabEntitiesFromRepository(City::class, ['open' => false])));

        $names = array_map(static fn (City $city): string => $city->getNameIn('sl'), $I->grabEntitiesFromRepository(City::class));
        $I->assertEqualsCanonicalizing(['Lublana', 'Dunaj', 'Berlin', 'Zagreb'], $names);

        $now = new \DateTimeImmutable();
        $events = $I->grabEntitiesFromRepository(Event::class);
        $I->assertCount(12, $events);
        $I->assertCount(1, array_filter($events, static fn (Event $event): bool => $event->isCancelled()));
        foreach ($events as $event) {
            $I->assertTrue($event->getCity()->isOpen() && $event->getVenue()->isPublic());
            $I->assertTrue($event->getStartsAt() > $now && $event->getStartsAt() < $now->modify('+30 days'));
            $I->assertCount(0, $I->grabService('validator')->validate($event));
        }

        // Some challenges to test with; an admin's own choice stays after the second run.
        $active = $I->grabEntitiesFromRepository(Challenge::class, ['active' => true]);
        $I->assertCount(24, $active);
        foreach (\array_slice($active, 1) as $challenge) {
            $challenge->setActive(false);
        }
        $I->flushToDatabase();

        // The printed password works, also after a second run, which makes no duplicates.
        $count = \count($I->grabEntitiesFromRepository(User::class));
        $output = $I->runSymfonyConsoleCommand('app:demo-data');
        $I->assertCount($count, $I->grabEntitiesFromRepository(User::class));
        $I->assertCount(12, $I->grabEntitiesFromRepository(Event::class));
        $I->assertCount(1, $I->grabEntitiesFromRepository(Challenge::class, ['active' => true]));
        $I->assertSame(1, preg_match('/\b([0-9a-f]{12})\b/', $output, $match));
        $I->amOnPage('/login');
        $I->submitForm('main form', ['_username' => 'admin@example.com', '_password' => $match[1]]);
        $I->amOnPage('/admin');
        $I->seeCurrentRouteIs('admin');

        // Reset removes only demo users.
        $id = $I->grabEntityFromRepository(User::class, ['email' => 'demo01@example.com'])->getId();
        $I->runSymfonyConsoleCommand('app:demo-data', ['--reset' => true]);
        $I->assertCount($count, $I->grabEntitiesFromRepository(User::class));
        $I->assertCount(12, $I->grabEntitiesFromRepository(Event::class));
        $I->assertNotSame($id, $I->grabEntityFromRepository(User::class, ['email' => 'demo01@example.com'])->getId());
        $I->seeInRepository(User::class, ['email' => 'real@example.com']);

        // The test login opens an account that is ready for matching.
        $I->amOnPage('/_dev/login/test-a');
        $I->seeCurrentRouteIs('app_dashboard');
        $I->amOnPage('/soulmate');
        $I->see('On', '#availability .badge');
    }
}
