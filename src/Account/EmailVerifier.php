<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\User;
use App\Mail\AppMailer;
use App\Repository\UserRepository;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Confirms that a user owns their email address: a signed link, valid for one hour. The link names the address
 * (as a hash), so it stops working if the address changes.
 */
final readonly class EmailVerifier
{
    private const VALID_FOR = 'PT1H';

    public function __construct(
        private UriSigner $signer,
        private UrlGeneratorInterface $urls,
        private UserRepository $users,
        private AppMailer $mailer,
        #[Target('verification_email')]
        private RateLimiterFactoryInterface $limiter,
    ) {
    }

    /** Sends the link, at most once a minute. Returns whether it was sent. */
    public function send(User $user): bool
    {
        if (!$this->limiter->create((string) $user->getId())->consume()->isAccepted()) {
            return false;
        }
        $url = $this->urls->generate('app_verify_email', ['id' => $user->getId(), 'address' => self::hash($user)], UrlGeneratorInterface::ABSOLUTE_URL);
        $this->mailer->send($user->getEmail(), 'Confirm your email address', 'email/verify_email.html.twig', [
            'link' => $this->signer->sign($url, new \DateInterval(self::VALID_FOR)),
        ]);

        return true;
    }

    /** The user whose address the link confirms, or null when it is wrong, expired or for an older address. */
    public function userOf(Request $request): ?User
    {
        if (!$this->signer->checkRequest($request)) {
            return null;
        }
        $user = $this->users->find($request->query->getInt('id'));

        return $user && hash_equals(self::hash($user), $request->query->getString('address')) ? $user : null;
    }

    private static function hash(User $user): string
    {
        return substr(hash('sha256', $user->getEmail()), 0, 16);
    }
}
