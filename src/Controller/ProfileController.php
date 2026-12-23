<?php

declare(strict_types=1);

namespace App\Controller;

use App\Availability\AccountChanged;
use App\Consent\ConsentManager;
use App\Entity\Profile;
use App\Entity\User;
use App\Enum\ConsentType;
use App\Enum\Side;
use App\Form\ProfileType;
use App\Profile\ProfileCompleteness;
use App\Repository\ProfileRepository;
use App\Side\SideManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/** The user's own profile. There is no page that shows somebody else's. */
#[IsGranted('ROLE_USER')]
final class ProfileController extends AbstractController
{
    #[Route('/settings/profile', name: 'app_profile', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        #[CurrentUser] User $user,
        ProfileRepository $profiles,
        ProfileCompleteness $completeness,
        SideManager $sides,
        ConsentManager $consents,
        EntityManagerInterface $entityManager,
        EventDispatcherInterface $dispatcher,
    ): Response {
        $profile = $profiles->findOneFor($user);
        $isNew = null === $profile;
        $profile ??= new Profile($user);
        $soulmate = $sides->isOn($user, Side::Soulmate);
        $consent = $consents->has($user, ConsentType::SensitiveData);
        $form = $this->createForm(ProfileType::class, $profile, ['ask_gender' => $soulmate && $consent]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($isNew) {
                $entityManager->persist($profile);
            }
            $entityManager->flush();
            $dispatcher->dispatch(new AccountChanged($user));
            $this->addFlash('success', 'Your profile is saved.');

            return $this->redirectToRoute('app_profile');
        }

        return $this->render('settings/profile.html.twig', [
            'form' => $form,
            'complete' => $completeness->isCompleteForAll($user),
            'needs_consent' => $soulmate && !$consent,
            'closed_city' => !$isNew && !$profile->getCity()?->isOpen() ? $profile->getCity() : null,
        ]);
    }
}
