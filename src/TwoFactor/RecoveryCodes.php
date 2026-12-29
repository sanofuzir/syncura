<?php

declare(strict_types=1);

namespace App\TwoFactor;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Backup\BackupCodeManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** For a user without their phone. Each code works once; only keyed hashes are saved. */
final readonly class RecoveryCodes implements BackupCodeManagerInterface
{
    public const COUNT = 10;
    private const LENGTH = 10;
    /** Without letters and digits that look alike. */
    private const ALPHABET = 'ACDEFGHJKMNPQRTWXY34679';

    public function __construct(private EntityManagerInterface $entityManager, #[Autowire('%kernel.secret%')] #[\SensitiveParameter] private string $secret)
    {
    }

    /**
     * Replaces the old ones.
     *
     * @return list<string> to show once
     */
    public function renew(User $user): array
    {
        $codes = [];
        while (\count($codes) < self::COUNT) {
            $code = '';
            for ($i = 0; $i < self::LENGTH; ++$i) {
                $code .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
            }
            $codes[$code] = implode('-', str_split($code, 5));
        }
        $user->setRecoveryCodes(array_map($this->hash(...), array_values($codes)));
        $this->entityManager->flush();

        return array_values($codes);
    }

    public function isBackupCode(object $user, #[\SensitiveParameter] string $code): bool
    {
        return $user instanceof User && \in_array($this->hash($code), $user->getRecoveryCodes(), true);
    }

    public function invalidateBackupCode(object $user, #[\SensitiveParameter] string $code): void
    {
        if ($user instanceof User) {
            $user->setRecoveryCodes(array_values(array_diff($user->getRecoveryCodes(), [$this->hash($code)])));
            $this->entityManager->flush();
        }
    }

    /** "abcde fghjk" and "ABCDE-FGHJK" are the same code. */
    private function hash(string $code): string
    {
        return hash_hmac('sha256', 'recovery-code|'.preg_replace('/[^A-Z0-9]/', '', strtoupper($code)), $this->secret);
    }
}
