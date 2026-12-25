<?php

declare(strict_types=1);

namespace App\Message;

use App\Enum\Side;
use Symfony\Component\Messenger\Attribute\AsMessage;

/** Look for matches in one city, on one side. */
#[AsMessage('async')]
final readonly class MatchPeople
{
    public function __construct(public int $cityId, public Side $side)
    {
    }
}
