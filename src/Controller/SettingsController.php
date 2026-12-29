<?php

declare(strict_types=1);

namespace App\Controller;

use App\Account\AccountDeleter;
use App\Account\DataExport;
use App\Account\EmailChange;
use App\Account\OpenLinks;
use App\Entity\User;
use App\EventListener\ConfirmPasswordListener;
use App\Form\AppearanceType;
use App\Form\ConfirmPasswordType;
use App\Form\NewEmailType;
use App\Form\NewPasswordType;
use App\Security\PasswordConfirmation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The user's own account. Privacy and emails: ConsentController and NotificationController. */
#[Route('/settings', name: 'app_settings_')]
#[IsGranted('ROLE_USER')]
final class SettingsController extends AbstractController
{
    #[Route('/account', name: 'account', methods: ['GET'])]
    public function account(): Response
    {
        return $this->render('settings/account.html.twig');
    }

    #[Route('/confirm-password', name: 'confirm_password', methods: ['GET', 'POST'])]
    public function confirmPassword(
        Request $request,
        #[CurrentUser] User $user,
        PasswordConfirmation $confirmation,
        TranslatorInterface $translator,
        #[Target('password_confirmation')] RateLimiterFactoryInterface $limiter,
    ): Response {
        $form = $this->createForm(ConfirmPasswordType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if (!$limiter->create((string) $user->getId())->consume()->isAccepted()) {
                $form->addError(new FormError($translator->trans('Too many attempts. Please try again later.')));
            } elseif ($confirmation->confirm($user, $form->get('password')->getData())) {
                return $this->redirectToRoute($request->getSession()->remove(ConfirmPasswordListener::TARGET) ?? 'app_settings_account');
            } else {
                $form->get('password')->addError(new FormError($translator->trans('This password is wrong.')));
            }
        }

        return $this->render('settings/confirm_password.html.twig', ['form' => $form]);
    }

    #[Route('/email', name: 'email', methods: ['GET', 'POST'])]
    #[IsGranted(PasswordConfirmation::CONFIRMED)]
    public function email(Request $request, #[CurrentUser] User $user, EmailChange $change, TranslatorInterface $translator): Response
    {
        $form = $this->createForm(NewEmailType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $email = $form->get('email')->getData();
            if (User::normalizeEmail($email) === $user->getEmail()) {
                $form->get('email')->addError(new FormError($translator->trans('This is already your email address.')));
            } elseif ($change->request($user, $email)) {
                $this->addFlash('success', 'We sent a link to the new address. Your email changes when you open it.');

                return $this->redirectToRoute('app_settings_account');
            } else {
                $form->addError(new FormError($translator->trans('Too many attempts. Please try again later.')));
            }
        }

        return $this->render('settings/email.html.twig', ['form' => $form]);
    }

    /** Other sessions and "remember me" end, because they no longer match the stored password. This one goes on. */
    #[Route('/password', name: 'password', methods: ['GET', 'POST'])]
    #[IsGranted(PasswordConfirmation::CONFIRMED)]
    public function password(Request $request, #[CurrentUser] User $user, UserPasswordHasherInterface $hasher, OpenLinks $openLinks, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(NewPasswordType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($hasher->hashPassword($user, $form->get('password')->getData()));
            $entityManager->flush();
            $openLinks->removeOf($user);
            $request->getSession()->migrate(true);
            $this->addFlash('success', 'Your password is changed. You are logged out on all other devices.');

            return $this->redirectToRoute('app_settings_account');
        }

        return $this->render('settings/password.html.twig', ['form' => $form]);
    }

    #[Route('/appearance', name: 'appearance', methods: ['GET', 'POST'])]
    public function appearance(Request $request, #[CurrentUser] User $user, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(AppearanceType::class, $user)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', 'Saved.');

            return $this->redirectToRoute('app_settings_appearance');
        }

        return $this->render('settings/appearance.html.twig', ['form' => $form]);
    }

    #[Route('/data', name: 'data', methods: ['GET'])]
    #[IsGranted(PasswordConfirmation::CONFIRMED)]
    public function data(): Response
    {
        return $this->render('settings/data.html.twig');
    }

    #[Route('/data', name: 'data_download', methods: ['POST'])]
    #[IsGranted(PasswordConfirmation::CONFIRMED)]
    #[IsCsrfTokenValid('download-data')]
    public function download(#[CurrentUser] User $user, DataExport $export): Response
    {
        $response = new JsonResponse($export->of($user), headers: ['Content-Disposition' => 'attachment; filename="syncura-my-data.json"', 'Cache-Control' => 'no-store']);

        return $response->setEncodingOptions(\JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /** Says first what will be deleted. */
    #[Route('/delete', name: 'delete', methods: ['GET'])]
    #[IsGranted(PasswordConfirmation::CONFIRMED)]
    public function confirmDelete(): Response
    {
        return $this->render('settings/delete.html.twig');
    }

    #[Route('/delete', name: 'delete_confirmed', methods: ['POST'])]
    #[IsGranted(PasswordConfirmation::CONFIRMED)]
    #[IsCsrfTokenValid('delete-account')]
    public function delete(#[CurrentUser] User $user, AccountDeleter $deleter, Security $security): Response
    {
        $deleter->delete($user);
        $security->logout(false);
        $this->addFlash('success', 'Your account and your data are deleted. Take care!');

        return $this->redirectToRoute('app_home');
    }
}
