<?php

declare(strict_types=1);

namespace App\Controller;

use App\Account\PasswordReset;
use App\Entity\User;
use App\Form\ForgottenPasswordType;
use App\Form\NewPasswordType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\ResetPassword\Controller\ResetPasswordControllerTrait;

#[Route('/reset-password')]
final class PasswordResetController extends AbstractController
{
    use ResetPasswordControllerTrait;

    public function __construct(private readonly PasswordReset $passwordReset)
    {
    }

    /** The answer is the same whether or not the address has an account. */
    #[Route('', name: 'app_forgotten_password', methods: ['GET', 'POST'])]
    public function request(
        Request $request,
        TranslatorInterface $translator,
        #[Target('password_reset_ip')] RateLimiterFactoryInterface $ipLimiter,
        #[Target('password_reset_email')] RateLimiterFactoryInterface $emailLimiter,
    ): Response {
        $form = $this->createForm(ForgottenPasswordType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $email = User::normalizeEmail((string) $form->get('email')->getData());
            if ($ipLimiter->create($request->getClientIp())->consume()->isAccepted()
                && $emailLimiter->create(hash('sha256', $email))->consume()->isAccepted()) {
                $this->passwordReset->request($email);

                return $this->redirectToRoute('app_forgotten_password_sent');
            }
            $form->addError(new FormError($translator->trans('Too many attempts. Please try again later.')));
        }

        return $this->render('security/forgotten_password.html.twig', ['form' => $form]);
    }

    #[Route('/sent', name: 'app_forgotten_password_sent', methods: ['GET'])]
    public function sent(): Response
    {
        return $this->render('security/forgotten_password_sent.html.twig');
    }

    /** The token moves from the link to the session at once, so it doesn't stay in the address bar. */
    #[Route('/new/{token}', name: 'app_reset_password', methods: ['GET', 'POST'])]
    public function reset(Request $request, ?string $token = null): Response
    {
        if (null !== $token) {
            $this->storeTokenInSession($token);

            return $this->redirectToRoute('app_reset_password');
        }

        $token = (string) $this->getTokenFromSession();
        $user = $this->passwordReset->userOf($token);
        if (!$user) {
            $this->cleanSessionAfterReset();
            $this->addFlash('danger', 'This link is not valid, has expired or was already used. Ask for a new one.');

            return $this->redirectToRoute('app_forgotten_password');
        }

        $form = $this->createForm(NewPasswordType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->passwordReset->reset($user, $token, $form->get('password')->getData());
            $this->cleanSessionAfterReset();
            $this->addFlash('success', 'Your password has been changed. You can log in now.');

            return $this->redirectToRoute('app_login');
        }

        return $this->render('security/reset_password.html.twig', ['form' => $form]);
    }
}
