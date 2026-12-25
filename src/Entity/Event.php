<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\EventStatus;
use App\Enum\Side;
use App\Repository\EventRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Something to go to. Admins enter the times as the clock in the event's city shows them (localStart, localEnd);
 * startsAt and endsAt are the same moments in UTC, for comparing.
 */
#[ORM\Entity(repositoryClass: EventRepository::class)]
#[ORM\Index(fields: ['status', 'startsAt'])]
class Event
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Enter a title.')]
    #[Assert\Length(max: 100)]
    private string $title = '';

    /** Plain text. */
    #[ORM\Column(length: 2000)]
    #[Assert\NotBlank(message: 'Enter a description.')]
    #[Assert\Length(max: 2000)]
    private string $description = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'Choose a venue.')]
    private ?Venue $venue = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: false)]
    #[Assert\NotNull(message: 'Enter the start.')]
    private ?\DateTimeImmutable $localStart = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: false)]
    #[Assert\NotNull(message: 'Enter the end.')]
    private ?\DateTimeImmutable $localEnd = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: false)]
    private ?\DateTimeImmutable $startsAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: false)]
    private ?\DateTimeImmutable $endsAt = null;

    /** Null: for both sides. */
    #[ORM\Column(length: 10, nullable: true)]
    private ?Side $side = null;

    /** @var Collection<int, Interest> */
    #[ORM\ManyToMany(targetEntity: Interest::class)]
    private Collection $interests;

    /** The organiser's page. SynCura sells no tickets. */
    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    #[Assert\Url(message: 'Enter an address that starts with https://', protocols: ['https'], requireTld: true)]
    private ?string $ticketUrl = null;

    #[ORM\Column(length: 20)]
    private EventStatus $status = EventStatus::Draft;

    /** When everybody who was going was asked whom they met. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $askedAt = null;

    /** Made by the local demo data (App\Dev). Never true in production. */
    #[ORM\Column]
    private bool $demo = false;

    public function __construct()
    {
        $this->interests = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->title;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(?string $title): void
    {
        $this->title = trim((string) $title);
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = trim((string) $description);
    }

    public function getVenue(): ?Venue
    {
        return $this->venue;
    }

    public function setVenue(?Venue $venue): void
    {
        $this->venue = $venue;
        $this->calculateTimes();
    }

    public function getCity(): ?City
    {
        return $this->venue?->getCity();
    }

    public function getLocalStart(): ?\DateTimeImmutable
    {
        return $this->localStart;
    }

    public function setLocalStart(?\DateTimeImmutable $localStart): void
    {
        $this->localStart = $localStart;
        $this->calculateTimes();
    }

    public function getLocalEnd(): ?\DateTimeImmutable
    {
        return $this->localEnd;
    }

    public function setLocalEnd(?\DateTimeImmutable $localEnd): void
    {
        $this->localEnd = $localEnd;
        $this->calculateTimes();
    }

    public function getStartsAt(): ?\DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function getEndsAt(): ?\DateTimeImmutable
    {
        return $this->endsAt;
    }

    /** "Did you meet someone?" comes the day after the event at 10:00 in its city and stays open for 7 days. */
    public function getQuestionFrom(): ?\DateTimeImmutable
    {
        return $this->endsAt?->setTimezone(new \DateTimeZone($this->getCity()?->getTimezone() ?? 'UTC'))->modify('+1 day 10:00')->setTimezone(new \DateTimeZone('UTC'));
    }

    public function getQuestionUntil(): ?\DateTimeImmutable
    {
        return $this->getQuestionFrom()?->modify('+7 days');
    }

    public function setAskedAt(\DateTimeImmutable $askedAt): void
    {
        $this->askedAt = $askedAt;
    }

    public function hasStarted(\DateTimeImmutable $now): bool
    {
        return $this->startsAt <= $now;
    }

    public function overlaps(self $other): bool
    {
        return $this->startsAt < $other->endsAt && $other->startsAt < $this->endsAt;
    }

    public function getSide(): ?Side
    {
        return $this->side;
    }

    public function setSide(?Side $side): void
    {
        $this->side = $side;
    }

    public function isFor(Side $side): bool
    {
        return null === $this->side || $side === $this->side;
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

    public function getTicketUrl(): ?string
    {
        return $this->ticketUrl;
    }

    public function setTicketUrl(?string $ticketUrl): void
    {
        $this->ticketUrl = $ticketUrl;
    }

    public function getStatus(): EventStatus
    {
        return $this->status;
    }

    /** Only through App\Event\EventManager. */
    public function setStatus(EventStatus $status): void
    {
        $this->status = $status;
    }

    public function isDraft(): bool
    {
        return EventStatus::Draft === $this->status;
    }

    public function isPublished(): bool
    {
        return EventStatus::Published === $this->status;
    }

    public function isCancelled(): bool
    {
        return EventStatus::Cancelled === $this->status;
    }

    public function isDemo(): bool
    {
        return $this->demo;
    }

    public function setDemo(bool $demo): void
    {
        $this->demo = $demo;
    }

    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        if ($this->venue && !$this->venue->isPublic()) {
            $context->buildViolation('Choose a public place. People who don’t know each other meet here.')->atPath('venue')->addViolation();
        }
        if ($this->localStart && $this->localEnd && $this->localEnd <= $this->localStart) {
            $context->buildViolation('The end has to be after the start.')->atPath('localEnd')->addViolation();
        }
    }

    private function calculateTimes(): void
    {
        $timezone = $this->getCity()?->getTimezone();
        if (!$timezone) {
            return;
        }
        $toUtc = static fn (?\DateTimeImmutable $local): ?\DateTimeImmutable => $local
            ? (new \DateTimeImmutable($local->format('Y-m-d H:i:s'), new \DateTimeZone($timezone)))->setTimezone(new \DateTimeZone('UTC'))
            : null;
        $this->startsAt = $toUtc($this->localStart);
        $this->endsAt = $toUtc($this->localEnd);
    }
}
