<?php

declare(strict_types=1);

namespace App\Account;

use App\Consent\ConsentManager;
use App\Dto\Registration;
use App\Entity\User;
use App\Enum\ConsentType;
use App\Mail\AppMailer;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Creates accounts. The caller never learns whether the address already had one: the answer to the visitor must be
 * the same in both cases, only the email differs.
 */
final readonly class Registrar
{
    public function __construct(
        private UserRepository $users,
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $hasher,
        private ConsentManager $consents,
        private AppMailer $mailer,
        private EmailVerifier $verifier,
        private ClockInterface $clock,
        private LocaleSwitcher $switcher,
        private BlockedEmails $blockedEmails,
        #[Target('account_exists_email')]
        private RateLimiterFactoryInterface $existsLimiter,
    ) {
    }

    public function register(Registration $data): void
    {
        \assert(null !== $data->email && null !== $data->dateOfBirth && null !== $data->password); // validated
        $user = new User($data->email, $data->dateOfBirth, $this->clock->now());
        $user->setLocale($this->switcher->getLocale());
        // Hashed before the check, so both cases take about as long.
        $user->setPassword($this->hasher->hashPassword($user, $data->password));

        if ($this->users->findOneByEmail($user->getEmail())) {
            $this->tellOwner($user->getEmail());

            return;
        }
        if ($this->blockedEmails->has($user->getEmail())) {
            return; // deleted while it was blocked; the visitor sees the same page as everybody
        }

        $this->entityManager->persist($user);
        $this->consents->give($user, ConsentType::Terms, ConsentType::Privacy);
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            $this->tellOwner($user->getEmail()); // registered twice at the same moment

            return;
        }
        $this->verifier->send($user);
    }

    private function tellOwner(string $email): void
    {
        if ($this->existsLimiter->create(hash('sha256', $email))->consume()->isAccepted()) {
            $this->mailer->send($email, 'You already have a SynCura account', 'email/account_exists.html.twig');
        }
    }
}
