<?php

declare(strict_types=1);

namespace App\Message;

use Symfony\Component\Messenger\Attribute\AsMessage;

/** Check everybody who is available for a match. */
#[AsMessage('async')]
final readonly class CheckAvailability
{
}
