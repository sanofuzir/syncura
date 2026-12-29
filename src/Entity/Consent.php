<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ConsentType;
use App\Repository\ConsentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Proof that a user accepted a text. Records are never changed except for the withdrawal date.
 */
#[ORM\Entity(repositoryClass: ConsentRepository::class)]
class Consent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $withdrawnAt = null;

    public function __construct(
        /** Null: the account is deleted. The record stays, without anything that points to the person. */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?User $user,
        #[ORM\Column(length: 30)]
        private ConsentType $type,
        #[ORM\Column(length: 30)]
        private string $version,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $givenAt,
        /** The language the text was shown in. */
        #[ORM\Column(length: 5, options: ['default' => 'en'])]
        private string $locale = 'en',
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function getType(): ConsentType
    {
        return $this->type;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getGivenAt(): \DateTimeImmutable
    {
        return $this->givenAt;
    }

    public function getWithdrawnAt(): ?\DateTimeImmutable
    {
        return $this->withdrawnAt;
    }

    public function withdraw(\DateTimeImmutable $at): void
    {
        $this->withdrawnAt ??= $at;
    }
}
