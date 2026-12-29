<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use App\Locale\Locales;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Sets the language of the page. Public pages have it in the address (App\Routing\TranslatedPages), the others follow
 * App\Locale\Locales. Before the firewall for its own messages, and again after it, when the user is known.
 */
final readonly class LocaleListener
{
    public function __construct(private Locales $locales, private LocaleSwitcher $switcher, private Security $security, private UrlGeneratorInterface $urls)
    {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 14)]
    public function beforeFirewall(RequestEvent $event): void
    {
        if ($event->isMainRequest() && !$event->getRequest()->attributes->has('_locale')) {
            $this->set($event, $this->locales->choose($event->getRequest()));
        }
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 7)]
    public function afterFirewall(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $chosen = $this->locales->choose($request);
        $inAddress = $request->attributes->get('_locale');
        if (null === $inAddress) {
            $this->set($event, $chosen);

            return;
        }
        if ($inAddress === $chosen || $this->security->getUser() instanceof User) {
            return;
        }
        // The start page of a guest is in their own language. A link to a page in another language was a choice.
        if ('app_home' === $request->attributes->get('_route') && Locales::DEFAULT === $inAddress && !$request->headers->has('Referer')) {
            $event->setResponse(new RedirectResponse($this->urls->generate('app_home', ['_locale' => $chosen])));

            return;
        }
        if (Locales::DEFAULT !== $inAddress) {
            $this->locales->remember($request, $inAddress);
        }
    }

    /** So a cache doesn't give one visitor the language of another. */
    #[AsEventListener]
    public function onResponse(ResponseEvent $event): void
    {
        if ($event->isMainRequest()) {
            $event->getResponse()->setVary('Accept-Language', false);
        }
    }

    private function set(RequestEvent $event, string $locale): void
    {
        $event->getRequest()->setLocale($locale);
        $this->switcher->setLocale($locale);
    }
}
