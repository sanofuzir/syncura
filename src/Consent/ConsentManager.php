<?php

declare(strict_types=1);

namespace App\Consent;

use App\Entity\Consent;
use App\Entity\User;
use App\Enum\ConsentType;
use App\Repository\ConsentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/** Every question about consent goes through here. */
final readonly class ConsentManager
{
    public function __construct(
        private ConsentRepository $consents,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $dispatcher,
        private ClockInterface $clock,
        private LocaleSwitcher $switcher,
    ) {
    }

    /** Whether the user agreed to the current version and didn't withdraw it. */
    public function has(User $user, ConsentType $type): bool
    {
        return isset($this->consents->findCurrent($user)[$type->value]);
    }

    /** Whether the terms or the privacy policy changed since the user last accepted them. */
    public function needsRenewal(User $user): bool
    {
        $current = $this->consents->findCurrent($user);

        return !isset($current[ConsentType::Terms->value], $current[ConsentType::Privacy->value]);
    }

    /** Records the current version of each type the user doesn't have yet. The caller flushes. */
    public function give(User $user, ConsentType ...$types): void
    {
        $current = null === $user->getId() ? [] : $this->consents->findCurrent($user);
        foreach ($types as $type) {
            if (!isset($current[$type->value])) {
                $this->entityManager->persist(new Consent($user, $type, $type->currentVersion(), $this->clock->now(), $this->switcher->getLocale()));
            }
        }
    }

    public function withdrawSensitiveData(User $user): void
    {
        $this->entityManager->wrapInTransaction(function () use ($user): void {
            foreach ($this->consents->findNotWithdrawn($user, ConsentType::SensitiveData) as $consent) {
                $consent->withdraw($this->clock->now());
            }
            $this->dispatcher->dispatch(new SensitiveConsentWithdrawn($user));
        });
    }
}
