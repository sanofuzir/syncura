<?php

declare(strict_types=1);

namespace App\Controller;

use App\Availability\Availability;
use App\Entity\User;
use App\Enum\Side;
use App\Form\ChooseSidesType;
use App\Side\SideManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
final class SideController extends AbstractController
{
    public function __construct(private readonly SideManager $sides)
    {
    }

    /** The first question after registration (App\EventListener\AccountGateListener). */
    #[Route('/welcome', name: 'app_welcome', methods: ['GET', 'POST'])]
    public function welcome(Request $request, #[CurrentUser] User $user): Response
    {
        if ($this->sides->hasChosen($user)) {
            return $this->redirectToRoute('app_sides');
        }
        $form = $this->createForm(ChooseSidesType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->sides->choose($user, $form->get('sides')->getData());

            return $this->redirectToRoute('app_dashboard');
        }

        return $this->render('side/welcome.html.twig', ['form' => $form]);
    }

    #[Route('/settings/sides', name: 'app_sides', methods: ['GET'])]
    public function settings(#[CurrentUser] User $user): Response
    {
        return $this->render('settings/sides.html.twig', ['sides' => Side::cases(), 'active' => $this->sides->getActive($user)]);
    }

    /** The user's own page of a side. Never says whether somebody was found. */
    #[Route('/{side}', name: 'app_side', requirements: ['side' => new EnumRequirement(Side::class)], methods: ['GET'])]
    public function show(Side $side, #[CurrentUser] User $user, Availability $availability): Response
    {
        if (!$this->sides->isOn($user, $side)) {
            return $this->redirectToRoute('app_sides');
        }

        return $this->render('side/show.html.twig', [
            'side' => $side,
            'on' => $availability->isAvailable($user, $side),
            'missing' => $availability->getMissing($user, $side),
        ]);
    }

    #[Route('/{side}/available', name: 'app_available', requirements: ['side' => new EnumRequirement(Side::class)], defaults: ['on' => true], methods: ['POST'])]
    #[Route('/{side}/unavailable', name: 'app_unavailable', requirements: ['side' => new EnumRequirement(Side::class)], defaults: ['on' => false], methods: ['POST'])]
    #[IsCsrfTokenValid('availability')]
    public function available(Side $side, bool $on, #[CurrentUser] User $user, Availability $availability): Response
    {
        if (!$on) {
            $availability->switchOff($user, $side);
            $this->addFlash('success', 'You’re not available for a match now.');
        } elseif ($availability->switchOn($user, $side)) {
            $this->addFlash('success', 'You’re available for a match.');
        } else {
            $this->addFlash('warning', 'Something is still missing.');
        }

        return $this->redirectToRoute('app_side', ['side' => $side->value]);
    }

    #[Route('/{side}/on', name: 'app_side_on', requirements: ['side' => new EnumRequirement(Side::class)], defaults: ['on' => true], methods: ['POST'])]
    #[Route('/{side}/off', name: 'app_side_off', requirements: ['side' => new EnumRequirement(Side::class)], defaults: ['on' => false], methods: ['POST'])]
    #[IsCsrfTokenValid('side')]
    public function switch(Side $side, bool $on, #[CurrentUser] User $user, TranslatorInterface $translator): Response
    {
        $this->sides->switch($user, $side, $on);
        $this->addFlash('success', $translator->trans($on ? '{side} is on.' : '{side} is off.', ['{side}' => $side->label()]));

        return $this->redirectToRoute('app_sides');
    }
}
