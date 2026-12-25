<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\VenueRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** A place where events happen. Only public places can be used (App\Entity\Event checks it). */
#[ORM\Entity(repositoryClass: VenueRepository::class)]
class Venue
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Enter a name.')]
    #[Assert\Length(max: 100)]
    private string $name = '';

    #[ORM\Column(length: 200)]
    #[Assert\NotBlank(message: 'Enter an address.')]
    #[Assert\Length(max: 200)]
    private string $address = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'Choose a city.')]
    private ?City $city = null;

    /** Anybody can walk in, with other people around: a café, a museum, a park. Never a home. */
    #[ORM\Column]
    private bool $public = false;

    public function __toString(): string
    {
        return $this->name.($this->city ? ', '.$this->city : '');
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(?string $name): void
    {
        $this->name = trim((string) $name);
    }

    public function getAddress(): string
    {
        return $this->address;
    }

    public function setAddress(?string $address): void
    {
        $this->address = trim((string) $address);
    }

    public function getCity(): ?City
    {
        return $this->city;
    }

    public function setCity(?City $city): void
    {
        $this->city = $city;
    }

    public function isPublic(): bool
    {
        return $this->public;
    }

    public function setPublic(bool $public): void
    {
        $this->public = $public;
    }
}
