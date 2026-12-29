<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\ResetPasswordRequest;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Links that were sent but not used: "Forgotten password" and "Confirm your new email address". They must not work after the
 * address or the password changed, or somebody who once got into the account could take it over later.
 */
final readonly class OpenLinks
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function removeOf(User $user): void
    {
        $user->forgetNewEmail();
        $this->entityManager->flush();
        $this->entityManager->createQuery('DELETE FROM '.ResetPasswordRequest::class.' r WHERE r.user = :user')->execute(['user' => $user]);
    }
}
