<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\VerificationStatus;
use App\Repository\VerificationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One try to prove who the user is and that they are 18+. The provider (Verita) does the check: only the result and
 * a reference are stored, never documents or photos. Old tries stay as history.
 */
#[ORM\Entity(repositoryClass: VerificationRepository::class)]
class Verification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20)]
    private VerificationStatus $status = VerificationStatus::Pending;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validUntil = null;

    /** A rejected try no longer counts after an admin allowed another one. */
    #[ORM\Column]
    private bool $counts = true;

    /** @param string $reference our random name for this try at the provider; says nothing about the user */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(length: 40, unique: true)]
        private string $reference,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $startedAt,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    /** As stored. A verification past its date is still "verified" here: ask getStatusAt(). */
    public function getStatus(): VerificationStatus
    {
        return $this->status;
    }

    public function getStatusAt(\DateTimeImmutable $now): VerificationStatus
    {
        return VerificationStatus::Verified === $this->status && $this->validUntil <= $now ? VerificationStatus::Expired : $this->status;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getValidUntil(): ?\DateTimeImmutable
    {
        return $this->validUntil;
    }

    public function verify(\DateTimeImmutable $now, \DateTimeImmutable $validUntil): void
    {
        $this->status = VerificationStatus::Verified;
        $this->finishedAt = $now;
        $this->validUntil = $validUntil;
    }

    public function reject(\DateTimeImmutable $now): void
    {
        $this->status = VerificationStatus::Rejected;
        $this->finishedAt = $now;
    }

    public function expire(\DateTimeImmutable $now): void
    {
        $this->status = VerificationStatus::Expired;
        $this->finishedAt ??= $now;
        $this->validUntil = null === $this->validUntil ? null : min($this->validUntil, $now);
    }

    public function forgive(): void
    {
        $this->counts = false;
    }
}
