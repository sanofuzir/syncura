<?php

declare(strict_types=1);

namespace App\Form;

use App\Enum\ContactTopic;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/** @extends AbstractType<array{name: string, email: string, topic: ContactTopic, message: string, website: string|null}> */
final class ContactType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Your name',
                'attr' => ['autocomplete' => 'name'],
                'constraints' => [new Assert\NotBlank(message: 'Please enter your name.'), new Assert\Length(max: 80), new Assert\Regex('/[\r\n]/', match: false)],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Your email address',
                'help' => 'We use it only to answer you.',
                'attr' => ['autocomplete' => 'email'],
                'constraints' => [new Assert\NotBlank(message: 'Please enter your email address.'), new Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT), new Assert\Length(max: 180)],
            ])
            ->add('topic', EnumType::class, [
                'class' => ContactTopic::class,
                'choice_label' => static fn (ContactTopic $topic): string => $topic->label(),
                'placeholder' => 'Choose',
                'label' => 'What is it about?',
                'constraints' => [new Assert\NotNull(message: 'Please choose a topic.')],
            ])
            ->add('message', TextareaType::class, [
                'label' => 'Your message',
                'attr' => ['rows' => 6],
                'constraints' => [new Assert\NotBlank(message: 'Please write your message.'), new Assert\Length(max: 3000)],
            ])
            // People don't see this field; programs that send spam fill it in.
            ->add('website', TextType::class, ['label' => 'Leave this empty', 'required' => false, 'attr' => ['autocomplete' => 'off', 'tabindex' => '-1']]);
    }
}
