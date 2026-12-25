<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Event\EventAccess;
use App\Form\EmailSettingsType;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class NotificationController extends AbstractController
{
    /** Opening the list marks everything as read. */
    #[Route('/notifications', name: 'app_notifications', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, NotificationRepository $notifications, EventAccess $access, ClockInterface $clock): Response
    {
        $list = $notifications->findFor($user);
        $notifications->markRead($user, $clock->now());
        $visible = [];
        foreach ($list as $notification) {
            $visible[$notification->getId()] = $access->canSee($user, $notification->getEvent());
        }

        return $this->render('notification/index.html.twig', ['notifications' => $list, 'visible' => $visible]);
    }

    #[Route('/settings/emails', name: 'app_settings_emails', methods: ['GET', 'POST'])]
    public function emails(Request $request, #[CurrentUser] User $user, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(EmailSettingsType::class, $user)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', 'Saved.');

            return $this->redirectToRoute('app_settings_emails');
        }

        return $this->render('settings/emails.html.twig', ['form' => $form]);
    }
}
