<?php

declare(strict_types=1);

namespace App\Form;

use App\Meeting\MeetingManager;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * The codes of people somebody met. Says nothing about wrong codes on purpose.
 *
 * @extends AbstractType<list<string>>
 */
final class MetCodesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        for ($i = 0; $i < MeetingManager::MAX_CODES; ++$i) {
            $builder->add((string) $i, TextType::class, [
                'label' => 0 === $i ? 'Their code' : 'Another code',
                'required' => false,
                'attr' => ['maxlength' => 10, 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false'],
            ]);
        }
    }
}
