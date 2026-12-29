<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Availability\Availability;
use App\Entity\City;
use App\Entity\Event;
use App\Entity\EventAnswer;
use App\Entity\HiddenMatch;
use App\Entity\Report;
use App\Entity\User;
use App\Entity\UserBlock;
use App\Enum\MatchEnd;
use App\Enum\ReportReason;
use App\Enum\ReportStatus;
use App\Enum\Side;
use App\Event\EventAnswers;
use App\Matching\MatchingRun;
use App\Suggestion\AttemptManager;
use App\Tests\Support\FunctionalTester;

final class SafetyCest
{
    private const THANKS = 'Thank you, we’ll look into it.';

    public function reportFromAnEvent(FunctionalTester $I): void
    {
        [$a, $b, $event] = $this->haveTwoGoing($I);
        $I->amLoggedInAs($a);
        $I->amOnPage('/events/'.$event->getId());
        $I->click('Report a problem');
        $I->submitForm('main form', []);
        $I->see('Please choose a reason.');
        $pages = [];
        foreach (['WRONG1', $this->code($I, $b, $event)] as $code) {
            $I->amOnPage('/events/'.$event->getId().'/report');
            $I->submitForm('main form', ['report[reason]' => 'harassment', 'report[text]' => 'Followed me home.', 'report[code]' => $code]);
            $I->see(self::THANKS);
            $pages[] = $I->grabTextFrom('main');
        }
        $I->assertSame($pages[0], $pages[1], 'nothing says whether the code was right');
        [$unknown, $known] = $I->grabEntitiesFromRepository(Report::class);
        $I->assertNull($unknown->getReported());
        $I->assertSame('WRONG1', $unknown->getCode());
        $I->assertSame($b->getId(), $known->getReported()->getId());
        $I->assertSame([ReportReason::Harassment, ReportStatus::Open], [$known->getReason(), $known->getStatus()]);
        $I->assertFalse($this->user($I, $b)->isMatchingPaused());
        $I->dontSeeInRepository(UserBlock::class);
        $I->assertSame([], $I->grabQueuedEmails('b@example.com'));
    }

    public function anUnsafePersonIsPausedAtOnce(FunctionalTester $I): void
    {
        [$a, $b, $event] = $this->haveTwoGoing($I);
        $other = $I->haveAvailableUser(Side::Orbit, 'c@example.com');
        $match = new HiddenMatch($b, $other, Side::Orbit, $event->getCity(), 80, new \DateTimeImmutable());
        $I->haveInRepository($match);
        $id = $match->getId();
        $I->grabService(Availability::class)->switchOn($b, Side::Orbit);
        $code = $this->code($I, $b, $event);
        $I->amLoggedInAs($a);
        $I->amOnPage('/events/'.$event->getId().'/report');
        $I->submitForm('main form', ['report[reason]' => 'under_18', 'report[code]' => $code, 'report[block]' => true]);
        $I->see(self::THANKS);
        $b = $this->user($I, $b);
        $I->assertTrue($b->isMatchingPaused());
        $I->assertSame(MatchEnd::Unavailable, $I->grabEntityFromRepository(HiddenMatch::class, ['id' => $id])->getEndReason());
        $I->seeInRepository(UserBlock::class, ['blocked' => $b->getId()]);
        $I->assertSame([], $I->grabQueuedEmails('b@example.com'));
        $I->amLoggedInAs($b);
        $I->amOnPage('/orbit');
        $I->see('Matching is paused for you at the moment.');
        $I->dontSee('report');
        $I->assertSame([], $this->run($I));
    }

    public function matchingRunRespectsABlock(FunctionalTester $I): void
    {
        [$a, $b, $event] = $this->haveTwoGoing($I);
        foreach ([$a, $b] as $user) {
            $I->grabService(Availability::class)->switchOn($user, Side::Orbit);
        }
        $pages = [];
        $I->amLoggedInAs($a);
        foreach (['WRONG1', $this->code($I, $b, $event)] as $code) {
            $I->amOnPage('/events/'.$event->getId().'/block');
            $I->submitForm('main form', ['block_by_code[code]' => $code]);
            $pages[] = $I->grabTextFrom('main');
        }
        $I->assertSame($pages[0], $pages[1]);
        $I->assertCount(1, $I->grabEntitiesFromRepository(UserBlock::class));
        $I->assertSame([], $this->run($I));
        $I->haveAvailableUser(Side::Orbit, 'c@example.com');
        $I->assertSame(['a-c'], $this->run($I));
    }

    public function blockEndsAHiddenMatchQuietlyAndKeepsThemApart(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        [$a, $b] = $match->getUsers();
        $event = $I->haveEvent('First', '+5 days 10:00');
        $manager = $I->grabService(AttemptManager::class);
        $manager->plan($match);
        $manager->sendDue(all: true);
        foreach ([$a, $b] as $user) {
            $I->grabService(EventAnswers::class)->answer($user, $event, true);
        }
        $id = $match->getId();
        $I->amLoggedInAs($a);
        $I->amOnPage('/events/'.$event->getId().'/block');
        $I->submitForm('main form', ['block_by_code[code]' => $this->code($I, $b, $event)]);
        $I->assertSame(MatchEnd::Blocked, $I->grabEntityFromRepository(HiddenMatch::class, ['id' => $id])->getEndReason());

        // Each has somebody new: they don't get the same event.
        $c = $I->haveAvailableUser(Side::Orbit, 'c@example.com');
        $d = $I->haveAvailableUser(Side::Orbit, 'd@example.com');
        $I->haveEvent('Second', '+9 days 10:00');
        $city = $I->grabEntityFromRepository(City::class, ['name' => 'Ljubljana']);
        $manager = $I->grabService(AttemptManager::class);
        $titles = [];
        foreach ([[$a, $c], [$b, $d]] as [$one, $other]) {
            $new = new HiddenMatch($this->user($I, $one), $other, Side::Orbit, $city, 80, new \DateTimeImmutable());
            $I->haveInRepository($new);
            $titles[] = $manager->plan($new)?->getEvent()->getTitle();
        }
        $I->assertSame(['Second', null], $titles);
    }

    public function confirmedMatchCanBeReportedAndBlocked(FunctionalTester $I): void
    {
        $match = $I->haveMatch();
        $match->confirm(new \DateTimeImmutable());
        $I->flushToDatabase();
        [$a, $b] = $match->getUsers();
        $reference = $match->getReference();
        $I->amLoggedInAs($I->haveReadyUser(Side::Orbit, 'stranger@example.com'));
        foreach (['report', 'block'] as $page) {
            $I->amOnPage("/met/$reference/$page");
            $I->seeResponseCodeIs(404);
        }
        $I->amLoggedInAs($a);
        $I->amOnPage('/met');
        $I->click('Report a problem', '[data-person]');
        $I->dontSeeElement('[name="report[code]"]');
        $I->submitForm('main form', ['report[reason]' => 'scam', 'report[text]' => 'Asked for money.']);
        $I->see(self::THANKS);
        $I->assertSame($b->getId(), $I->grabEntitiesFromRepository(Report::class)[0]->getReported()->getId());
        $I->click('Block', '[data-person]');
        $I->submitForm('main form', []);
        $I->dontSeeElement('[data-person]');
        $I->assertSame([], $I->grabQueuedEmails('b@example.com'));
        $I->amLoggedInAs($b);
        $I->amOnPage('/met');
        $I->seeElement('[data-person]'); // isn't told
    }

    public function tenFormsADay(FunctionalTester $I): void
    {
        [$a, , $event] = $this->haveTwoGoing($I);
        $I->amLoggedInAs($a);
        for ($i = 0; $i <= 10; ++$i) {
            $I->amOnPage('/events/'.$event->getId().'/block');
            $I->submitForm('main form', ['block_by_code[code]' => 'WRONG1']);
        }
        $I->see('That was a lot of messages for one day.');
    }

    public function adminHandlesAReport(FunctionalTester $I): void
    {
        $user = $I->haveAvailableUser(Side::Orbit, 'reported@example.com');
        $report = new Report($I->haveUser('reporter@example.com'), ReportReason::Scam, 'Asked for money.', new \DateTimeImmutable(), null, $user);
        $I->haveInRepository($report);
        [$id, $userId] = [$report->getId(), $user->getId()];
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/report');
        $I->see('reported@example.com');
        $I->see('Scam or asked for money');
        $I->dontSeeElement('.action-delete');
        $I->amOnPage("/admin/report/$id");
        $I->see('Asked for money.');
        $I->amOnPage("/admin/report/$id/edit");
        $I->submitForm('#edit-Report-form', ['Report[status]' => '1', 'Report[note]' => 'Wrote to both.']);
        $I->assertSame(ReportStatus::InReview, $I->grabEntityFromRepository(Report::class, ['id' => $id])->getStatus());

        $I->amOnPage("/admin/user/$userId/pause-matching");
        $I->submitForm('#admin-action', ['block_user[reason]' => 'Report 1']);
        $user = $I->grabEntityFromRepository(User::class, ['id' => $userId]);
        $I->assertFalse($I->grabService(Availability::class)->isAvailable($user, Side::Orbit));
        $I->amOnPage("/admin/user/$userId/resume-matching");
        $I->submitForm('#admin-action', []);
        $user = $I->grabEntityFromRepository(User::class, ['id' => $userId]);
        $I->assertTrue($I->grabService(Availability::class)->isAvailable($user, Side::Orbit), 'as before');
        $I->assertSame([], $I->grabQueuedEmails('reported@example.com'));
    }

    public function aReportWithoutAPersonSaysSo(FunctionalTester $I): void
    {
        $report = new Report(null, ReportReason::Scam, 'Somebody with a red hat.', new \DateTimeImmutable());
        $I->haveInRepository($report);
        $I->amLoggedInAsAdmin();
        foreach (['/admin/report' => 'table', '/admin/report/'.$report->getId() => '#main'] as $page => $place) {
            $I->amOnPage($page);
            $I->see('Not known', $place);
        }
        $I->amOnPage('/admin/report');
        $I->dontSee('Null', 'table');
    }

    public function safetyTips(FunctionalTester $I): void
    {
        $I->amOnPage('/');
        $I->click('Safety', 'footer');
        $I->see('In an emergency call 112.');
    }

    /** @return array{User, User, Event} */
    private function haveTwoGoing(FunctionalTester $I): array
    {
        $a = $I->haveReadyUser(Side::Orbit, 'a@example.com');
        $b = $I->haveReadyUser(Side::Orbit, 'b@example.com');
        $event = $I->haveEvent();
        foreach ([$a, $b] as $user) {
            $I->grabService(EventAnswers::class)->answer($user, $event, true);
        }

        return [$a, $b, $event];
    }

    /** @return list<string> the new matches as "a-b" */
    private function run(FunctionalTester $I): array
    {
        $new = $I->grabService(MatchingRun::class)->runIn($I->grabEntityFromRepository(City::class, ['name' => 'Ljubljana']), Side::Orbit) ?? [];

        return array_map(static fn (HiddenMatch $match): string => $match->getFirst()->getEmail()[0].'-'.$match->getSecond()->getEmail()[0], $new);
    }

    private function code(FunctionalTester $I, User $user, Event $event): string
    {
        return (string) $I->grabEntityFromRepository(EventAnswer::class, ['user' => $user->getId(), 'event' => $event->getId()])->getCode();
    }

    private function user(FunctionalTester $I, User $user): User
    {
        return $I->grabEntityFromRepository(User::class, ['id' => $user->getId()]);
    }
}
