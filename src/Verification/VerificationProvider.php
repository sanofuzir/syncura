<?php

declare(strict_types=1);

namespace App\Verification;

/**
 * Checks who somebody is and that they are 18+. SynCura never does this itself. The names follow verita-php, which
 * will be behind it (build step 29). Results come back through VerificationManager::finish().
 */
interface VerificationProvider
{
    /**
     * Starts a check and returns the address where the user does it.
     *
     * @throws VerificationUnavailable
     */
    public function createVerification(string $reference): string;
}
