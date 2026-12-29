<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Challenge;
use App\Entity\Event;
use App\Entity\HiddenMatch;
use App\Enum\ChallengeStage;
use App\Repository\EventRepository;
use App\Repository\HiddenMatchRepository;
use Doctrine\ORM\QueryBuilder;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * For the admin area: who gets this challenge. An event, or after a confirmed match that match. A hidden match is never
 * among the choices.
 *
 * @extends AbstractType<array{target: Event|HiddenMatch|null}>
 */
final class ChallengeSendType extends AbstractType
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $challenge = $options['challenge'];
        $target = ['required' => true, 'constraints' => [new Assert\NotNull(message: 'Choose one.')]];
        if (ChallengeStage::AfterMatch === $challenge->getStage()) {
            $builder->add('target', EntityType::class, $target + [
                'label' => 'Confirmed match',
                'class' => HiddenMatch::class,
                'placeholder' => 'Choose a confirmed match',
                'query_builder' => static fn (HiddenMatchRepository $matches): QueryBuilder => $matches->forChallenges($challenge->getSide()),
                'choice_label' => self::label(...),
            ]);
        } else {
            $builder->add('target', EntityType::class, $target + [
                'label' => 'Event',
                'class' => Event::class,
                'placeholder' => 'Choose an event',
                'query_builder' => fn (EventRepository $events): QueryBuilder => $events->forChallenges($this->clock->now(), $challenge->getSide(), ChallengeStage::BeforeEvent === $challenge->getStage()),
                'choice_label' => self::label(...),
            ]);
        }
    }

    public static function label(Event|HiddenMatch $target): string
    {
        return $target instanceof Event ? $target->getTitle().', '.$target->getCity()?->getName().', '.$target->getLocalStart()?->format('j M Y H:i')
            : $target.', '.$target->getSideLabel().': '.$target->getFirst()->getEmail().' and '.$target->getSecond()->getEmail();
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('challenge')->setAllowedTypes('challenge', Challenge::class);
    }
}
