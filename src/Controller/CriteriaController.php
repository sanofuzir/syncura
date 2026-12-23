<?php

declare(strict_types=1);

namespace App\Controller;

use App\Availability\AccountChanged;
use App\Consent\ConsentManager;
use App\Criteria\CriteriaFactory;
use App\Entity\User;
use App\Enum\ConsentType;
use App\Enum\Side;
use App\Form\SearchCriteriaType;
use App\Repository\SearchCriteriaRepository;
use App\Side\SideManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[IsGranted('ROLE_USER')]
final class CriteriaController extends AbstractController
{
    #[Route('/{side}/criteria', name: 'app_criteria', requirements: ['side' => new EnumRequirement(Side::class)], methods: ['GET', 'POST'])]
    public function edit(
        Side $side,
        Request $request,
        #[CurrentUser] User $user,
        SideManager $sides,
        ConsentManager $consents,
        SearchCriteriaRepository $repository,
        CriteriaFactory $factory,
        EntityManagerInterface $entityManager,
        EventDispatcherInterface $dispatcher,
    ): Response {
        if (!$sides->isOn($user, $side)) {
            return $this->redirectToRoute('app_sides');
        }
        // Everything in Soulmate is about finding a partner, so nothing is saved there without the consent.
        if (Side::Soulmate === $side && !$consents->has($user, ConsentType::SensitiveData)) {
            return $this->render('side/criteria.html.twig', ['side' => $side, 'form' => null]);
        }
        $criteria = $repository->findOneFor($user, $side);
        $isNew = null === $criteria;
        $criteria ??= $factory->create($user, $side);
        $form = $this->createForm(SearchCriteriaType::class, $criteria, ['side' => $side]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($isNew) {
                $entityManager->persist($criteria);
            }
            $entityManager->flush();
            $dispatcher->dispatch(new AccountChanged($user));
            $this->addFlash('success', 'Your search is saved.');

            return $this->redirectToRoute('app_criteria', ['side' => $side->value]);
        }

        return $this->render('side/criteria.html.twig', ['side' => $side, 'form' => $form]);
    }
}
