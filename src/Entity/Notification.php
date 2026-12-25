<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Hint;
use App\Enum\NotificationType;
use App\Repository\NotificationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A message in the app. Holds nothing that points to a match or to another person, so it can't be shown by mistake
 * either. Deleted after 90 days (App\Notification\NotificationCleaner).
 */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Index(fields: ['user', 'readAt'])]
#[ORM\Index(fields: ['createdAt'])]
class Notification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(length: 20)]
        private NotificationType $type,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Event $event,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $createdAt,
        /** Only for a suggestion. */
        #[ORM\Column(length: 20, nullable: true)]
        private ?Hint $hint = null,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?Interest $interest = null,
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

    public function getType(): NotificationType
    {
        return $this->type;
    }

    public function getEvent(): Event
    {
        return $this->event;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** The interest can be gone from the list by now. */
    public function getHint(): ?Hint
    {
        return Hint::SharedInterest === $this->hint && !$this->interest ? Hint::GoodForYou : $this->hint;
    }

    public function getInterest(): ?Interest
    {
        return $this->interest;
    }

    public function isRead(): bool
    {
        return null !== $this->readAt;
    }
}
