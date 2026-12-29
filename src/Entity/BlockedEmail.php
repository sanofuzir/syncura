<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BlockedEmailRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Of a deleted account that an admin had blocked, so the person can't simply register again. Only a keyed hash, never
 * the address (App\Account\BlockedEmails).
 */
#[ORM\Entity(repositoryClass: BlockedEmailRepository::class)]
class BlockedEmail
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 64, unique: true)]
        private string $hash,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $until,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getHash(): string
    {
        return $this->hash;
    }

    public function getUntil(): \DateTimeImmutable
    {
        return $this->until;
    }

    public function extend(\DateTimeImmutable $until): void
    {
        $this->until = $until;
    }
}
