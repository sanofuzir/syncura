<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\User;
use App\Mail\AppMailer;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * "Forgotten password": emails a link that works once and for one hour. Nothing here tells the visitor whether an
 * account exists.
 */
final readonly class PasswordReset
{
    public function __construct(
        private ResetPasswordHelperInterface $helper,
        private UserRepository $users,
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $hasher,
        private UrlGeneratorInterface $urls,
        private AppMailer $mailer,
        private OpenLinks $openLinks,
    ) {
    }

    /** Sends the link when the address has an account that may use it; otherwise silently does nothing. */
    public function request(string $email): void
    {
        $user = $this->users->findOneByEmail($email);
        if (!$user || $user->isBlocked()) {
            return;
        }
        try {
            $token = $this->helper->generateResetToken($user);
        } catch (ResetPasswordExceptionInterface) {
            return; // a link was sent a moment ago
        }
        $this->mailer->send($user->getEmail(), 'Set a new password', 'email/reset_password.html.twig', [
            'link' => $this->urls->generate('app_reset_password', ['token' => $token->getToken()], UrlGeneratorInterface::ABSOLUTE_URL),
        ]);
    }

    /** The user a link's token belongs to, or null when it is wrong, expired or already used. */
    public function userOf(string $token): ?User
    {
        try {
            $user = $this->helper->validateTokenAndFetchUser($token);
        } catch (ResetPasswordExceptionInterface) {
            return null;
        }

        return $user instanceof User && !$user->isBlocked() ? $user : null;
    }

    /** Other sessions and "remember me" end too, because they no longer match the stored password. */
    public function reset(User $user, string $token, #[\SensitiveParameter] string $password): void
    {
        $this->helper->removeResetRequest($token);
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $user->setEmailVerified(true); // the link proves that the address is theirs
        $this->entityManager->flush();
        $this->openLinks->removeOf($user);
    }
}
