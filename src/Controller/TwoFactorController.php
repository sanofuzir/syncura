<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\TwoFactorCodeType;
use App\Security\PasswordConfirmation;
use App\TwoFactor\AuthenticatorApp;
use App\TwoFactor\RecoveryCodes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Switches the second login step on and off. The step itself: scheb_2fa.yaml and App\TwoFactor. */
#[Route('/settings/two-factor', name: 'app_settings_two_factor')]
#[IsGranted('ROLE_USER')]
#[IsGranted(PasswordConfirmation::CONFIRMED)]
final class TwoFactorController extends AbstractController
{
    /** Until the first code was right, so nobody locks themselves out. */
    private const NEW_SECRET = 'two_factor_new_secret';
    private const NEW_CODES = 'two_factor_new_codes';

    public function __construct(private readonly AuthenticatorApp $app)
    {
    }

    #[Route('', name: '', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        #[CurrentUser] User $user,
        TranslatorInterface $translator,
        #[Target('password_confirmation')] RateLimiterFactoryInterface $limiter,
    ): Response {
        if ($user->hasTwoFactor()) {
            return $this->render('settings/two_factor_on.html.twig');
        }
        $session = $request->getSession();
        $secret = $session->get(self::NEW_SECRET) ?? $this->app->createSecret();
        $session->set(self::NEW_SECRET, $secret);

        $form = $this->createForm(TwoFactorCodeType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if (!$limiter->create('two-factor-'.$user->getId())->consume()->isAccepted()) {
                $form->addError(new FormError($translator->trans('Too many attempts. Please try again later.')));
            } elseif ($this->app->isValid($user, $secret, $form->get('code')->getData())) {
                $session->remove(self::NEW_SECRET);
                $session->set(self::NEW_CODES, $this->app->switchOn($user, $secret));
                $this->addFlash('success', 'Two-step login is on.');

                return $this->redirectToRoute('app_settings_two_factor_codes');
            } else {
                $form->get('code')->addError(new FormError($translator->trans('This code is wrong. Please try the next one.')));
            }
        }

        return $this->render('settings/two_factor_off.html.twig', ['form' => $form, ...$this->app->describe($user, $secret)]);
    }

    /** Once: they are nowhere to be found afterwards. */
    #[Route('/codes', name: '_codes', methods: ['GET'])]
    public function codes(Request $request): Response
    {
        $codes = $request->getSession()->remove(self::NEW_CODES);
        if (!$codes) {
            return $this->redirectToRoute('app_settings_two_factor');
        }
        $response = $this->render('settings/recovery_codes.html.twig', ['codes' => $codes]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    #[Route('/new-codes', name: '_new_codes', methods: ['POST'])]
    #[IsCsrfTokenValid('two-factor')]
    public function newCodes(Request $request, #[CurrentUser] User $user, RecoveryCodes $codes): Response
    {
        if ($user->hasTwoFactor()) {
            $request->getSession()->set(self::NEW_CODES, $codes->renew($user));
            $this->addFlash('success', 'Your old recovery codes don’t work any more.');
        }

        return $this->redirectToRoute('app_settings_two_factor_codes');
    }

    #[Route('/off', name: '_off', methods: ['POST'])]
    #[IsCsrfTokenValid('two-factor')]
    public function off(#[CurrentUser] User $user): Response
    {
        $this->app->switchOff($user);
        $this->addFlash('success', 'Two-step login is off.');

        return $this->redirectToRoute('app_settings_account');
    }
}
