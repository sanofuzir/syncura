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
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * One flexible preference: the first choice and its alternatives.
 *
 * @extends AbstractType<list<string>>
 */
final class PreferenceType extends AbstractType
{
    private const LABELS = ['First choice', 'Or else', 'Or else'];

    public function __construct(private readonly InterestRepository $interests, private readonly LocaleSwitcher $switcher, private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $groups = array_map($this->translator->trans(...), ['Interests', 'More']);
        $choices = array_fill_keys($groups, []);
        $locale = $this->switcher->getLocale();
        foreach ($this->interests->findActive($locale) as $interest) {
            $choices[$groups[0]][$interest->getNameIn($locale)] = 'interest:'.$interest->getId();
        }
        foreach (Answer::for($options['side']) as $answer) {
            $choices[$groups[1]][$this->translator->trans($answer->preferenceLabel())] = $answer->value;
        }
        for ($i = 0; $i < SearchCriteria::MAX_OPTIONS; ++$i) {
            $builder->add((string) $i, ChoiceType::class, ['label' => self::LABELS[$i], 'choices' => $choices, 'required' => false, 'placeholder' => '–', 'choice_translation_domain' => false]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('side')->setAllowedTypes('side', Side::class);
        $resolver->setDefaults(['label' => false, 'required' => false]);
    }
}
