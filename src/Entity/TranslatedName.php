<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** The name (of a challenge: the text) in other languages than English, from the admin area. */
trait TranslatedName
{
    /** @var array<string, string> by language code */
    #[ORM\Column(type: Types::JSON)]
    private array $translations = [];

    public function getNameIn(string $locale): string
    {
        return $this->translations[$locale] ?? $this->getName();
    }

    /** @return array<string, string> */
    public function getTranslations(): array
    {
        return $this->translations;
    }

    /** @param array<string, string|null> $translations */
    public function setTranslations(array $translations): void
    {
        $this->translations = array_filter(array_map(static fn (?string $name): string => trim((string) $name), $translations), static fn (string $name): bool => '' !== $name);
    }
}
