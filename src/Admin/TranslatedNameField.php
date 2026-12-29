<?php

declare(strict_types=1);

namespace App\Admin;

use App\Form\TranslatedNameType;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Field\FieldInterface;
use EasyCorp\Bundle\EasyAdminBundle\Field\FieldTrait;
use Symfony\Contracts\Translation\TranslatableInterface;

/** The names in the other languages (App\Entity\TranslatedName). */
final class TranslatedNameField implements FieldInterface
{
    use FieldTrait;

    public static function new(string $propertyName, TranslatableInterface|string|bool|null $label = null): self
    {
        return (new self())
            ->setProperty($propertyName)
            ->setLabel($label)
            ->setTemplateName('crud/field/text')
            ->setFormType(TranslatedNameType::class)
            ->setRequired(false)
            ->setSortable(false)
            ->formatValue(static fn (mixed $value): string => implode(', ', array_filter((array) $value)) ?: '–');
    }
}
