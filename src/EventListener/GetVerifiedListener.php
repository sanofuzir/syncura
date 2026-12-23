<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Security\VerifiedAdultVoter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** A logged-in user who isn't verified gets the "Get verified" page instead of a 403. Runs before the firewall's listener. */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: 2)]
final readonly class GetVerifiedListener
{
    public function __construct(private Security $security, private UrlGeneratorInterface $urls)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        if ($exception instanceof AccessDeniedException && [VerifiedAdultVoter::VERIFIED_ADULT] === $exception->getAttributes() && $this->security->getUser()) {
            $event->setResponse(new RedirectResponse($this->urls->generate('app_verification')));
        }
    }
}
