<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\User;
use App\Locale\Locales;
use App\Mail\AppMailer;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Changes the address of an account, only after the link sent to the new one was opened. The user never learns that
 * another account has the address: only its owner gets an email.
 */
final readonly class EmailChange
{
    private const VALID_FOR = 'PT1H';

    public function __construct(
        private UriSigner $signer,
        private UrlGeneratorInterface $urls,
        private UserRepository $users,
        private BlockedEmails $blockedEmails,
        private OpenLinks $openLinks,
        private EntityManagerInterface $entityManager,
        private AppMailer $mailer,
        #[Target('email_change')]
        private RateLimiterFactoryInterface $limiter,
    ) {
    }

    /** @return bool false: too many tries */
    public function request(User $user, string $email): bool
    {
        if (!$this->limiter->create((string) $user->getId())->consume()->isAccepted()) {
            return false;
        }
        $user->setNewEmail($email);
        $this->entityManager->flush();
        $email = (string) $user->getNewEmail();
        if ($this->users->findOneByEmail($email)) {
            $this->mailer->send($email, 'You already have a SynCura account', 'email/email_taken.html.twig');
        } elseif (!$this->blockedEmails->has($email)) {
            $url = $this->urls->generate('app_settings_email_confirm', ['id' => $user->getId(), 'address' => self::hash($user)], UrlGeneratorInterface::ABSOLUTE_URL);
            $this->mailer->send($email, 'Confirm your new email address', 'email/new_email.html.twig', [
                'link' => $this->signer->sign($url, new \DateInterval(self::VALID_FOR)),
            ]);
        }

        return true;
    }

    /**
     * The other sessions end, because they still have the old address.
     *
     * @return User|null null when the link is wrong, expired or already used
     */
    public function confirm(Request $request): ?User
    {
        $user = $this->signer->checkRequest($request) ? $this->users->find($request->query->getInt('id')) : null;
        $email = $user?->getNewEmail();
        if (!$user || null === $email || $user->isBlocked() || !hash_equals(self::hash($user), $request->query->getString('address'))
            || $this->users->findOneByEmail($email) || $this->blockedEmails->has($email)) {
            return null;
        }
        $old = $user->getEmail();
        $user->useNewEmail();
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            return null; // somebody registered it at the same moment
        }
        $this->openLinks->removeOf($user);
        $this->mailer->send($old, 'Your email address was changed', 'email/email_changed.html.twig', locale: $user->getLocale() ?? Locales::DEFAULT);

        return $user;
    }

    /** Of both addresses, so the link works once. */
    private static function hash(User $user): string
    {
        return substr(hash('sha256', $user->getEmail().'|'.$user->getNewEmail()), 0, 32);
    }
}
