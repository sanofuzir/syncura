<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\User;
use App\Mail\AppMailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * The only way to a new password for an existing account. Other sessions and "remember me" end, because they no longer match
 * the stored password. The owner always gets an email, whatever their email settings say.
 */
final readonly class PasswordChange
{
    public function __construct(private EntityManagerInterface $entityManager, private UserPasswordHasherInterface $hasher, private OpenLinks $openLinks, private AppMailer $mailer)
    {
    }

    public function change(User $user, #[\SensitiveParameter] string $password): void
    {
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->entityManager->flush();
        $this->openLinks->removeOf($user);
        $this->mailer->send($user, 'Your password was changed', 'email/password_changed.html.twig');
    }
}
