<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PasskeyRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Webauthn\CredentialRecord;
use Webauthn\TrustPath\EmptyTrustPath;

/** Lets a user log in with a fingerprint, face or PIN of their device. Holds only the public key. */
#[ORM\Entity(repositoryClass: PasskeyRepository::class)]
class Passkey
{
    /** For one user. */
    public const MAX = 10;
    public const MAX_NAME = 50;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Of the credential id, which can be too long for an index. */
    #[ORM\Column(length: 64, unique: true)]
    private string $hash;

    /** Base64, as all binary values here. */
    #[ORM\Column(type: Types::TEXT)]
    private string $credentialId;

    #[ORM\Column(type: Types::TEXT)]
    private string $publicKey;

    /** Random name of the user on their devices; the same for all their passkeys. Says nothing about them. */
    #[ORM\Column(length: 64)]
    private string $userHandle;

    /** @var list<string> */
    #[ORM\Column]
    private array $transports;

    #[ORM\Column(length: 36)]
    private string $aaguid;

    #[ORM\Column(options: ['unsigned' => true])]
    private int $counter = 0;

    #[ORM\Column(nullable: true)]
    private ?bool $backupEligible = null;

    #[ORM\Column(nullable: true)]
    private ?bool $backupStatus = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(length: self::MAX_NAME)]
        private string $name,
        CredentialRecord $record,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $createdAt,
    ) {
        $this->hash = self::hash($record->publicKeyCredentialId);
        $this->credentialId = base64_encode($record->publicKeyCredentialId);
        $this->publicKey = base64_encode($record->credentialPublicKey);
        $this->userHandle = base64_encode($record->userHandle);
        $this->transports = array_values($record->transports);
        $this->aaguid = $record->aaguid->toRfc4122();
        $this->update($record);
    }

    public static function hash(string $credentialId): string
    {
        return hash('sha256', $credentialId);
    }

    public function used(CredentialRecord $record, \DateTimeImmutable $now): void
    {
        $this->update($record);
        $this->lastUsedAt = $now;
    }

    public function toRecord(): CredentialRecord
    {
        return CredentialRecord::create(
            (string) base64_decode($this->credentialId, true), 'public-key', $this->transports, 'none', EmptyTrustPath::create(),
            Uuid::fromString($this->aaguid), (string) base64_decode($this->publicKey, true), $this->getUserHandle(), $this->counter,
            backupEligible: $this->backupEligible, backupStatus: $this->backupStatus, uvInitialized: true,
        );
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getUserHandle(): string
    {
        return (string) base64_decode($this->userHandle, true);
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    private function update(CredentialRecord $record): void
    {
        $this->counter = $record->counter;
        $this->backupEligible = $record->backupEligible;
        $this->backupStatus = $record->backupStatus;
    }
}
