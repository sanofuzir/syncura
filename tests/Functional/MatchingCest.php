<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Availability\Availability;
use App\Entity\City;
use App\Entity\HiddenMatch;
use App\Entity\SearchCriteria;
use App\Entity\User;
use App\Entity\UserSide;
use App\Enum\Goal;
use App\Enum\Job;
use App\Enum\MatchEnd;
use App\Enum\MatchStatus;
use App\Enum\Side;
use App\Matching\MatchingRun;
use App\Matching\MatchingSchedule;
use App\Message\MatchPeople;
use App\Repository\JobRunRepository;
use App\Tests\Support\FunctionalTester;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Lock\LockFactory;

final class MatchingCest
{
    public function runFindsAMatchOnlyOnce(FunctionalTester $I): void
    {
        $a = $I->haveAvailableUser(Side::Orbit, 'a@example.com');
        $b = $I->haveAvailableUser(Side::Orbit, 'b@example.com');
        $I->haveReadyUser(Side::Orbit, 'not-switched-on@example.com');

        $output = $I->runSymfonyConsoleCommand('app:match:run');
        $match = $this->onlyMatch($I);
        $I->assertSame([$a->getId(), $b->getId()], [$match->getFirst()->getId(), $match->getSecond()->getId()]);
        $I->assertSame([Side::Orbit, MatchStatus::Found, 80], [$match->getSide(), $match->getStatus(), $match->getScore()]);
        $I->assertStringNotContainsString('@', $output, 'only ids are printed');

        $I->runSymfonyConsoleCommand('app:match:run');
        $this->onlyMatch($I);
    }

    /** A user must not be able to notice a match anywhere. */
    public function noPageChangesAfterAMatch(FunctionalTester $I): void
    {
        $user = $I->haveAvailableUser(Side::Orbit, 'a@example.com');
        $I->haveAvailableUser(Side::Orbit, 'b@example.com');
        $before = $I->grabUserPages($user);
        $I->runSymfonyConsoleCommand('app:match:run');
        $this->onlyMatch($I);
        $after = $I->grabUserPages($user);
        foreach ($before as $page => $source) {
            $I->assertSame($source, $after[$page], $page);
        }
        $I->assertSame([], $I->grabQueuedEmails('a@example.com'));
        $I->assertSame([], $I->grabQueuedEmails('b@example.com'));
    }

    public function bestPairsGoFirstAndEverybodyGetsOne(FunctionalTester $I): void
    {
        $users = [];
        foreach (['a', 'b', 'c', 'd', 'e'] as $name) {
            $users[$name] = $I->haveAvailableUser(Side::Orbit, "$name@example.com");
        }
        // a and d have the same goal, the others another one; b has waited longest, then e, then c.
        $this->setGoal($I, $users['a'], Goal::Culture);
        $this->setGoal($I, $users['d'], Goal::Culture);
        foreach (['c' => '-1 day', 'e' => '-2 days', 'b' => '-3 days'] as $name => $since) {
            $side = $I->grabEntityFromRepository(UserSide::class, ['user' => $users[$name]->getId(), 'side' => Side::Orbit]);
            $side->setAvailable(false, new \DateTimeImmutable());
            $side->setAvailable(true, new \DateTimeImmutable($since));
        }
        $this->flush($I);

        $I->assertSame(['b-e', 'a-d'], $this->run($I), 'c fits a too, but a and d are a better pair');
        $I->assertSame([], $this->run($I), 'c is left over');
        $I->haveAvailableUser(Side::Orbit, 'f@example.com');
        $I->assertSame(['c-f'], $this->run($I));
    }

    public function sidesAreSeparate(FunctionalTester $I): void
    {
        $I->haveAvailableUser(Side::Soulmate, 'a@example.com');
        $I->haveAvailableUser(Side::Orbit, 'b@example.com');
        $I->runSymfonyConsoleCommand('app:match:run');
        $I->dontSeeInRepository(HiddenMatch::class);
    }

    public function aMatchEndsQuietlyAndIsNotTriedAgain(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $user = $match->getSecond();
        $availability = $I->grabService(Availability::class);
        $I->assertSame([], $this->run($I));
        $I->assertTrue($match->isActive());

        $availability->switchOff($user, Side::Orbit);
        $I->assertSame([], $this->run($I));
        $I->assertSame([MatchStatus::Ended, MatchEnd::Unavailable], [$match->getStatus(), $match->getEndReason()]);
        $I->assertNotNull($match->getClosedAt());
        $I->assertSame([], $I->grabQueuedEmails('a@example.com'));

        $availability->switchOn($user, Side::Orbit);
        $I->assertSame([], $this->run($I), 'the same pair isn’t tried again');
        $I->haveAvailableUser(Side::Orbit, 'c@example.com');
        $I->assertSame(['a-c'], $this->run($I), 'somebody else is');
    }

    public function otherReasonsToEnd(FunctionalTester $I): void
    {
        $old = $I->haveMatch(found: '-90 days');
        $this->run($I);
        $I->assertSame(MatchEnd::TooOld, $old->getEndReason());

        $match = $I->haveMatch(emailA: 'c@example.com', emailB: 'd@example.com');
        $this->setGoal($I, $match->getFirst(), Goal::Culture);
        $this->run($I);
        $I->assertTrue($match->isActive(), 'a lower score doesn’t end it');
        $I->grabEntityFromRepository(SearchCriteria::class, ['user' => $match->getFirst()->getId()])->setMinAge(39);
        $this->flush($I);
        $this->run($I);
        $I->assertSame(MatchEnd::NoLongerFits, $match->getEndReason());
    }

    public function closedCityEndsItsMatches(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $match->getCity()->setOpen(false);
        $this->flush($I);
        $I->assertSame([], $this->run($I));
        $I->assertSame(MatchEnd::Unavailable, $match->getEndReason());
    }

    public function withdrawnConsentEndsTheMatchAtOnce(FunctionalTester $I): void
    {
        $match = $I->haveMatch(Side::Soulmate);
        $id = $match->getId();
        $I->amLoggedInAs($match->getFirst());
        $I->amOnPage('/settings/privacy/withdraw');
        $I->submitForm('#withdraw', []);
        $I->assertSame(MatchEnd::Unavailable, $I->grabEntityFromRepository(HiddenMatch::class, ['id' => $id])->getEndReason());
    }

    public function onlyOneRunAtATime(FunctionalTester $I): void
    {
        $I->haveAvailableUser(Side::Orbit, 'a@example.com');
        $I->haveAvailableUser(Side::Orbit, 'b@example.com');
        $city = $I->grabEntityFromRepository(City::class, ['name' => 'Ljubljana']);
        $lock = $I->grabService(LockFactory::class)->createLock('matching-'.$city->getId().'-orbit');
        $lock->acquire();
        $I->assertNull($I->grabService(MatchingRun::class)->runIn($city, Side::Orbit));
        $I->dontSeeInRepository(HiddenMatch::class);
        $lock->release();
        $I->assertCount(1, $I->grabService(MatchingRun::class)->runIn($city, Side::Orbit) ?? []);
    }

    public function theScheduleQueuesEveryCityAndSide(FunctionalTester $I): void
    {
        $id = $I->haveCity()->getId();
        ($I->grabService(MatchingSchedule::class))();
        $messages = [];
        foreach ($I->grabService('messenger.transport.async')->all() as $envelope) {
            $messages[] = $envelope->getMessage();
        }
        $run = (int) $I->grabService(JobRunRepository::class)->findLast(Job::Matching)?->getId();
        $I->assertEquals([new MatchPeople($id, Side::Soulmate, $run), new MatchPeople($id, Side::Orbit, $run)], $messages);
    }

    public function onlyAdminsSeeMatches(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $I->amLoggedInAs($match->getFirst());
        $I->amOnPage('/admin/hidden-match');
        $I->seeResponseCodeIs(403);

        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/hidden-match');
        $I->see('a@example.com');
        $I->see('b@example.com');
        $I->see('80');
        $I->dontSeeElement('.action-new');
        $I->dontSeeElement('.action-edit');
        $I->dontSeeElement('.action-delete');
        $I->amOnPage('/admin/hidden-match/'.$match->getId().'/edit');
        $I->seeResponseCodeIsClientError();
    }

    /** @return list<string> the new matches as "a-b" */
    private function run(FunctionalTester $I): array
    {
        $new = $I->grabService(MatchingRun::class)->runIn($I->grabEntityFromRepository(City::class, ['name' => 'Ljubljana']), Side::Orbit) ?? [];

        return array_map(static fn (HiddenMatch $match): string => $match->getFirst()->getEmail()[0].'-'.$match->getSecond()->getEmail()[0], $new);
    }

    private function onlyMatch(FunctionalTester $I): HiddenMatch
    {
        $matches = $I->grabEntitiesFromRepository(HiddenMatch::class);
        $I->assertCount(1, $matches);

        return $matches[0];
    }

    private function setGoal(FunctionalTester $I, User $user, Goal $goal): void
    {
        $I->grabEntityFromRepository(SearchCriteria::class, ['user' => $user->getId()])->setGoal($goal);
    }

    private function flush(FunctionalTester $I): void
    {
        $I->grabService(EntityManagerInterface::class)->flush();
    }
}
