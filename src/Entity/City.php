<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CityRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** A city users can choose. Matching happens only in open cities (App\City\CityManager opens and closes them). */
#[ORM\Entity(repositoryClass: CityRepository::class)]
#[ORM\UniqueConstraint(fields: ['name', 'country'])]
#[UniqueEntity(fields: ['name', 'country'], message: 'This city is already in the list.')]
class City
{
    use TranslatedName;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private bool $open = false;

    public function __construct(
        #[ORM\Column(length: 100)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        private string $name = '',
        /** ISO 3166-1 alpha-2, e.g. SI. */
        #[ORM\Column(length: 2)]
        #[Assert\NotBlank(message: 'Choose a country.')]
        #[Assert\Country]
        private string $country = '',
        #[ORM\Column(length: 50)]
        #[Assert\NotBlank(message: 'Choose a time zone.')]
        #[Assert\Timezone]
        private string $timezone = '',
        /** Empty only in the form for a new city: 0 would be saved without anybody noticing. */
        #[ORM\Column(nullable: false)]
        #[Assert\NotNull(message: 'Enter the latitude.')]
        #[Assert\Range(min: -90, max: 90)]
        private ?float $latitude = null,
        #[ORM\Column(nullable: false)]
        #[Assert\NotNull(message: 'Enter the longitude.')]
        #[Assert\Range(min: -180, max: 180)]
        private ?float $longitude = null,
    ) {
    }

    public function __toString(): string
    {
        return $this->name;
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

    public function getCountry(): string
    {
        return $this->country;
    }

    public function setCountry(?string $country): void
    {
        $this->country = (string) $country;
    }

    public function getTimezone(): string
    {
        return $this->timezone;
    }

    public function setTimezone(?string $timezone): void
    {
        $this->timezone = (string) $timezone;
    }

    public function getLatitude(): ?float
    {
        return $this->latitude;
    }

    public function setLatitude(?float $latitude): void
    {
        $this->latitude = $latitude;
    }

    public function getLongitude(): ?float
    {
        return $this->longitude;
    }

    public function setLongitude(?float $longitude): void
    {
        $this->longitude = $longitude;
    }

    public function isOpen(): bool
    {
        return $this->open;
    }

    /** Only through App\City\CityManager. */
    public function setOpen(bool $open): void
    {
        $this->open = $open;
    }
}
