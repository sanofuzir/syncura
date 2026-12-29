<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ChallengeStage;
use App\Enum\ChallengeType;
use App\Enum\Side;
use App\Repository\ChallengeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A small task that helps people start talking. Its text must never say or suggest that there is a match: before and at an
 * event everybody who is going can get it.
 */
#[ORM\Entity(repositoryClass: ChallengeRepository::class)]
#[ORM\Index(fields: ['stage', 'difficulty'])]
class Challenge
{
    use TranslatedName;

    public const MAX_DIFFICULTY = 5;
    public const MAX_LENGTH = 200;
    public const TOO_LONG = 'Use up to {{ limit }} characters. This text has {{ value_length }}.';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** English; the other languages are in the translations. The column is longer, so an older text is never cut. */
    #[ORM\Column(length: 300)]
    #[Assert\NotBlank(message: 'Enter the text.')]
    #[Assert\Length(max: self::MAX_LENGTH, maxMessage: self::TOO_LONG)]
    private ?string $text = null;

    #[ORM\Column(length: 10)]
    private ChallengeType $type = ChallengeType::Truth;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\NotNull(message: 'Enter a number from 1 to 5.')]
    #[Assert\Range(notInRangeMessage: 'Enter a number from 1 to 5.', min: 1, max: self::MAX_DIFFICULTY)]
    private ?int $difficulty = 1;

    #[ORM\Column(type: Types::SMALLINT, enumType: ChallengeStage::class)]
    private ChallengeStage $stage = ChallengeStage::BeforeEvent;

    /** Null: both sides. */
    #[ORM\Column(length: 10, nullable: true)]
    private ?Side $side = null;

    /** Only active ones are suggested or sent. */
    #[ORM\Column]
    private bool $active = false;

    /** Which one of App\Challenge\FirstChallenges it was, so a second import knows it. Null: an admin added it. */
    #[ORM\Column(length: 30, unique: true, nullable: true)]
    private ?string $importKey = null;

    public function __toString(): string
    {
        return (string) $this->text;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getText(): ?string
    {
        return $this->text;
    }

    public function setText(?string $text): void
    {
        $this->text = $text;
    }

    /** For TranslatedName. */
    public function getName(): string
    {
        return (string) $this->text;
    }

    public function getType(): ChallengeType
    {
        return $this->type;
    }

    public function setType(ChallengeType $type): void
    {
        $this->type = $type;
    }

    public function getDifficulty(): ?int
    {
        return $this->difficulty;
    }

    public function setDifficulty(?int $difficulty): void
    {
        $this->difficulty = $difficulty;
    }

    public function getStage(): ChallengeStage
    {
        return $this->stage;
    }

    public function setStage(ChallengeStage $stage): void
    {
        $this->stage = $stage;
    }

    public function getSide(): ?Side
    {
        return $this->side;
    }

    public function setSide(?Side $side): void
    {
        $this->side = $side;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getImportKey(): ?string
    {
        return $this->importKey;
    }

    public function setImportKey(string $importKey): void
    {
        $this->importKey = $importKey;
    }
}
