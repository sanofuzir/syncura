<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\User;
use App\Log\PersonalDataRemover;
use Codeception\Attribute\DataProvider;
use Codeception\Test\Unit;
use Monolog\Level;
use Monolog\LogRecord;

final class PersonalDataRemoverTest extends Unit
{
    #[DataProvider('texts')]
    public function testTexts(string $text, string $clean): void
    {
        $this->assertSame($clean, PersonalDataRemover::clean($text));
    }

    /** @return iterable<array{string, string}> */
    public static function texts(): iterable
    {
        yield ['User ana.novak+x@example.com not found', 'User [email] not found'];
        yield ["Duplicate entry 'ana@example.com' for key 'user.UNIQ_IDENTIFIER_EMAIL'", "Duplicate entry '…' for key 'user.UNIQ_IDENTIFIER_EMAIL'"];
        yield ['Value "Ana" is wrong for "App\Entity\Profile::$bio"', 'Value "…" is wrong for "App\Entity\Profile::$bio"'];
        yield ['The bio “I love hiking. Call me” is long', 'The bio “…” is long'];
        yield ['Born 1990-05-15 and 2008-01-02', 'Born [date] and [date]'];
        yield ['Run of 2026-12-25 took 3 s', 'Run of 2026-12-25 took 3 s'];
        yield ['/reset-password/aB3dE6gH9jK2mN5pQ8rS1tU4', '/reset-password/[token]'];
        yield ['/met/0123456789abcdef0123456789abcdef/report', '/met/[token]/report'];
        yield ['https://localhost/verify-email?id=7&signature=abc', 'https://localhost/verify-email?…'];
        yield ['An exception in src/Matching/MatchingRun.php:54, user 17', 'An exception in src/Matching/MatchingRun.php:54, user 17'];
        yield ["Šárka's profile isn't complete", "Šárka's profile isn't complete"];
    }

    public function testContext(): void
    {
        $user = new User('ana@example.com', new \DateTimeImmutable('1990-05-15'), new \DateTimeImmutable('2026-12-25'));
        $exception = new \RuntimeException('Ana is "Ana Novak"', 5, new \LogicException('Inner ana@example.com'));
        $record = (new PersonalDataRemover())(new LogRecord(new \DateTimeImmutable(), 'app', Level::Error, 'Failed for ana@example.com', [
            'user' => $user, 'user_id' => 17, 'user_identifier' => 'Ana', 'exception' => $exception, 'params' => ['Ana'], 'deep' => ['request_uri' => '/x?q=Ana', 'displayName' => 'Ana'],
        ], ['url' => '/verify?token=1']));

        $this->assertSame('Failed for [email]', $record->message);
        $this->assertSame(User::class, $record->context['user']);
        $this->assertSame(17, $record->context['user_id']);
        $this->assertSame('…', $record->context['user_identifier']);
        $this->assertSame('…', $record->context['params']);
        $this->assertSame(['request_uri' => '/x?…', 'displayName' => '…'], $record->context['deep']);
        $this->assertSame(\RuntimeException::class, $record->context['exception']['class']);
        $this->assertSame('Ana is "…"', $record->context['exception']['message']); // only what is in quotes can be found
        $this->assertSame('Inner [email]', $record->context['exception']['previous']['message']);
        $this->assertStringContainsString(__FILE__, $record->context['exception']['file']);
        $this->assertStringNotContainsString('ana@', json_encode($record->toArray(), \JSON_THROW_ON_ERROR));
    }
}
