<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Passkey;
use App\Entity\User;
use App\Passkey\PasskeyManager;
use App\Repository\PasskeyRepository;
use App\Security\PasswordConfirmation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The JSON addresses are for assets/passkeys.js. A challenge in the session protects them, so they need no CSRF token. */
final class PasskeyController extends AbstractController
{
    #[Route('/login/passkey/options', name: 'app_login_passkey_options', methods: ['POST'])]
    #[RateLimit('passkey_login')]
    public function loginOptions(Request $request, PasskeyManager $passkeys): Response
    {
        return $passkeys->getLoginOptions($request);
    }

    #[Route('/login/passkey', name: 'app_login_passkey', methods: ['POST'])]
    public function login(): never
    {
        throw new \LogicException('App\Passkey\PasskeyAuthenticator answers this.');
    }

    #[Route('/settings/passkeys', name: 'app_settings_passkeys', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    #[IsGranted(PasswordConfirmation::CONFIRMED)]
    public function index(#[CurrentUser] User $user, PasskeyRepository $repository, PasskeyManager $passkeys): Response
    {
        return $this->render('settings/passkeys.html.twig', ['passkeys' => $repository->findOf($user), 'can_add' => $passkeys->canAdd($user)]);
    }

    #[Route('/settings/passkeys/options', name: 'app_settings_passkeys_options', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    #[IsGranted(PasswordConfirmation::CONFIRMED)]
    public function addOptions(Request $request, #[CurrentUser] User $user, PasskeyManager $passkeys, TranslatorInterface $translator): Response
    {
        return $passkeys->canAdd($user) ? $passkeys->getAddOptions($user, $request) : $this->tooMany($translator);
    }

    #[Route('/settings/passkeys', name: 'app_settings_passkeys_add', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    #[IsGranted(PasswordConfirmation::CONFIRMED)]
    public function add(Request $request, #[CurrentUser] User $user, PasskeyManager $passkeys, TranslatorInterface $translator): Response
    {
        if (!$passkeys->canAdd($user)) {
            return $this->tooMany($translator);
        }
        try {
            $name = mb_substr(trim($request->getPayload()->getString('name')), 0, Passkey::MAX_NAME);
            $passkeys->add($user, $request, '' === $name ? $translator->trans('My passkey') : $name);
        } catch (\Throwable) {
            return $this->json(['error' => $translator->trans('The passkey couldn’t be added. Please try again.')], Response::HTTP_BAD_REQUEST);
        }
        $this->addFlash('success', 'Your passkey is added. You can use it the next time you log in.');

        return $this->json(['url' => $this->generateUrl('app_settings_passkeys')]);
    }

    #[Route('/settings/passkeys/{id<\d+>}/remove', name: 'app_settings_passkeys_remove', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    #[IsGranted(PasswordConfirmation::CONFIRMED)]
    #[IsCsrfTokenValid('remove-passkey')]
    public function remove(Passkey $passkey, #[CurrentUser] User $user, EntityManagerInterface $entityManager): Response
    {
        if ($passkey->getUser() !== $user) {
            throw $this->createNotFoundException();
        }
        $entityManager->remove($passkey);
        $entityManager->flush();
        $this->addFlash('success', 'The passkey is removed. Delete it on your device too.');

        return $this->redirectToRoute('app_settings_passkeys');
    }

    private function tooMany(TranslatorInterface $translator): Response
    {
        return $this->json(['error' => $translator->trans('You can have up to {count} passkeys.', ['{count}' => Passkey::MAX])], Response::HTTP_BAD_REQUEST);
    }
}
