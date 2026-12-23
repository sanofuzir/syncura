<?php

declare(strict_types=1);

namespace App\Message;

use Symfony\Component\Messenger\Attribute\AsMessage;

/** Email everybody who waits for this city. */
#[AsMessage('async')]
final readonly class CityOpened
{
    public function __construct(public int $cityId)
    {
    }
}
