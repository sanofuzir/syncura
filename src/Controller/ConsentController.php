<?php

declare(strict_types=1);

namespace App\Controller;

use App\Consent\ConsentManager;
use App\Entity\User;
use App\Enum\ConsentType;
use App\Form\AgreementType;
use App\Repository\ConsentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class ConsentController extends AbstractController
{
    public function __construct(
        private readonly ConsentManager $consents,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** Shown when the terms or the privacy policy changed (App\EventListener\AccountGateListener). */
    #[Route('/consent', name: 'app_consent_renew', methods: ['GET', 'POST'])]
    public function renew(Request $request, #[CurrentUser] User $user): Response
    {
        if (!$this->consents->needsRenewal($user)) {
            return $this->redirectToRoute('app_dashboard');
        }
        $form = $this->createForm(AgreementType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->consents->give($user, ConsentType::Terms, ConsentType::Privacy);
            $this->entityManager->flush();

            return $this->redirectToRoute('app_dashboard');
        }

        return $this->render('consent/renew.html.twig', ['form' => $form]);
    }

    #[Route('/settings/privacy', name: 'app_settings_privacy', methods: ['GET', 'POST'])]
    public function settings(Request $request, #[CurrentUser] User $user, ConsentRepository $repository): Response
    {
        $form = $this->createForm(AgreementType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->consents->give($user, ConsentType::SensitiveData);
            $this->entityManager->flush();
            $this->addFlash('success', 'Thank you, your consent is saved. You can withdraw it here at any time.');

            return $this->redirectToRoute('app_settings_privacy');
        }

        return $this->render('settings/privacy.html.twig', ['form' => $form, 'consents' => $repository->findCurrent($user)]);
    }

    /** Says first what will be deleted. */
    #[Route('/settings/privacy/withdraw', name: 'app_settings_privacy_withdraw', methods: ['GET'])]
    public function confirmWithdrawal(#[CurrentUser] User $user): Response
    {
        return $this->consents->has($user, ConsentType::SensitiveData)
            ? $this->render('settings/withdraw_consent.html.twig')
            : $this->redirectToRoute('app_settings_privacy');
    }

    #[Route('/settings/privacy/withdraw', name: 'app_settings_privacy_withdraw_confirmed', methods: ['POST'])]
    #[IsCsrfTokenValid('withdraw-consent')]
    public function withdraw(#[CurrentUser] User $user): Response
    {
        $this->consents->withdrawSensitiveData($user);
        $this->addFlash('success', 'Your consent is withdrawn. Matching has stopped and your sensitive data is deleted.');

        return $this->redirectToRoute('app_settings_privacy');
    }
}
