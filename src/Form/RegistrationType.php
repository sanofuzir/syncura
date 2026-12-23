<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\Registration;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<Registration> */
final class RegistrationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class, ['label' => 'Email', 'attr' => ['autocomplete' => 'email']])
            ->add('password', PasswordType::class, [
                'label' => 'Password',
                'help' => 'At least 12 characters. A few random words work well.',
                'attr' => ['autocomplete' => 'new-password'],
            ])
            ->add('dateOfBirth', DateType::class, [
                'label' => 'Date of birth',
                'help' => 'SynCura is only for people aged 18 or over. You can’t change the date later.',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'invalid_message' => 'Please enter a valid date of birth.',
                'attr' => ['autocomplete' => 'bday'],
            ])
            ->add('agreeTerms', CheckboxType::class); // the template writes its label
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Registration::class]);
    }
}
