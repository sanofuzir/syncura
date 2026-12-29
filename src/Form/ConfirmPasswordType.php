<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/** @extends AbstractType<array{password: string}> */
final class ConfirmPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('password', PasswordType::class, [
            'label' => 'Your password',
            'attr' => ['autocomplete' => 'current-password', 'autofocus' => true],
            'constraints' => [new Assert\NotBlank(message: 'Please enter your password.'), new Assert\Length(max: 4096)],
        ]);
    }
}
