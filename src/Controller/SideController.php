<?php

declare(strict_types=1);

namespace App\Controller;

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

            return $this->redirectToRoute('app_home');
        }

        return $this->render('side/welcome.html.twig', ['form' => $form]);
    }

    #[Route('/settings/sides', name: 'app_sides', methods: ['GET'])]
    public function settings(#[CurrentUser] User $user): Response
    {
        return $this->render('settings/sides.html.twig', ['sides' => Side::cases(), 'active' => $this->sides->getActive($user)]);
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
