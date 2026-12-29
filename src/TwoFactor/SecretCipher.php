<?php

declare(strict_types=1);

namespace App\TwoFactor;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Encrypts the secret shared with the authenticator app, with a key made from APP_SECRET. */
final readonly class SecretCipher
{
    private string $key;

    public function __construct(#[Autowire('%kernel.secret%')] #[\SensitiveParameter] string $secret)
    {
        $this->key = hash_hkdf('sha256', $secret, \SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'two-factor-secret');
    }

    public function encrypt(#[\SensitiveParameter] string $text): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce.sodium_crypto_secretbox($text, $nonce, $this->key));
    }

    /** Null when it was encrypted with another APP_SECRET. */
    public function decrypt(string $encrypted): ?string
    {
        $data = (string) base64_decode($encrypted, true);
        if (\strlen($data) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $text = sodium_crypto_secretbox_open(substr($data, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($data, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key);

        return false === $text ? null : $text;
    }
}
