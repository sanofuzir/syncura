<?php

declare(strict_types=1);

namespace App\Availability;

use App\Entity\User;

/** Something changed (and is saved) that can decide whether the user may be available for a match. */
final readonly class AccountChanged
{
    public function __construct(public User $user)
    {
    }
}
