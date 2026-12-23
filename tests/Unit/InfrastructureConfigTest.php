<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Tests\Support\UnitTester;
use Codeception\Test\Unit;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\TransportInterface;

/**
 * The committed defaults (.env) and the Messenger transports.
 */
final class InfrastructureConfigTest extends Unit
{
    protected UnitTester $tester;

    public function testDefaultDatabaseIsMysqlWithPlaceholderCredentials(): void
    {
        $url = parse_url($this->envDefaults()['DATABASE_URL']);

        $this->assertSame('mysql', $url['scheme']);
        $this->assertSame('/syncura', $url['path']);
        $this->assertSame('app', $url['user']);
        $this->assertSame('!ChangeMe!', $url['pass']);
        $this->assertStringContainsString('serverVersion=8.4', $url['query']);
    }

    public function testDefaultQueueIsBeanstalkd(): void
    {
        $this->assertSame(
            'beanstalkd://127.0.0.1:11300?tube_name=syncura',
            $this->envDefaults()['MESSENGER_TRANSPORT_DSN'],
        );
    }

    public function testAsyncTransportUsesTheDatabaseInTests(): void
    {
        /** @var TransportInterface $transport */
        $transport = $this->tester->grabService('messenger.transport.async');
        $this->assertInstanceOf(DoctrineTransport::class, $transport);

        $message = new \stdClass();
        $message->id = bin2hex(random_bytes(8));
        $transport->send(new Envelope($message));

        $received = [...$transport->get()];
        foreach ($received as $envelope) {
            $transport->ack($envelope); // leaves the queue empty for the next run
        }

        $this->assertCount(1, $received);
        $this->assertSame($message->id, $received[0]->getMessage()->id);
    }

    public function testFailedMessagesAreKeptInTheDatabase(): void
    {
        $this->assertInstanceOf(
            DoctrineTransport::class,
            $this->tester->grabService('messenger.transport.failed'),
        );
    }

    /** @return array<string, string> */
    private function envDefaults(): array
    {
        $path = codecept_root_dir('.env');

        return (new Dotenv())->parse((string) file_get_contents($path), $path);
    }
}
