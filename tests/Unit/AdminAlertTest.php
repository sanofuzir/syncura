<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\System\AdminAlert;
use App\System\ErrorAlertHandler;
use Codeception\Test\Unit;
use Monolog\Level;
use Monolog\Logger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class AdminAlertTest extends Unit
{
    /** @var list<RawMessage> */
    private array $sent = [];
    private bool $broken = false;
    private MockClock $clock;

    public function testTheSameProblemOncePerHour(): void
    {
        $alert = $this->alert();
        $alert->send('Job 12 failed');
        $alert->send('Job 13 failed'); // only the number is new
        $alert->send('Something else');
        $this->assertSame(['SynCura: Job 12 failed', 'SynCura: Something else'], $this->subjects());
        $this->clock->sleep(3500);
        $alert->send('Job 12 failed');
        $this->assertCount(2, $this->sent);
        $this->clock->sleep(200);
        $alert->send('Job 12 failed');
        $this->assertCount(3, $this->sent);
    }

    public function testOnlySeriousErrorsAndNoPersonalData(): void
    {
        $logger = new Logger('request', [new ErrorAlertHandler($this->alert())]);
        $logger->error('Only an error');
        $this->assertSame([], $this->subjects());
        for ($i = 0; $i < 3; ++$i) {
            $logger->critical('Uncaught', ['exception' => new \RuntimeException("Duplicate entry 'ana@example.com' for key")]);
        }
        $this->assertCount(1, $this->sent);
        $email = $this->sent[0];
        $this->assertInstanceOf(Email::class, $email);
        $this->assertStringContainsString('RuntimeException in AdminAlertTest.php', (string) $email->getSubject());
        $this->assertStringContainsString('Duplicate entry', (string) $email->getTextBody());
        $this->assertStringNotContainsString('ana', (string) $email->getTextBody());
        $this->assertSame(Level::Critical, (new ErrorAlertHandler($this->alert()))->getLevel());
    }

    public function testBrokenMailIsNotAnotherError(): void
    {
        $this->broken = true;
        $this->alert()->send('Problem');
        $this->assertSame([], $this->sent);
        $this->broken = false;
        $this->alert('')->send('Nobody to tell');
        $this->assertSame([], $this->sent);
    }

    private function alert(string $to = 'admin@example.com'): AdminAlert
    {
        $this->clock ??= new MockClock();
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willReturnCallback(function (RawMessage $message, ?Envelope $envelope = null): ?SentMessage {
            $this->broken ? throw new TransportException('no connection') : $this->sent[] = $message;

            return null;
        });

        return new AdminAlert($transport, new ArrayAdapter(), $this->clock, $to, 'noreply@example.com', 'SynCura');
    }

    /** @return list<string> */
    private function subjects(): array
    {
        return array_map(static fn (RawMessage $email): string => $email instanceof Email ? (string) $email->getSubject() : '', $this->sent);
    }
}
