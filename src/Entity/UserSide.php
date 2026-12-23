<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Side;
use App\Repository\UserSideRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Whether a user uses a side, and since when. */
#[ORM\Entity(repositoryClass: UserSideRepository::class)]
#[ORM\UniqueConstraint(fields: ['user', 'side'])]
class UserSide
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private bool $enabled = false;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(length: 10)]
        private Side $side,
        /** When it was last switched on or off. */
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $changedAt,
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

    public function getSide(): Side
    {
        return $this->side;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getChangedAt(): \DateTimeImmutable
    {
        return $this->changedAt;
    }

    public function setEnabled(bool $enabled, \DateTimeImmutable $now): void
    {
        if ($enabled !== $this->enabled) {
            $this->enabled = $enabled;
            $this->changedAt = $now;
        }
    }
}
