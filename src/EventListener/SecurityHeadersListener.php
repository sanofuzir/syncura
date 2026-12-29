<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Security\CspNonce;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Security headers on every answer.
 *
 * - Scripts: only our own files, and scripts in the page with this request's nonce (CspNonce).
 * - Styles in the page: only in the admin area, where EasyAdmin needs them.
 * - In dev the profiler adds itself to the policy, and Symfony removes it from its own error page.
 * - Referrer-Policy: other sites never learn that somebody came from here.
 */
final readonly class SecurityHeadersListener
{
    public function __construct(#[Autowire('%kernel.environment%')] private string $environment)
    {
    }

    #[AsEventListener]
    public function addHeaders(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $response = $event->getResponse();
        $headers = $response->headers;
        if (!headers_sent()) {
            header_remove('X-Powered-By');
        }
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'same-origin');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), publickey-credentials-create=(self), publickey-credentials-get=(self)');
        if ('prod' === $this->environment && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        $headers->set('Content-Security-Policy', $this->getPolicy(CspNonce::of($request), str_starts_with($request->getPathInfo(), '/admin')));
        // Pages of a logged-in user are never stored: not in shared caches, and not on a shared computer after logging out.
        if ($request->hasPreviousSession() || ($request->hasSession(true) && $request->getSession()->isStarted())) {
            $response->setPrivate();
            $headers->addCacheControlDirective('no-store');
        }
    }

    private function getPolicy(string $nonce, bool $admin): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-".$nonce."'",
            "style-src 'self'".($admin ? " 'unsafe-inline'" : ''),
            "img-src 'self' data:",
            "font-src 'self' data:",
            "object-src 'none'",
            "base-uri 'self'",
            // An identity check at another site (step "Connect Verita") has to be added here: forms may only lead to these.
            "form-action 'self'",
            "frame-src 'none'",
            "frame-ancestors 'none'",
        ]);
    }
}
