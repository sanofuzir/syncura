<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\City;
use App\Entity\Interest;
use App\Entity\Profile;
use App\Enum\Gender;
use App\Profile\SpokenLanguages;
use App\Repository\CityRepository;
use App\Repository\InterestRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Intl\Languages;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @extends AbstractType<Profile> */
final class ProfileType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator, private readonly InterestRepository $interests)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $locale = $this->translator->getLocale();
        $builder
            ->add('displayName', TextType::class, ['label' => 'Display name', 'attr' => ['maxlength' => 30, 'autocomplete' => 'nickname']])
            ->add('city', EntityType::class, [
                'class' => City::class,
                'query_builder' => static fn (CityRepository $cities) => $cities->createQueryBuilder('c')->orderBy('c.name'),
                'choice_label' => fn (City $city): string => $city->isOpen() ? $city->getNameIn($locale) : $this->translator->trans('{city} (not open yet)', ['{city}' => $city->getNameIn($locale)]),
                'choice_translation_domain' => false,
                'placeholder' => 'Choose a city',
            ]);
        if ($options['ask_gender']) {
            $builder->add('gender', EnumType::class, [
                'class' => Gender::class,
                'choice_label' => static fn (Gender $gender): string => $gender->label(),
                'placeholder' => 'Choose',
                'help' => 'Only for matching in Soulmate.',
                'constraints' => [new Assert\NotNull(message: 'Please choose your gender.')],
            ]);
        }
        $names = Languages::getNames($locale);
        $builder
            ->add('languages', ChoiceType::class, [
                'label' => 'Languages you speak',
                'choices' => array_flip(array_intersect_key($names, array_flip(SpokenLanguages::codes()))),
                'choice_translation_domain' => false,
                'multiple' => true,
                'expanded' => true,
            ])
            ->add('interests', EntityType::class, [
                'label' => 'Interests (3 to 10)',
                'class' => Interest::class,
                'choices' => $this->interests->findActive($locale),
                'choice_label' => static fn (Interest $interest): string => $interest->getNameIn($locale),
                'choice_translation_domain' => false,
                'multiple' => true,
                'expanded' => true,
                'by_reference' => false,
            ])
            ->add('bio', TextareaType::class, [
                'label' => 'About you (optional)', 'required' => false, 'attr' => ['rows' => 4, 'maxlength' => 500],
                'help' => 'Only you see this. We don’t use it for matching.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Profile::class, 'ask_gender' => false])->setAllowedTypes('ask_gender', 'bool');
    }
}
