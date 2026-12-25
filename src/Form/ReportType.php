<?php

declare(strict_types=1);

namespace App\Form;

use App\Enum\ReportReason;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/** @extends AbstractType<array{reason: ReportReason, text: string|null, code?: string|null, block: bool}> */
final class ReportType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('reason', EnumType::class, [
                'class' => ReportReason::class,
                'choice_label' => static fn (ReportReason $reason): string => $reason->label(),
                'placeholder' => 'Choose',
                'label' => 'What’s wrong?',
                'constraints' => [new Assert\NotNull(message: 'Please choose a reason.')],
            ])
            ->add('text', TextareaType::class, [
                'label' => 'What happened?',
                'help' => $options['with_code'] ? 'If you don’t know the person’s code, describe them here.' : null,
                'required' => false,
                'constraints' => [new Assert\Length(max: 2000)],
            ]);
        if ($options['with_code']) {
            $builder->add('code', TextType::class, [
                'label' => 'Their code',
                'help' => 'If they gave you their code for this event, we can find them.',
                'required' => false,
                'attr' => ['maxlength' => 10, 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false'],
            ]);
        }
        $builder->add('block', CheckboxType::class, ['label' => 'Never match me with this person again', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['with_code' => true])->setAllowedTypes('with_code', 'bool');
    }
}
