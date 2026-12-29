<?php

declare(strict_types=1);

namespace App\Entity;

use App\Age\AgeRule;
use App\Enum\Answer;
use App\Enum\Gender;
use App\Enum\Goal;
use App\Enum\Side;
use App\Repository\SearchCriteriaRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Who a user is looking for on one side, in three tiers:
 * - main: must fit (age and, for Soulmate, gender; same city and a common language always count too),
 * - goal: one choice,
 * - flexible: up to 5 preferences, each with up to 2 alternatives in order.
 */
#[ORM\Entity(repositoryClass: SearchCriteriaRepository::class)]
#[ORM\UniqueConstraint(fields: ['user', 'side'])]
class SearchCriteria
{
    public const MAX_AGE = 99;
    public const MAX_PREFERENCES = 5;
    /** The first choice and two alternatives. */
    public const MAX_OPTIONS = 3;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Sensitive, only for Soulmate. Deleted when the consent is withdrawn (App\Criteria\DeleteSensitiveCriteria).
     *
     * @var list<string> values of Gender
     */
    #[ORM\Column]
    private array $genders = [];

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\NotNull(message: 'Please choose your main goal.')]
    private ?Goal $goal = null;

    /** @var list<list<string>> each "interest:ID" or a value of Answer, the first choice first */
    #[ORM\Column]
    private array $preferences = [];

    /** @var array<string, string|list<string>> question => value(s) of Answer; no answer: "rather not say" */
    #[ORM\Column]
    private array $about = [];

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(length: 10)]
        private Side $side,
        #[ORM\Column]
        #[Assert\NotNull(message: 'Please enter an age.')]
        #[Assert\Range(notInRangeMessage: 'Please choose an age from {{ min }} to {{ max }}.', min: AgeRule::MINIMUM, max: self::MAX_AGE)]
        private ?int $minAge,
        #[ORM\Column]
        #[Assert\NotNull(message: 'Please enter an age.')]
        #[Assert\Range(notInRangeMessage: 'Please choose an age from {{ min }} to {{ max }}.', min: AgeRule::MINIMUM, max: self::MAX_AGE)]
        private ?int $maxAge,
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

    /** Whether matching has all it needs. Only withdrawing the consent can make saved criteria incomplete. */
    public function isComplete(): bool
    {
        return null !== $this->goal && (Side::Soulmate !== $this->side || [] !== $this->genders);
    }

    public function getMinAge(): ?int
    {
        return $this->minAge;
    }

    public function setMinAge(?int $minAge): void
    {
        $this->minAge = $minAge;
    }

    public function getMaxAge(): ?int
    {
        return $this->maxAge;
    }

    public function setMaxAge(?int $maxAge): void
    {
        $this->maxAge = $maxAge;
    }

    /** @return list<Gender> */
    public function getGenders(): array
    {
        return array_map(Gender::from(...), $this->genders);
    }

    /** @param array<Gender> $genders */
    public function setGenders(array $genders): void
    {
        $this->genders = array_values(array_map(static fn (Gender $gender): string => $gender->value, $genders));
    }

    public function getGoal(): ?Goal
    {
        return $this->goal;
    }

    public function setGoal(?Goal $goal): void
    {
        $this->goal = $goal;
    }

    /** @return list<list<string>> */
    public function getPreferences(): array
    {
        return $this->preferences;
    }

    /** @param array<array<string|null>|null> $preferences empty choices and empty rows are left out */
    public function setPreferences(array $preferences): void
    {
        $rows = array_map(static fn (?array $options): array => array_values(array_filter($options ?? [])), $preferences);
        $this->preferences = array_values(array_filter($rows));
    }

    /** @return array<string, string|list<string>> */
    public function getAbout(): array
    {
        return $this->about;
    }

    /** @param array<string, string|list<string>|null> $about */
    public function setAbout(array $about): void
    {
        $this->about = array_filter($about);
    }

    /** @return list<string> the user's own answers, as values of Answer */
    public function getAnswers(): array
    {
        return array_merge(...array_map(static fn (string|array $answer): array => (array) $answer, array_values($this->about)));
    }

    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        if (null !== $this->minAge && null !== $this->maxAge && $this->minAge > $this->maxAge) {
            $context->buildViolation('The highest age can’t be lower than the lowest.')->atPath('maxAge')->addViolation();
        }
        if (Side::Soulmate === $this->side && [] === $this->genders) {
            $context->buildViolation('Please choose at least one.')->atPath('genders')->addViolation();
        }
        $options = array_merge(...$this->preferences);
        if (\count($options) !== \count(array_unique($options))) {
            $context->buildViolation('Please choose each preference only once.')->atPath('preferences')->addViolation();
        }
    }
}
