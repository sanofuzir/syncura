<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Controller\HealthController;
use App\Enum\Job;
use App\Enum\Side;
use App\Matching\MatchingSchedule;
use App\Message\MatchPeople;
use App\MessageHandler\MatchPeopleHandler;
use App\Repository\JobRunRepository;
use App\Retention\DataCleaner;
use App\System\HealthCheck;
use App\System\JobWatch;
use App\Tests\Support\FunctionalTester;
use Codeception\Stub;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Mime\Email;

final class HealthCest
{
    public function _before(FunctionalTester $I): void
    {
        $I->grabService('cache.app')->clear();
    }

    public function healthy(FunctionalTester $I): void
    {
        $this->run($I, Job::Matching);
        $I->amOnPage('/health');
        $I->seeResponseCodeIs(200);
        $I->assertSame('ok', $I->grabPageSource());
        $I->assertStringContainsString('no-store', $I->grabHeader('Cache-Control'));
    }

    public function lateMatchingRun(FunctionalTester $I): void
    {
        $I->haveTime('2030-01-10 03:00');
        $I->amOnPage('/health'); // never finished
        $this->seeError($I);
        $this->run($I, Job::Matching);
        $I->haveTime('2030-01-11 04:59');
        $I->amOnPage('/health');
        $I->seeResponseCodeIs(200);
        // A new run that hasn't finished doesn't count.
        $I->grabService(JobRunRepository::class)->start(Job::Matching, 2);
        $I->haveTime('2030-01-11 05:01');
        $I->amOnPage('/health');
        $this->seeError($I);
    }

    public function databaseOrQueueIsDown(FunctionalTester $I): void
    {
        $this->run($I, Job::Matching);
        $up = ['Database' => true, 'Queue' => true, 'Matching' => true];
        $working = $I->grabService(Connection::class);
        $down = Stub::makeEmpty(Connection::class, ['fetchOne' => static fn () => throw new \RuntimeException('SQLSTATE: no connection')]);
        $queue = Stub::makeEmpty(MessageCountAwareInterface::class, ['getMessageCount' => 3]);
        $brokenQueue = Stub::makeEmpty(MessageCountAwareInterface::class, ['getMessageCount' => static fn () => throw new \RuntimeException('no connection')]);
        foreach ([[$working, $queue, []], [$down, $queue, ['Database' => false]], [$working, $brokenQueue, ['Queue' => false]]] as [$connection, $transport, $wrong]) {
            $health = new HealthCheck($connection, $transport, $I->grabService(JobRunRepository::class), $I->grabService('clock'));
            $I->assertSame([...$up, ...$wrong], $health->run());
            $response = (new HealthController())($health);
            $I->assertSame([] === $wrong ? 200 : 503, $response->getStatusCode());
            $I->assertSame([] === $wrong ? 'ok' : 'error', $response->getContent());
        }
    }

    public function nightlyMatchingIsFinishedWithItsLastPart(FunctionalTester $I): void
    {
        $I->haveCity();
        $I->grabService(MatchingSchedule::class)();
        $messages = array_filter(array_map(static fn (Envelope $envelope): object => $envelope->getMessage(), iterator_to_array($I->grabService('messenger.transport.async')->all(), false)), static fn (object $message): bool => $message instanceof MatchPeople);
        $I->assertCount(2, $messages);
        foreach ($messages as $message) {
            $I->assertNull($I->grabService(JobRunRepository::class)->findLastFinish(Job::Matching));
            $I->grabService(MatchPeopleHandler::class)($message);
        }
        $I->assertNotNull($I->grabService(JobRunRepository::class)->findLastFinish(Job::Matching));
        $I->grabService(DataCleaner::class)();
        $I->assertNotNull($I->grabService(JobRunRepository::class)->findLastFinish(Job::Cleaning));
    }

    public function adminHearsAboutMissedRunsOncePerHour(FunctionalTester $I): void
    {
        $watch = $I->grabService(JobWatch::class);
        $I->haveTime('2030-01-10 03:00');
        $this->run($I, Job::Matching);
        $this->run($I, Job::Cleaning);
        $watch();
        $I->assertSame([], $this->alerts($I));
        $I->haveTime('2030-01-11 03:00');
        $I->grabService(JobRunRepository::class)->start(Job::Matching, 2);
        $this->run($I, Job::Cleaning);
        $I->haveTime('2030-01-11 05:15');
        $watch();
        $watch();
        $I->assertSame(['SynCura: Matching didn’t finish.'], $this->alerts($I));
        $I->haveTime('2030-01-12 05:15');
        $watch();
        $I->assertSame(['SynCura: Matching didn’t finish.', 'SynCura: Matching didn’t finish.', 'SynCura: Clean-up of old data is late.'], $this->alerts($I));
    }

    public function adminHearsAboutFailedMessages(FunctionalTester $I): void
    {
        $envelope = new Envelope(new MatchPeople(1, Side::Orbit, 1), [new RedeliveryStamp(3)]);
        $error = new HandlerFailedException($envelope, [new \RuntimeException('Mailbox ana@example.com is full')]);
        $retry = new WorkerMessageFailedEvent($envelope, 'async', $error);
        $retry->setForRetry();
        $events = $I->grabService(EventDispatcherInterface::class);
        $events->dispatch($retry);
        $I->assertSame([], $this->alerts($I));
        // Three times, one email.
        foreach (range(1, 3) as $i) {
            $events->dispatch(new WorkerMessageFailedEvent($envelope, 'async', $error));
        }
        $I->assertSame(['SynCura: A message failed: MatchPeople'], $this->alerts($I));

        $I->grabService('messenger.transport.failed')->send($envelope->with(ErrorDetailsStamp::create($error)));
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin');
        $I->click('System');
        $I->see('Not OK', '#checks');
        $I->see('MatchPeople', '#failed');
        $I->see('is full', '#failed');
        $I->dontSeeInSource('ana@example.com');
    }

    public function onlyAdminsSeeTheDetails(FunctionalTester $I): void
    {
        $I->amLoggedInAsUser();
        $I->amOnPage('/admin/system');
        $I->seeResponseCodeIs(403);
    }

    private function run(FunctionalTester $I, Job $job): void
    {
        $runs = $I->grabService(JobRunRepository::class);
        $runs->finishPart($runs->start($job));
        $I->grabService(EntityManagerInterface::class)->clear();
    }

    private function seeError(FunctionalTester $I): void
    {
        $I->seeResponseCodeIs(503);
        $I->assertSame('error', $I->grabPageSource());
    }

    /** @return list<string> subjects of the emails that were sent directly, not through the queue */
    private function alerts(FunctionalTester $I): array
    {
        return array_values(array_map(static function (MessageEvent $event) use ($I): string {
            $email = $event->getMessage();
            $I->assertInstanceOf(Email::class, $email);
            $I->assertStringNotContainsString('ana@example.com', (string) $email->getTextBody());

            return (string) $email->getSubject();
        }, array_filter($I->grabService('mailer.message_logger_listener')->getEvents()->getEvents(), static fn (MessageEvent $event): bool => !$event->isQueued())));
    }
}
