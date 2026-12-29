<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ChallengeAnswer;
use App\Enum\ChallengeStage;
use App\Repository\ChallengeSuggestionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** A challenge one person got, and what they did with it. Nobody else sees it, admins neither. Never the same one twice. */
#[ORM\Entity(repositoryClass: ChallengeSuggestionRepository::class)]
#[ORM\UniqueConstraint(fields: ['user', 'challenge'])]
class ChallengeSuggestion
{
    public const MAX_SWAPS = 3;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** As it was then: an admin can change the challenge later. */
    #[ORM\Column(type: Types::SMALLINT, enumType: ChallengeStage::class)]
    private ChallengeStage $stage;

    /** Null: not answered yet. */
    #[ORM\Column(length: 10, nullable: true)]
    private ?ChallengeAnswer $answer = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $answeredAt = null;

    /** How often the person has already asked for another one in this place. */
    #[ORM\Column(type: Types::SMALLINT)]
    private int $swaps = 0;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Challenge $challenge,
        /** After a confirmed match: the event where they met. */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Event $event,
        /** Only a confirmed one, and only in the stage after it. */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'CASCADE')]
        private ?HiddenMatch $match,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $createdAt,
    ) {
        $this->stage = $challenge->getStage();
        if ((ChallengeStage::AfterMatch === $this->stage) !== (null !== $match)) {
            throw new \LogicException('Only a challenge after a confirmed match belongs to a match.');
        }
        if ($match && null === $match->getReference()) {
            throw new \LogicException('A challenge must never belong to a hidden match.');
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

    public function getChallenge(): Challenge
    {
        return $this->challenge;
    }

    public function getEvent(): Event
    {
        return $this->event;
    }

    public function getMatch(): ?HiddenMatch
    {
        return $this->match;
    }

    public function getStage(): ChallengeStage
    {
        return $this->stage;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getAnswer(): ?ChallengeAnswer
    {
        return $this->answer;
    }

    public function isOpen(): bool
    {
        return null === $this->answer;
    }

    public function getAnsweredAt(): ?\DateTimeImmutable
    {
        return $this->answeredAt;
    }

    /** The first answer stays. */
    public function answer(ChallengeAnswer $answer, \DateTimeImmutable $now): void
    {
        if ($this->isOpen()) {
            $this->answer = $answer;
            $this->answeredAt = $now;
        }
    }

    public function canSwap(): bool
    {
        return $this->isOpen() && $this->swaps < self::MAX_SWAPS;
    }

    /** Another challenge in the same place. */
    public function swap(Challenge $challenge, \DateTimeImmutable $now): self
    {
        $this->answer(ChallengeAnswer::Replaced, $now);
        $new = new self($this->user, $challenge, $this->event, $this->match, $now);
        $new->swaps = $this->swaps + 1;

        return $new;
    }
}
