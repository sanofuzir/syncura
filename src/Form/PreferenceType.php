<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\SearchCriteria;
use App\Enum\Answer;
use App\Enum\Side;
use App\Repository\InterestRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One flexible preference: the first choice and its alternatives.
 *
 * @extends AbstractType<list<string>>
 */
final class PreferenceType extends AbstractType
{
    private const LABELS = ['First choice', 'Or else', 'Or else'];

    public function __construct(private readonly InterestRepository $interests)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $choices = ['Interests' => [], 'More' => []];
        foreach ($this->interests->findActive() as $interest) {
            $choices['Interests'][$interest->getName()] = 'interest:'.$interest->getId();
        }
        foreach (Answer::for($options['side']) as $answer) {
            $choices['More'][$answer->preferenceLabel()] = $answer->value;
        }
        for ($i = 0; $i < SearchCriteria::MAX_OPTIONS; ++$i) {
            $builder->add((string) $i, ChoiceType::class, ['label' => self::LABELS[$i], 'choices' => $choices, 'required' => false, 'placeholder' => '–']);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('side')->setAllowedTypes('side', Side::class);
        $resolver->setDefaults(['label' => false, 'required' => false]);
    }
}
