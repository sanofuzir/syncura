<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use App\Enum\Theme;
use App\Locale\Locales;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<User> */
final class AppearanceType extends AbstractType
{
    public function __construct(private readonly Locales $locales)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('theme', EnumType::class, [
            'class' => Theme::class,
            'label' => 'Colours',
            'expanded' => true,
            'choice_label' => static fn (Theme $theme): string => $theme->label(),
        ])->add('locale', ChoiceType::class, [
            'label' => 'Language',
            'choices' => array_flip($this->locales->getNames()),
            'choice_translation_domain' => false,
            'placeholder' => 'Same as my browser',
            'help' => 'Also for the emails we send you. Without a choice they are in English.',
            'required' => false,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class]);
    }
}
