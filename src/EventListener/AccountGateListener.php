<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Sends a logged-in user who still has something to do first (confirm the email address) to that page, whatever
 * page they open. Runs after the firewall (priority 8).
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 7)]
final readonly class AccountGateListener
{
    /** Always reachable, so nobody gets stuck. */
    private const OPEN_ROUTES = [
        'app_logout', 'app_verify_email', 'app_verify_email_pending', 'app_verify_email_resend',
        'app_forgotten_password', 'app_forgotten_password_sent', 'app_reset_password',
    ];

    /** The user's own settings. */
    private const OPEN_PREFIX = 'app_settings';

    public function __construct(private Security $security, private UrlGeneratorInterface $urls)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        $route = $event->getRequest()->attributes->getString('_route');
        if (!$event->isMainRequest() || '' === $route || '_' === $route[0]
            || \in_array($route, self::OPEN_ROUTES, true) || str_starts_with($route, self::OPEN_PREFIX)) {
            return;
        }
        $user = $this->security->getUser();
        if ($user instanceof User && !$user->isEmailVerified()) {
            $event->setResponse(new RedirectResponse($this->urls->generate('app_verify_email_pending')));
        }
    }
}
