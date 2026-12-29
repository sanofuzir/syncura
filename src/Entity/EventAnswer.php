<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\EventAnswerRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Going or not going. Nobody else ever sees it, not even as a number. One exception, decided on 2026-12-25: a person who
 * is going is told that their match for the event has fallen through, never who it was or why.
 */
#[ORM\Entity(repositoryClass: EventAnswerRepository::class)]
#[ORM\UniqueConstraint(fields: ['user', 'event'])]
#[ORM\UniqueConstraint(fields: ['event', 'code'])]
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

    /** To swap in person (App\Meeting\CodeGenerator). Stays the same when the answer changes. */
    #[ORM\Column(length: 6, nullable: true)]
    private ?string $code = null;

    /** @var list<string> codes of people the user would like to see again; may be wrong, nobody is told */
    #[ORM\Column]
    private array $metCodes = [];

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

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(string $code): void
    {
        $this->code = $code;
    }

    /** @return list<string> */
    public function getMetCodes(): array
    {
        return $this->metCodes;
    }

    /** @param list<string> $codes */
    public function setMetCodes(array $codes): void
    {
        $this->metCodes = $codes;
    }

    /** Whether this person entered the other one's code. */
    public function hasMet(self $other): bool
    {
        return $this->going && $other->going && null !== $other->code && \in_array($other->code, $this->metCodes, true);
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
