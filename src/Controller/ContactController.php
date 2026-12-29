<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\ContactType;
use App\Locale\Locales;
use App\Mail\AppMailer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The message goes to us as an email, through the queue. It isn't saved anywhere else. */
final class ContactController extends AbstractController
{
    #[Route('/contact', name: 'app_contact', methods: ['GET', 'POST'])]
    public function contact(
        Request $request,
        AppMailer $mailer,
        TranslatorInterface $translator,
        #[Target('contact')] RateLimiterFactoryInterface $limiter,
        #[Autowire('%app.contact_email%')] string $recipient,
    ): Response {
        $user = $this->getUser();
        $form = $this->createForm(ContactType::class, $user instanceof User ? ['email' => $user->getEmail()] : null)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            if ('' !== (string) $data['website']) {
                return $this->finish(); // spam: looks the same, sends nothing
            }
            if ($limiter->create($request->getClientIp())->consume()->isAccepted()) {
                $mailer->send($recipient, 'New message from the contact page', 'email/contact.html.twig', ['data' => $data], replyTo: $data['email'], locale: Locales::DEFAULT);

                return $this->finish();
            }
            $form->addError(new FormError($translator->trans('That was a lot of messages. Please try again in an hour.')));
        }

        return $this->render('public/contact.html.twig', ['form' => $form]);
    }

    private function finish(): Response
    {
        $this->addFlash('success', 'Thank you! We’ll answer by email.');

        return $this->redirectToRoute('app_contact');
    }
}
