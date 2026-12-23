<?php

declare(strict_types=1);

namespace App\Consent;

use App\Entity\User;

/**
 * The user no longer allows sensitive data. Listeners must delete it and stop matching. They run before the
 * change is saved and in the same transaction, so all of it happens or nothing.
 */
final readonly class SensitiveConsentWithdrawn
{
    public function __construct(public User $user)
    {
    }
}
