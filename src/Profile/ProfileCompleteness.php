<?php

declare(strict_types=1);

namespace App\Profile;

use App\Entity\User;
use App\Enum\Side;
use App\Repository\ProfileRepository;
use App\Side\SideManager;

/**
 * Whether a profile has everything matching needs: every field but the bio. Gender counts only for Soulmate, because
 * Orbit never uses it.
 */
final readonly class ProfileCompleteness
{
    public function __construct(private ProfileRepository $profiles, private SideManager $sides)
    {
    }

    public function isComplete(User $user, Side $side): bool
    {
        $profile = $this->profiles->findOneFor($user);

        // The form saves a profile only with all the other fields.
        return null !== $profile && (Side::Soulmate !== $side || null !== $profile->getGender());
    }

    /** Complete for every side the user has switched on. */
    public function isCompleteForAll(User $user): bool
    {
        if (null === $this->profiles->findOneFor($user)) {
            return false;
        }

        return array_all($this->sides->getActive($user), fn (Side $side): bool => $this->isComplete($user, $side));
    }
}
