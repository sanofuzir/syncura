<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Event;
use App\Entity\User;
use App\Event\EventAccess;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class EventController extends AbstractController
{
    public function __construct(private readonly EventAccess $access)
    {
    }

    #[Route('/events', name: 'app_events', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('event/index.html.twig', ['city' => $this->access->getCity($user), 'events' => $this->access->findComing($user)]);
    }

    /** The same page for everybody who can see the event: nothing here may depend on a match. */
    #[Route('/events/{id<\d+>}', name: 'app_event', methods: ['GET'])]
    public function show(Event $event, #[CurrentUser] User $user): Response
    {
        if (!$this->access->canSee($user, $event)) {
            throw $this->createNotFoundException();
        }

        return $this->render('event/show.html.twig', ['event' => $event]);
    }
}
