<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MatchEnd;
use App\Enum\MatchStatus;
use App\Enum\Side;
use App\Repository\HiddenMatchRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Two people who fit each other on one side. They must never find out before both confirm it: nothing about a match may
 * appear on a page, in an address, an email or a log (only the id in the log). One record per pair and side.
 * An ended pair isn't tried again, also when only an App\Entity\PastPair is left of it.
 */
#[ORM\Entity(repositoryClass: HiddenMatchRepository::class)]
#[ORM\UniqueConstraint(fields: ['first', 'second', 'side'])]
#[ORM\Index(fields: ['side', 'status'])]
class HiddenMatch
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** The one with the lower id, so a pair has only one order. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $first;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $second;

    #[ORM\Column(length: 20)]
    private MatchStatus $status = MatchStatus::Found;

    #[ORM\Column(length: 20, nullable: true)]
    private ?MatchEnd $endReason = null;

    /** When it was confirmed or ended. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    /** Since when no event fits these two. Null: there is one, or it isn't time for one. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $noEventSince = null;

    /** For addresses, once it is confirmed: random, so it says nothing. */
    #[ORM\Column(length: 32, unique: true, nullable: true)]
    private ?string $reference = null;

    public function __construct(
        User $a,
        User $b,
        #[ORM\Column(length: 10)]
        private Side $side,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private City $city,
        /** 0 to 100, when it was found. */
        #[ORM\Column]
        private int $score,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $foundAt,
    ) {
        [$this->first, $this->second] = $a->getId() < $b->getId() ? [$a, $b] : [$b, $a];
    }

    /** Without the names: this text can end up in a log. */
    public function __toString(): string
    {
        return 'Match '.$this->id;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFirst(): User
    {
        return $this->first;
    }

    public function getSecond(): User
    {
        return $this->second;
    }

    /** @return array{User, User} */
    public function getUsers(): array
    {
        return [$this->first, $this->second];
    }

    public function getSide(): Side
    {
        return $this->side;
    }

    public function getSideLabel(): string
    {
        return $this->side->label();
    }

    public function getCity(): City
    {
        return $this->city;
    }

    public function getScore(): int
    {
        return $this->score;
    }

    public function getFoundAt(): \DateTimeImmutable
    {
        return $this->foundAt;
    }

    public function getStatus(): MatchStatus
    {
        return $this->status;
    }

    public function getStatusLabel(): string
    {
        return $this->status->label().($this->endReason ? ': '.lcfirst($this->endReason->label()) : '');
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    /** Only through App\Suggestion\AttemptManager, and only between the active ones. */
    public function setStatus(MatchStatus $status): void
    {
        if ($this->isActive()) {
            $this->status = $status;
        }
    }

    public function getNoEventSince(): ?\DateTimeImmutable
    {
        return $this->noEventSince;
    }

    public function setNoEventSince(?\DateTimeImmutable $since): void
    {
        $this->noEventSince = $since;
    }

    public function getEndReason(): ?MatchEnd
    {
        return $this->endReason;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function getOther(User $user): User
    {
        return $user === $this->first ? $this->second : $this->first;
    }

    /** Only through App\Meeting\MeetingManager. */
    public function confirm(\DateTimeImmutable $now): void
    {
        $this->status = MatchStatus::Confirmed;
        $this->reference = bin2hex(random_bytes(16));
        $this->closedAt = $now;
    }

    public function end(MatchEnd $reason, \DateTimeImmutable $now): void
    {
        if ($this->isActive()) {
            $this->status = MatchStatus::Ended;
            $this->endReason = $reason;
            $this->closedAt = $now;
        }
    }
}
