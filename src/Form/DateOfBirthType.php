<?php

declare(strict_types=1);

namespace App\Form;

use App\Validator\Adult;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/** @extends AbstractType<array{dateOfBirth: \DateTimeImmutable}> */
final class DateOfBirthType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('dateOfBirth', DateType::class, [
            'label' => 'Date of birth',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'constraints' => [new Assert\NotNull(message: 'Please enter a date.'), new Adult()],
        ]);
    }
}
