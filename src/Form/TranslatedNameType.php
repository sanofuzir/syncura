<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Challenge;
use App\Locale\Locales;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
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
            $builder->add($locale, $options['long'] ? TextareaType::class : TextType::class, [
                'label' => $name, 'required' => $options['long'],
                'constraints' => $options['long'] ? [new Assert\NotBlank(message: 'Enter the text.'), new Assert\Length(max: Challenge::MAX_LENGTH, maxMessage: Challenge::TOO_LONG)] : [new Assert\Length(max: 100)],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // A sentence that is needed in every language, not a name that can stay in English.
        $resolver->setDefault('long', false)->setAllowedTypes('long', 'bool');
    }
}
