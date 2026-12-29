<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Security\PasswordConfirmation;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** Asks for the password instead of showing a 403, then goes back to the page. Runs before the firewall's listener. */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: 2)]
final readonly class ConfirmPasswordListener
{
    public const TARGET = 'confirm_password_target';

    public function __construct(private Security $security, private UrlGeneratorInterface $urls)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        if (!$exception instanceof AccessDeniedException || [PasswordConfirmation::CONFIRMED] !== $exception->getAttributes() || !$this->security->getUser()) {
            return;
        }
        // Only the name of a page, so it can't lead to another site or repeat an action.
        if ($event->getRequest()->isMethod('GET')) {
            $event->getRequest()->getSession()->set(self::TARGET, $event->getRequest()->attributes->getString('_route'));
        }
        $event->setResponse(new RedirectResponse($this->urls->generate('app_settings_confirm_password')));
    }
}
