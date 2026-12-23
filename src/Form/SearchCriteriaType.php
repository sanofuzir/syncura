<?php

declare(strict_types=1);

namespace App\Form;

use App\Age\AgeRule;
use App\Entity\SearchCriteria;
use App\Enum\Answer;
use App\Enum\Gender;
use App\Enum\Goal;
use App\Enum\Side;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<SearchCriteria> */
final class SearchCriteriaType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $side = $options['side'];
        $ages = ['min' => AgeRule::MINIMUM, 'max' => SearchCriteria::MAX_AGE];
        $builder
            ->add('minAge', IntegerType::class, ['label' => 'Age from', 'attr' => $ages])
            ->add('maxAge', IntegerType::class, ['label' => 'Age to', 'attr' => $ages]);
        if (Side::Soulmate === $side) {
            $builder->add('genders', EnumType::class, [
                'label' => 'I’m looking for',
                'class' => Gender::class,
                'choice_label' => static fn (Gender $gender): string => $gender->label(),
                'multiple' => true,
                'expanded' => true,
            ]);
        }
        $builder->add('goal', EnumType::class, [
            'label' => 'My main goal',
            'class' => Goal::class,
            'choices' => Goal::for($side),
            'choice_label' => static fn (Goal $goal): string => $goal->label(),
            'expanded' => true,
        ]);

        $preferences = $builder->create('preferences', FormType::class, ['label' => false, 'required' => false, 'error_bubbling' => false]);
        for ($i = 0; $i < SearchCriteria::MAX_PREFERENCES; ++$i) {
            $preferences->add((string) $i, PreferenceType::class, ['side' => $side]);
        }
        $builder->add($preferences);

        $about = $builder->create('about', FormType::class, ['label' => false, 'required' => false]);
        if (Side::Soulmate === $side) {
            foreach (['smoking' => 'Smoking', 'children' => 'Children', 'pets' => 'Pets'] as $question => $label) {
                $about->add($question, ChoiceType::class, ['label' => $label, 'choices' => $this->answers($question), 'required' => false, 'placeholder' => 'Rather not say']);
            }
        } else {
            $about->add('time', ChoiceType::class, ['label' => 'When do you usually have time?', 'choices' => $this->answers('time'), 'required' => false, 'multiple' => true, 'expanded' => true]);
        }
        $builder->add($about);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SearchCriteria::class]);
        $resolver->setRequired('side')->setAllowedTypes('side', Side::class);
    }

    /** @return array<string, string> */
    private function answers(string $question): array
    {
        $choices = [];
        foreach (Answer::forQuestion($question) as $answer) {
            $choices[$answer->label()] = $answer->value;
        }

        return $choices;
    }
}
