<?php

declare(strict_types=1);

namespace App\Form;

use App\Locale\Locales;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * For the admin area: one field for each other language.
 *
 * @extends AbstractType<array<string, string>>
 */
final class TranslatedNameType extends AbstractType
{
    public function __construct(private readonly Locales $locales)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach (array_intersect_key($this->locales->getNames(), array_flip($this->locales->getTranslated())) as $locale => $name) {
            $builder->add($locale, TextType::class, ['label' => $name, 'required' => false, 'constraints' => [new Assert\Length(max: 100)]]);
        }
    }
}
