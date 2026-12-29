<?php

declare(strict_types=1);

namespace App\EventListener;

use App\System\AdminAlert;
use App\System\FailedMessages;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

/** A message that failed for the last time and now waits in the "failed" queue. */
#[AsEventListener(priority: -200)] // after Messenger has decided about another try
final readonly class FailedMessageListener
{
    public function __construct(private AdminAlert $alert)
    {
    }

    public function __invoke(WorkerMessageFailedEvent $event): void
    {
        if (!$event->willRetry()) {
            $this->alert->send('A message failed: '.FailedMessages::name($event->getEnvelope()), FailedMessages::getCause($event->getThrowable())->getMessage());
        }
    }
}
