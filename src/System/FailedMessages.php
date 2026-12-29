<?php

declare(strict_types=1);

namespace App\System;

use App\Log\PersonalDataRemover;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;

/** What waits in the "failed" queue, without what is in the messages: an email there has an address and a text. */
final readonly class FailedMessages
{
    public function __construct(
        #[Autowire(service: 'messenger.transport.failed')]
        private ListableReceiverInterface $transport,
    ) {
    }

    /** @return list<array{id: string, name: string, error: string, failedAt: \DateTimeInterface|null}> */
    public function findSome(int $limit = 50): array
    {
        $messages = [];
        foreach ($this->transport->all($limit) as $envelope) {
            $messages[] = [
                'id' => (string) $envelope->last(TransportMessageIdStamp::class)?->getId(),
                'name' => self::name($envelope),
                'error' => PersonalDataRemover::clean($envelope->last(ErrorDetailsStamp::class)?->getExceptionMessage() ?? ''),
                'failedAt' => $envelope->last(RedeliveryStamp::class)?->getRedeliveredAt(),
            ];
        }

        return $messages;
    }

    public static function name(Envelope $envelope): string
    {
        return new \ReflectionClass($envelope->getMessage())->getShortName();
    }

    /** Messenger's own exception quotes the message. */
    public static function getCause(\Throwable $exception): \Throwable
    {
        return $exception instanceof HandlerFailedException ? $exception->getPrevious() ?? $exception : $exception;
    }
}
