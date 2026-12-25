<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\EventAnswerRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Going or not going. Nobody else ever sees it, not even as a number. */
#[ORM\Entity(repositoryClass: EventAnswerRepository::class)]
#[ORM\UniqueConstraint(fields: ['user', 'event'])]
class EventAnswer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private bool $going = false;

    /** When this answer was given; saying the same again doesn't change it. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $answeredAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $remindedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Event $event,
        bool $going,
        \DateTimeImmutable $now,
    ) {
        $this->answer($going, $now);
    }

    public function answer(bool $going, \DateTimeImmutable $now): void
    {
        if ($this->going !== $going || !isset($this->answeredAt)) {
            $this->going = $going;
            $this->answeredAt = $now;
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getEvent(): Event
    {
        return $this->event;
    }

    public function isGoing(): bool
    {
        return $this->going;
    }

    public function getAnsweredAt(): \DateTimeImmutable
    {
        return $this->answeredAt;
    }

    /** Null: remind again, because the event moved. */
    public function setRemindedAt(?\DateTimeImmutable $remindedAt): void
    {
        $this->remindedAt = $remindedAt;
    }

    public function getRemindedAt(): ?\DateTimeImmutable
    {
        return $this->remindedAt;
    }
}
