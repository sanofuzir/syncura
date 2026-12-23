<?php

declare(strict_types=1);

namespace App\Verification;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/** Used in production until Verita is connected: nobody can be verified. */
#[AsAlias(VerificationProvider::class, when: 'prod')]
final class NoVerificationProvider implements VerificationProvider
{
    public function createVerification(string $reference): string
    {
        throw new VerificationUnavailable('No verification provider is connected yet.');
    }
}
