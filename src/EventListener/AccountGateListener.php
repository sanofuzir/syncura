<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Consent\ConsentManager;
use App\Entity\User;
use App\Side\SideManager;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Sends a logged-in user who still has something to do first (confirm the email address, accept a new version of the
 * terms, choose a side, two-step login for the admin area) to that page, whatever page they open. Runs after the firewall (priority 8).
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 7)]
final readonly class AccountGateListener
{
    /** Always reachable, so nobody gets stuck. */
    private const OPEN_ROUTES = [
        'app_health', 'app_logout', 'app_verify_email', 'app_verify_email_pending', 'app_verify_email_resend',
        'app_consent_renew', 'app_terms', 'app_privacy', 'app_safety', 'app_how_it_works', 'app_contact', 'app_language',
        'app_forgotten_password', 'app_forgotten_password_sent', 'app_reset_password',
    ];

    /** The user's own settings. */
    private const OPEN_PREFIX = 'app_settings';

    public function __construct(
        private Security $security,
        private ConsentManager $consents,
        private SideManager $sides,
        private UrlGeneratorInterface $urls,
        #[Autowire('%app.admin_needs_two_factor%')]
        private bool $adminNeedsTwoFactor,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $route = $event->getRequest()->attributes->getString('_route');
        if (!$event->isMainRequest() || '' === $route || '_' === $route[0]
            || \in_array($route, self::OPEN_ROUTES, true) || str_starts_with($route, self::OPEN_PREFIX)) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User || $this->security->getToken() instanceof TwoFactorTokenInterface) { // the code comes first
            return;
        }
        $target = match (true) {
            !$user->isEmailVerified() => 'app_verify_email_pending',
            $this->consents->needsRenewal($user) => 'app_consent_renew',
            !$user->isAdmin() && !$this->sides->hasChosen($user) => 'app_welcome',
            $this->adminNeedsTwoFactor && $user->isAdmin() && !$user->hasTwoFactor() && str_starts_with($event->getRequest()->getPathInfo(), '/admin') => 'app_settings_two_factor',
            default => null,
        };
        if (null !== $target && $target !== $route) {
            $event->setResponse(new RedirectResponse($this->urls->generate($target)));
        }
    }
}
