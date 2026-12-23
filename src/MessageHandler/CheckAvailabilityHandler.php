<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Availability\AvailabilityCheck;
use App\Message\CheckAvailability;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class CheckAvailabilityHandler
{
    public function __construct(private AvailabilityCheck $check)
    {
    }

    public function __invoke(CheckAvailability $message): void
    {
        ($this->check)();
    }
}
