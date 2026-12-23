<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One box that has to be ticked, never ticked in advance. The template writes its label.
 *
 * @extends AbstractType<array{agree: bool}>
 */
final class AgreementType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('agree', CheckboxType::class, [
            'constraints' => [new Assert\IsTrue(message: 'Please tick the box to continue.')],
        ]);
    }
}
