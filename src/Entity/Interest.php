<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\InterestRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** One of the fixed list of interests, managed in admin. The first ones come from a migration. */
#[ORM\Entity(repositoryClass: InterestRepository::class)]
#[UniqueEntity('name', message: 'This interest is already in the list.')]
class Interest
{
    use TranslatedName;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        /** English; pages translate it. */
        #[ORM\Column(length: 50, unique: true)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 50)]
        private string $name = '',
        /** Users can't choose an inactive interest any more. */
        #[ORM\Column]
        private bool $active = true,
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

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }
}
