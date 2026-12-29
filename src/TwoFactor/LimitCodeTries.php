<?php

declare(strict_types=1);

namespace App\TwoFactor;

use App\Entity\User;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvent;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvents;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/** Somebody who knows the password can't try out codes: 10 per hour for one user, from any address. */
final readonly class LimitCodeTries
{
    public function __construct(#[Target('two_factor')] private RateLimiterFactoryInterface $limiter)
    {
    }

    #[AsEventListener(TwoFactorAuthenticationEvents::ATTEMPT)]
    public function onAttempt(TwoFactorAuthenticationEvent $event): void
    {
        if (!$this->limiterOf($event)->consume()->isAccepted()) {
            throw new CustomUserMessageAuthenticationException('Too many attempts. Please try again later.');
        }
    }

    #[AsEventListener(TwoFactorAuthenticationEvents::COMPLETE)]
    public function onComplete(TwoFactorAuthenticationEvent $event): void
    {
        $this->limiterOf($event)->reset();
    }

    private function limiterOf(TwoFactorAuthenticationEvent $event): LimiterInterface
    {
        $user = $event->getToken()->getUser();
        \assert($user instanceof User);

        return $this->limiter->create((string) $user->getId());
    }
}
