<?php

declare(strict_types=1);

namespace App\TwoFactor;

use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use Scheb\TwoFactorBundle\Model\Totp\TwoFactorInterface;

/** What the TOTP library needs, with the decrypted key. Never saved. The numbers are the ones every app supports. */
final readonly class TotpAccount implements TwoFactorInterface
{
    public function __construct(private string $email, #[\SensitiveParameter] private string $key)
    {
    }

    public function isTotpAuthenticationEnabled(): bool
    {
        return true;
    }

    public function getTotpAuthenticationUsername(): string
    {
        return $this->email;
    }

    public function getTotpAuthenticationConfiguration(): TotpConfigurationInterface
    {
        return new TotpConfiguration($this->key, TotpConfiguration::ALGORITHM_SHA1, 30, 6);
    }
}
