<?php

declare(strict_types=1);

namespace App\Controller;

use App\Account\EmailChange;
use App\Account\EmailVerifier;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/verify-email')]
final class EmailVerificationController extends AbstractController
{
    /** The link in the email. */
    #[Route('', name: 'app_verify_email', methods: ['GET'])]
    public function verify(Request $request, EmailVerifier $verifier, EntityManagerInterface $entityManager): Response
    {
        $user = $verifier->userOf($request);
        if (!$user) {
            $current = $this->getUser();
            if ($current instanceof User) {
                if ($current->isEmailVerified()) {
                    $this->addFlash('info', 'Your email is already confirmed.');

                    return $this->redirectToRoute('app_dashboard');
                }

                return $this->render('security/verify_email.html.twig', ['bad_link' => true]);
            }
            $this->addFlash('danger', 'This link is not valid or has expired. Log in to get a new one.');

            return $this->redirectToRoute('app_login');
        }
        $user->setEmailVerified(true);
        $entityManager->flush();
        $this->addFlash('success', 'Thank you, your email address is confirmed.');

        return $this->redirectToRoute($this->getUser() ? 'app_dashboard' : 'app_login');
    }

    /** The link sent to a new address (App\Account\EmailChange). */
    #[Route('/new', name: 'app_settings_email_confirm', methods: ['GET'])]
    public function confirmNew(Request $request, EmailChange $change): Response
    {
        $current = $this->getUser(); // read before the address changes, or this session would end too
        $change->confirm($request)
            ? $this->addFlash('success', 'Your email address is changed. Use the new one to log in.')
            : $this->addFlash('danger', 'This link is not valid or has expired. You can ask for a new one in Settings.');

        return $this->redirectToRoute($current ? 'app_settings_account' : 'app_login');
    }

    /** The only page an unverified user sees (App\EventListener\AccountGateListener). */
    #[Route('/pending', name: 'app_verify_email_pending', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function pending(#[CurrentUser] User $user): Response
    {
        return $user->isEmailVerified() ? $this->redirectToRoute('app_dashboard') : $this->render('security/verify_email.html.twig');
    }

    #[Route('/resend', name: 'app_verify_email_resend', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    #[IsCsrfTokenValid('verify-email')]
    public function resend(#[CurrentUser] User $user, EmailVerifier $verifier): Response
    {
        if (!$user->isEmailVerified()) {
            $verifier->send($user)
                ? $this->addFlash('success', 'We sent you a new link.')
                : $this->addFlash('warning', 'We sent you a link a moment ago. Please wait a minute before you ask for a new one.');
        }

        return $this->redirectToRoute('app_verify_email_pending');
    }
}
