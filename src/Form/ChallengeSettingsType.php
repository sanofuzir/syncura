<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<User> */
final class ChallengeSettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('challenges', CheckboxType::class, [
                'label' => 'Give me challenges',
                'help' => 'Everybody who is going to an event gets one before it and one at it.',
                'required' => false,
                'getter' => static fn (User $user): bool => $user->wantsChallenges(),
            ])
            ->add('harderChallenges', CheckboxType::class, [
                'label' => 'Also harder ones',
                'help' => 'They get a little harder after every two you’ve done. Without this we stop at the middle.',
                'required' => false,
                'getter' => static fn (User $user): bool => $user->wantsHarderChallenges(),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class]);
    }
}
