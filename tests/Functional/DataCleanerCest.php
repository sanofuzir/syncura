<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Account\AccountDeleter;
use App\Entity\AdminLog;
use App\Entity\Attempt;
use App\Entity\BlockedEmail;
use App\Entity\ChallengeSuggestion;
use App\Entity\Consent;
use App\Entity\EventAnswer;
use App\Entity\HiddenMatch;
use App\Entity\Notification;
use App\Entity\PastPair;
use App\Entity\Report;
use App\Entity\ResetPasswordRequest;
use App\Entity\User;
use App\Entity\UserSide;
use App\Enum\AdminAction;
use App\Enum\ChallengeStage;
use App\Enum\ConsentType;
use App\Enum\Kept;
use App\Enum\MatchEnd;
use App\Enum\NotificationType;
use App\Enum\ReportReason;
use App\Enum\ReportStatus;
use App\Enum\Side;
use App\Matching\MatchEnder;
use App\Matching\MatchingRun;
use App\Retention\DataCleaner;
use App\Suggestion\AttemptManager;
use App\Tests\Support\FunctionalTester;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Doctrine\ORM\EntityManagerInterface;

final class DataCleanerCest
{
    private const START = '2030-01-10 10:00:00';

    #[DataProvider('kept')]
    public function justBeforeAndJustAfterTheLimit(FunctionalTester $I, Example $example): void
    {
        $kept = Kept::from($example[0]);
        $now = $I->haveTime(self::START);
        $entity = $this->haveOld($I, $kept, $now);
        $I->grabService(EntityManagerInterface::class)->flush();
        $cleaner = $I->grabService(DataCleaner::class);

        $I->haveTime(self::START.' +'.$kept->time().' -1 second');
        $I->assertSame(0, $cleaner->count()[$kept->value]);
        $I->assertSame(0, $cleaner->clean()[$kept->value]);
        $I->assertCount(1, $this->findAll($I, $entity));

        $I->haveTime(self::START.' +'.$kept->time().' +1 second');
        $I->assertSame(1, $cleaner->count()[$kept->value]);
        $I->assertStringContainsString('Would be deleted', $I->runSymfonyConsoleCommand('app:data:clean', ['--dry-run' => true]));
        $I->assertCount(1, $this->findAll($I, $entity)); // the dry run only counts
        $I->assertSame(1, $cleaner->clean()[$kept->value]);
        $I->assertCount(0, $this->findAll($I, $entity));
    }

    /** @return iterable<array{string}> */
    private function kept(): iterable
    {
        foreach (Kept::cases() as $kept) {
            yield $kept->value => [$kept->value];
        }
    }

    public function anOldPairIsNeverMatchedAgain(FunctionalTester $I): void
    {
        $I->haveTime(self::START);
        $match = $I->haveMatch(Side::Orbit);
        $I->haveEvent(start: '2030-01-15 19:00');
        $I->grabService(AttemptManager::class)->plan($match);
        $I->assertCount(1, $this->findAll($I, Attempt::class));
        $city = $match->getCity();
        $I->grabService(MatchEnder::class)->end($match, MatchEnd::TooOld);

        $I->haveTime('2031-01-11 10:00');
        array_map(static fn (User $user) => $I->haveVerification($user), $match->getUsers()); // the first one is over
        $I->grabService(DataCleaner::class)->clean();
        $I->assertCount(0, $this->findAll($I, HiddenMatch::class));
        $I->assertCount(0, $this->findAll($I, Attempt::class));
        $I->assertCount(1, $this->findAll($I, PastPair::class));
        foreach ($I->grabEntitiesFromRepository(UserSide::class) as $side) {
            $side->setAvailable(true, new \DateTimeImmutable('2031-01-11 09:00'));
        }
        $em = $I->grabService(EntityManagerInterface::class);
        $em->flush();
        $I->assertSame([], $I->grabService(MatchingRun::class)->runIn($city, Side::Orbit));

        // Without the remembered pair they would be matched, so the check above means something.
        $em->remove($I->grabEntityFromRepository(PastPair::class));
        $em->flush();
        $I->assertCount(1, $I->grabService(MatchingRun::class)->runIn($city, Side::Orbit) ?? []);
    }

    public function whatIsStillNeededStays(FunctionalTester $I): void
    {
        $now = $I->haveTime(self::START);
        $I->haveUser('confirmed@example.com');
        $I->haveUser('admin@example.com', ['ROLE_ADMIN'], emailVerified: false);
        $match = $I->haveMatch();
        $match->confirm($now);
        $report = new Report($match->getFirst(), ReportReason::Scam, null, $now);
        $I->haveInRepository($report);
        $I->haveConsent($match->getFirst(), ConsentType::Terms);

        $I->haveTime('2040-01-10 10:00');
        $I->grabService(DataCleaner::class)->clean();
        $I->assertCount(4, $this->findAll($I, User::class));
        $I->assertCount(1, $this->findAll($I, HiddenMatch::class)); // confirmed: both know
        $I->assertCount(1, $this->findAll($I, Report::class)); // open
        $I->assertNotEmpty($this->findAll($I, Consent::class)); // the account exists
    }

    public function anUnconfirmedAccountGoesWithoutAnEmail(FunctionalTester $I): void
    {
        $I->haveTime(self::START);
        $I->haveUser('typo@example.com', emailVerified: false);
        $I->haveTime('2030-01-18');
        $I->grabService(DataCleaner::class)->clean();
        $I->dontSeeInRepository(User::class, ['email' => 'typo@example.com']);
        $I->assertSame([], $I->grabQueuedEmails('typo@example.com'));
    }

    public function closingAReportStartsItsTime(FunctionalTester $I): void
    {
        $I->haveTime(self::START);
        $I->amLoggedInAsAdmin();
        $report = new Report(null, ReportReason::Scam, null, new \DateTimeImmutable('2029-01-01'));
        $I->haveInRepository($report);
        $page = '/admin/report/'.$report->getId().'/edit';
        foreach ([[ReportStatus::Closed, '2030-01-10 10:00'], [ReportStatus::Open, null]] as [$status, $expected]) {
            $I->amOnPage($page);
            $I->selectOption('Report[status]', $status->label());
            $I->click('Save changes');
            $I->assertSame($expected, $I->grabEntityFromRepository(Report::class, ['id' => $report->getId()])->getClosedAt()?->format('Y-m-d H:i'));
        }
    }

    /** @return class-string what has to be gone after the clean-up; there is exactly one */
    private function haveOld(FunctionalTester $I, Kept $kept, \DateTimeImmutable $now): string
    {
        if (Kept::UnconfirmedAccounts === $kept) {
            $I->haveUser(emailVerified: false);

            return User::class;
        }
        if (Kept::EndedMatches === $kept) {
            $I->grabService(MatchEnder::class)->end($I->haveMatch(), MatchEnd::NoLongerFits);

            return HiddenMatch::class;
        }
        if (Kept::ClosedReports === $kept) {
            $report = new Report(null, ReportReason::Scam, 'Text', $now->modify('-1 year'));
            $report->setStatus(ReportStatus::Closed);
            $report->updateClosedAt($now);
            $I->haveInRepository($report);

            return Report::class;
        }
        $user = $I->haveUser();
        if (Kept::ConsentsWithoutAccount === $kept) {
            foreach ($I->grabEntitiesFromRepository(Consent::class) as $consent) {
                $I->grabService(EntityManagerInterface::class)->remove($consent);
            }
            $I->haveInRepository(new Consent($user, ConsentType::Terms, '1', $now->modify('-3 years')));
            $I->grabService(AccountDeleter::class)->delete($user);

            return Consent::class;
        }
        if (\in_array($kept, [Kept::EventAnswers, Kept::Notifications, Kept::Challenges], true)) {
            $event = $I->haveEvent(start: '2030-01-10 07:00');
            $event->setLocalEnd(new \DateTimeImmutable('2030-01-10 11:00')); // 10:00 UTC
            $record = match ($kept) {
                Kept::EventAnswers => new EventAnswer($user, $event, true, $now->modify('-1 day')),
                Kept::Challenges => new ChallengeSuggestion($user, $I->haveChallenge('Smile.', ChallengeStage::BeforeEvent), $event, null, $now),
                Kept::Notifications => new Notification($user, NotificationType::Suggestion, $event, $now),
            };
        } else {
            $record = match ($kept) {
                Kept::ResetRequests => new ResetPasswordRequest($user, $now, str_repeat('a', 20), 'hash'),
                Kept::AdminLog => new AdminLog($user, null, AdminAction::cases()[0], $now),
                Kept::BlockedEmails => new BlockedEmail(str_repeat('a', 64), $now->modify('+'.$kept->time())),
            };
        }
        $I->haveInRepository($record);

        return $record::class;
    }

    /**
     * @param class-string $entity
     *
     * @return list<object>
     */
    private function findAll(FunctionalTester $I, string $entity): array
    {
        return $I->grabService(EntityManagerInterface::class)->getRepository($entity)->findAll();
    }
}
