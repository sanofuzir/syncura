<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\VerificationRepository;
use App\Verification\VerificationManager;
use App\Verification\VerificationUnavailable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** "Get verified". The check itself happens at the provider. */
#[IsGranted('ROLE_USER')]
final class VerificationController extends AbstractController
{
    public function __construct(private readonly VerificationManager $verifications)
    {
    }

    #[Route('/settings/verification', name: 'app_verification', methods: ['GET'])]
    public function show(#[CurrentUser] User $user, VerificationRepository $repository): Response
    {
        return $this->render('settings/verification.html.twig', [
            'status' => $this->verifications->getStatus($user),
            'latest' => $repository->findLatest($user),
            'can_start' => $this->verifications->canStart($user),
            'needs_admin' => $this->verifications->needsAdmin($user),
            'next_try_at' => $this->verifications->getNextTryAt($user),
        ]);
    }

    #[Route('/settings/verification', name: 'app_verification_start', methods: ['POST'])]
    #[IsCsrfTokenValid('verification')]
    public function start(#[CurrentUser] User $user, #[Target('verification_start')] RateLimiterFactoryInterface $limiter): Response
    {
        if (!$this->verifications->canStart($user)) {
            return $this->redirectToRoute('app_verification');
        }
        if (!$limiter->create((string) $user->getId())->consume()->isAccepted()) {
            $this->addFlash('warning', 'You started many checks. Please try again in an hour.');

            return $this->redirectToRoute('app_verification');
        }
        try {
            return $this->redirect($this->verifications->start($user));
        } catch (VerificationUnavailable) {
            $this->addFlash('warning', 'Verification isn’t available right now. Please try again later.');

            return $this->redirectToRoute('app_verification');
        }
    }
}
