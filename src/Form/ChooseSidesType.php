<?php

declare(strict_types=1);

namespace App\Form;

use App\Enum\Side;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/** @extends AbstractType<array{sides: list<Side>}> */
final class ChooseSidesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('sides', EnumType::class, [
            'class' => Side::class,
            'choice_label' => static fn (Side $side): string => $side->label(),
            'choice_translation_domain' => false,
            'multiple' => true,
            'expanded' => true,
            'constraints' => [new Assert\Count(min: 1, minMessage: 'Please choose at least one.')],
        ]);
    }
}
