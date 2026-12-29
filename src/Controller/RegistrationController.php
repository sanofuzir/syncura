<?php

declare(strict_types=1);

namespace App\Controller;

use App\Account\Registrar;
use App\Dto\Registration;
use App\Form\RegistrationType;
use App\Locale\Locales;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        Registrar $registrar,
        Locales $locales,
        TranslatorInterface $translator,
        #[Target('registration')] RateLimiterFactoryInterface $limiter,
    ): Response {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_dashboard');
        }

        $registration = new Registration();
        $form = $this->createForm(RegistrationType::class, $registration);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($limiter->create($request->getClientIp())->consume()->isAccepted()) {
                $registrar->register($registration);
                // The next page has no language in its address: it follows the form, also after a visit in another language.
                $locales->remember($request, $request->getLocale());

                return $this->redirectToRoute('app_register_done');
            }
            $form->addError(new FormError($translator->trans('Too many attempts. Please try again later.')));
        }

        return $this->render('registration/register.html.twig', ['form' => $form]);
    }

    /** The same page whether the account is new or already existed (App\Account\Registrar). */
    #[Route('/register/done', name: 'app_register_done', methods: ['GET'])]
    public function done(): Response
    {
        return $this->render('registration/done.html.twig');
    }
}
