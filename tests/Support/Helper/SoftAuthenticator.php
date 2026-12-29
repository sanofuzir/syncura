<?php

declare(strict_types=1);

namespace App\Tests\Support\Helper;

use CBOR\ByteStringObject;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject;
use CBOR\TextStringObject;
use CBOR\UnsignedIntegerObject;

/** A device with one passkey, as the browser would answer for it. Signs with a real key. */
final class SoftAuthenticator
{
    private readonly \OpenSSLAsymmetricKey $key;
    private readonly string $id;
    private string $userHandle = '';
    private int $counter = 0;

    public function __construct(public string $origin = 'http://localhost', public bool $personChecked = true)
    {
        $this->key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => \OPENSSL_KEYTYPE_EC]) ?: throw new \RuntimeException('No key.');
        $this->id = random_bytes(32);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    public function create(array $options): array
    {
        $this->userHandle = self::decode($options['user']['id']);
        $ec = openssl_pkey_get_details($this->key)['ec'];
        $publicKey = MapObject::create()
            ->add(UnsignedIntegerObject::create(1), UnsignedIntegerObject::create(2)) // EC
            ->add(UnsignedIntegerObject::create(3), NegativeIntegerObject::create(-7)) // ES256
            ->add(NegativeIntegerObject::create(-1), UnsignedIntegerObject::create(1)) // P-256
            ->add(NegativeIntegerObject::create(-2), ByteStringObject::create(str_pad($ec['x'], 32, "\0", \STR_PAD_LEFT)))
            ->add(NegativeIntegerObject::create(-3), ByteStringObject::create(str_pad($ec['y'], 32, "\0", \STR_PAD_LEFT)));
        $data = $this->data($options['rp']['id'], 0x40).str_repeat("\0", 16).pack('n', 32).$this->id.$publicKey;

        return $this->answer([
            'clientDataJSON' => self::encode($this->clientData('webauthn.create', $options)),
            'attestationObject' => self::encode((string) MapObject::create()
                ->add(TextStringObject::create('fmt'), TextStringObject::create('none'))
                ->add(TextStringObject::create('attStmt'), MapObject::create())
                ->add(TextStringObject::create('authData'), ByteStringObject::create($data))),
            'transports' => ['internal'],
        ]);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    public function get(array $options): array
    {
        $clientData = $this->clientData('webauthn.get', $options);
        $data = $this->data($options['rpId']);
        openssl_sign($data.hash('sha256', $clientData, true), $signature, $this->key, \OPENSSL_ALGO_SHA256);

        return $this->answer([
            'clientDataJSON' => self::encode($clientData),
            'authenticatorData' => self::encode($data),
            'signature' => self::encode($signature),
            'userHandle' => self::encode($this->userHandle),
        ]);
    }

    private function data(string $domain, int $flags = 0): string
    {
        return hash('sha256', $domain, true).\chr($flags | 0x01 | ($this->personChecked ? 0x04 : 0)).pack('N', ++$this->counter);
    }

    /** @param array<string, mixed> $options */
    private function clientData(string $type, array $options): string
    {
        return json_encode(['type' => $type, 'challenge' => $options['challenge'], 'origin' => $this->origin, 'crossOrigin' => false], \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $response
     *
     * @return array<string, mixed>
     */
    private function answer(array $response): array
    {
        return ['id' => self::encode($this->id), 'rawId' => self::encode($this->id), 'type' => 'public-key', 'clientExtensionResults' => [], 'response' => $response];
    }

    private static function encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function decode(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/'), true);
    }
}
