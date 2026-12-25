<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/** @extends AbstractType<array{code: string}> */
final class BlockByCodeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('code', TextType::class, [
            'label' => 'Their code for this event',
            'attr' => ['maxlength' => 10, 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false'],
            'constraints' => [new Assert\NotBlank(message: 'Please enter the code.')],
        ]);
    }
}
