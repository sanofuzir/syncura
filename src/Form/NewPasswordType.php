<?php

declare(strict_types=1);

namespace App\Form;

use App\Validator\NewPassword;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;

/** @extends AbstractType<array{password: string}> */
final class NewPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('password', PasswordType::class, [
            'label' => 'New password',
            'help' => 'At least 12 characters. A few random words work well.',
            'attr' => ['autocomplete' => 'new-password'],
            'constraints' => [new NewPassword()],
        ]);
    }
}
