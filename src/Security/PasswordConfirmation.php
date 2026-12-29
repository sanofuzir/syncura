<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Asks for the password again before something important: #[IsGranted(PasswordConfirmation::CONFIRMED)] sends the user
 * to the "Confirm your password" page first (App\EventListener\ConfirmPasswordListener). Valid for 15 minutes in this
 * session.
 *
 * @extends Voter<string, mixed>
 */
final class PasswordConfirmation extends Voter
{
    public const CONFIRMED = 'PASSWORD_CONFIRMED';
    private const VALID_FOR = 15 * 60;
    private const KEY = 'password_confirmed';

    public function __construct(private readonly RequestStack $requests, private readonly UserPasswordHasherInterface $hasher, private readonly ClockInterface $clock)
    {
    }

    public function confirm(User $user, #[\SensitiveParameter] string $password): bool
    {
        if (!$this->hasher->isPasswordValid($user, $password)) {
            return false;
        }
        $this->requests->getSession()->set(self::KEY, [$user->getId(), $this->clock->now()->getTimestamp()]);

        return true;
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::CONFIRMED === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        [$id, $at] = $this->requests->getSession()->get(self::KEY, [null, 0]);

        return $user instanceof User && null !== $id && $id === $user->getId() && $at > $this->clock->now()->getTimestamp() - self::VALID_FOR;
    }
}
