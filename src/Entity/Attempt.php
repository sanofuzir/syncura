<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AttemptStatus;
use App\Repository\AttemptRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** One try to bring a hidden match together: one event, suggested to both at the same moment. As secret as the match. */
#[ORM\Entity(repositoryClass: AttemptRepository::class)]
#[ORM\Index(fields: ['status', 'sendAt'])]
class Attempt
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20)]
    private AttemptStatus $status = AttemptStatus::Planned;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $sentAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    /** The person who is going was told that the match isn't. From then on this suggestion is closed for both. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $fellThroughAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private HiddenMatch $match,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Event $event,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $sendAt,
    ) {
    }

    /** Without names: this text can end up in a log. */
    public function __toString(): string
    {
        return 'Attempt '.$this->id;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMatch(): HiddenMatch
    {
        return $this->match;
    }

    public function getEvent(): Event
    {
        return $this->event;
    }

    public function getSendAt(): \DateTimeImmutable
    {
        return $this->sendAt;
    }

    public function getSentAt(): ?\DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function getStatus(): AttemptStatus
    {
        return $this->status;
    }

    public function getStatusLabel(): string
    {
        return $this->status->label();
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getFellThroughAt(): ?\DateTimeImmutable
    {
        return $this->fellThroughAt;
    }

    /** Only through App\Suggestion\AttemptManager. */
    public function fallThrough(\DateTimeImmutable $now): void
    {
        $this->fellThroughAt = $now;
    }

    /** Whether it counts towards the limit of a match: it was sent, and the event wasn't cancelled. */
    public function counts(): bool
    {
        return null !== $this->sentAt && AttemptStatus::Cancelled !== $this->status;
    }

    /** Only through App\Suggestion\AttemptManager. */
    public function send(\DateTimeImmutable $now): void
    {
        $this->sentAt = $now;
        $this->status = AttemptStatus::Open;
    }

    /** Only through App\Suggestion\AttemptManager: somebody changed a no to a yes. */
    public function reopen(): void
    {
        $this->status = AttemptStatus::Open;
        $this->finishedAt = null;
    }

    /** Only through App\Suggestion\AttemptManager. */
    public function meet(): void
    {
        $this->status = AttemptStatus::Met;
    }

    /** Only through App\Suggestion\AttemptManager. */
    public function finish(AttemptStatus $status, \DateTimeImmutable $now): void
    {
        $this->status = $status;
        $this->finishedAt = $now;
    }
}
