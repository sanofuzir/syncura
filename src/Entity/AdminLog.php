<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AdminAction;
use App\Repository\AdminLogRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** What an admin did to an account, and when. Never holds the changed data itself. */
#[ORM\Entity(repositoryClass: AdminLogRepository::class)]
class AdminLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        /** Null: the account is deleted. The record stays, without anything that points to the person. */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?User $user,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?User $admin,
        #[ORM\Column(length: 30)]
        private AdminAction $action,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $createdAt,
        #[ORM\Column(length: 500, nullable: true)]
        private ?string $reason = null,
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

    public function getAdmin(): ?User
    {
        return $this->admin;
    }

    public function getAction(): AdminAction
    {
        return $this->action;
    }

    public function getActionLabel(): string
    {
        return $this->action->label();
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }
}
