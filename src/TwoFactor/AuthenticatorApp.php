<?php

declare(strict_types=1);

namespace App\TwoFactor;

use App\Entity\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Doctrine\ORM\EntityManagerInterface;
use ParagonIE\ConstantTime\Base32;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;

/** The second step of logging in: a code from an app such as Google Authenticator (TOTP). */
final readonly class AuthenticatorApp
{
    public function __construct(
        private TotpAuthenticatorInterface $totp,
        private SecretCipher $cipher,
        private RecoveryCodes $recoveryCodes,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /** @return string encrypted, as it is kept everywhere */
    public function createSecret(): string
    {
        return $this->cipher->encrypt(Base32::encodeUpperUnpadded(random_bytes(20)));
    }

    /** @return array{qr: string, key: string} the picture to scan (SVG) and the same key to type */
    public function describe(User $user, string $encrypted): array
    {
        $key = (string) $this->cipher->decrypt($encrypted);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd())))
            ->writeString($this->totp->getQRContent(new TotpAccount($user->getEmail(), $key)));

        return ['qr' => substr($svg, (int) strpos($svg, '<svg')), 'key' => implode(' ', str_split($key, 4))];
    }

    public function isValid(User $user, string $encrypted, #[\SensitiveParameter] string $code): bool
    {
        $key = $this->cipher->decrypt($encrypted);

        return null !== $key && $this->totp->checkCode(new TotpAccount($user->getEmail(), $key), $code);
    }

    /** @return list<string> recovery codes to show once */
    public function switchOn(User $user, string $encrypted): array
    {
        $user->setTwoFactorSecret($encrypted);

        return $this->recoveryCodes->renew($user);
    }

    public function switchOff(User $user): void
    {
        $user->setTwoFactorSecret(null);
        $user->setRecoveryCodes([]);
        $this->entityManager->flush();
    }
}
