<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Gender;
use App\Profile\SpokenLanguages;
use App\Repository\ProfileRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** What a user says about themselves. No other user ever sees it. Kept apart from the login data. */
#[ORM\Entity(repositoryClass: ProfileRepository::class)]
class Profile
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30)]
    #[Assert\NotBlank(message: 'Please enter a name.')]
    #[Assert\Length(min: 2, max: 30)]
    private string $displayName = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'Please choose a city.')]
    private ?City $city = null;

    /** The city isn't open and the user gets an email when it opens. */
    #[ORM\Column]
    private bool $waitingForCity = false;

    /** Sensitive: only with the consent, and deleted when it is withdrawn (App\Profile\DeleteSensitiveProfileData). */
    #[ORM\Column(length: 20, nullable: true)]
    private ?Gender $gender = null;

    /** @var list<string> ISO 639-1 */
    #[ORM\Column]
    #[Assert\Count(min: 1, minMessage: 'Please choose at least one language.')]
    #[Assert\Choice(callback: [SpokenLanguages::class, 'codes'], multiple: true)]
    private array $languages = [];

    /** Only for the user and later features, never for matching or hints. Plain text. */
    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $bio = null;

    /** @var Collection<int, Interest> */
    #[ORM\ManyToMany(targetEntity: Interest::class)]
    #[Assert\Count(min: 3, max: 10, minMessage: 'Please choose at least 3 interests.', maxMessage: 'Please choose at most 10 interests.')]
    private Collection $interests;

    public function __construct(
        #[ORM\OneToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
    ) {
        $this->interests = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function setDisplayName(?string $displayName): void
    {
        $this->displayName = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', (string) $displayName));
    }

    public function getCity(): ?City
    {
        return $this->city;
    }

    public function setCity(?City $city): void
    {
        $this->city = $city;
        $this->waitingForCity = null !== $city && !$city->isOpen();
    }

    public function isWaitingForCity(): bool
    {
        return $this->waitingForCity;
    }

    public function cityOpened(): void
    {
        $this->waitingForCity = false;
    }

    public function getGender(): ?Gender
    {
        return $this->gender;
    }

    public function setGender(?Gender $gender): void
    {
        $this->gender = $gender;
    }

    /** @return list<string> */
    public function getLanguages(): array
    {
        return $this->languages;
    }

    /** @param array<string> $languages */
    public function setLanguages(array $languages): void
    {
        $this->languages = array_values($languages);
    }

    public function getBio(): ?string
    {
        return $this->bio;
    }

    /** Removes HTML tags and invisible control characters. */
    public function setBio(?string $bio): void
    {
        $bio = str_replace(["\r\n", "\r"], "\n", (string) $bio);
        $bio = trim((string) preg_replace(['~</?[a-z][^>]*>~i', '/(?!\n)\p{Cc}/u'], '', $bio));
        $this->bio = '' === $bio ? null : $bio;
    }

    /** @return Collection<int, Interest> */
    public function getInterests(): Collection
    {
        return $this->interests;
    }

    public function addInterest(Interest $interest): void
    {
        if (!$this->interests->contains($interest)) {
            $this->interests->add($interest);
        }
    }

    public function removeInterest(Interest $interest): void
    {
        $this->interests->removeElement($interest);
    }
}
