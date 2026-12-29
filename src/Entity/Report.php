<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ReportReason;
use App\Enum\ReportStatus;
use App\Repository\ReportRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** A problem somebody told us about. Only for admins; the reporter never hears who it was about. */
#[ORM\Entity(repositoryClass: ReportRepository::class)]
#[ORM\Index(fields: ['status'])]
class Report
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20)]
    private ReportStatus $status = ReportStatus::Open;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    /** Of the admins. */
    #[ORM\Column(length: 2000, nullable: true)]
    #[Assert\Length(max: 2000)]
    private ?string $note = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?User $reporter,
        #[ORM\Column(length: 20)]
        private ReportReason $reason,
        #[ORM\Column(length: 2000, nullable: true)]
        private ?string $text,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $createdAt,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?Event $event = null,
        /** Null: nobody has the code that was entered, or there was none. */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?User $reported = null,
        /** As it was entered. */
        #[ORM\Column(length: 6, nullable: true)]
        private ?string $code = null,
    ) {
    }

    public function __toString(): string
    {
        return 'Report '.$this->id;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReporter(): ?User
    {
        return $this->reporter;
    }

    public function getReported(): ?User
    {
        return $this->reported;
    }

    public function getReason(): ReportReason
    {
        return $this->reason;
    }

    public function getReasonLabel(): string
    {
        return $this->reason->label();
    }

    public function getText(): ?string
    {
        return $this->text;
    }

    public function getEvent(): ?Event
    {
        return $this->event;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getStatus(): ReportStatus
    {
        return $this->status;
    }

    public function setStatus(ReportStatus $status): void
    {
        $this->status = $status;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    /** After a change of the status. */
    public function updateClosedAt(\DateTimeImmutable $now): void
    {
        $this->closedAt = ReportStatus::Closed === $this->status ? $this->closedAt ?? $now : null;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note;
    }
}
