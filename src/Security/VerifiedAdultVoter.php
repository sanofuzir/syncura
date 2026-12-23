<?php

declare(strict_types=1);

namespace App\Security;

use App\Age\AgeRule;
use App\Entity\User;
use App\Verification\VerificationManager;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * The core rule of SynCura: verified and 18+. Every page about matches and events needs
 * #[IsGranted(VerifiedAdultVoter::VERIFIED_ADULT)]. Services that look at other users call isVerifiedAdult().
 *
 * @extends Voter<string, mixed>
 */
final class VerifiedAdultVoter extends Voter
{
    public const VERIFIED_ADULT = 'VERIFIED_ADULT';

    public function __construct(private readonly VerificationManager $verifications, private readonly AgeRule $ageRule)
    {
    }

    public function isVerifiedAdult(User $user): bool
    {
        return $this->ageRule->isAdult($user->getDateOfBirth()) && $this->verifications->isVerified($user);
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VERIFIED_ADULT === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $this->isVerifiedAdult($user);
    }
}
