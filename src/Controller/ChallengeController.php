<?php

declare(strict_types=1);

namespace App\Controller;

use App\Challenge\ChallengeManager;
use App\Entity\User;
use App\Enum\ChallengeAnswer;
use App\Form\ChallengeSettingsType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** The challenges themselves are on the dashboard, the page of the event and "People you met". */
#[IsGranted('ROLE_USER')]
final class ChallengeController extends AbstractController
{
    /** Only one's own, and only while it is shown somewhere. */
    #[Route('/challenges/{id<\d+>}/answer', name: 'app_challenge_answer', methods: ['POST'])]
    #[IsCsrfTokenValid('challenge')]
    public function answer(int $id, Request $request, #[CurrentUser] User $user, ChallengeManager $challenges): Response
    {
        $suggestion = array_find($challenges->findVisible($user), static fn ($suggestion): bool => $suggestion->getId() === $id);
        $answer = ChallengeAnswer::tryFrom($request->request->getString('answer'));
        if (!$suggestion || !$answer) {
            throw $this->createNotFoundException();
        }
        if ($challenges->answer($suggestion, $answer)) {
            if (ChallengeAnswer::Done === $answer) {
                $this->addFlash('success', 'Well done!');
            }
        } else {
            $this->addFlash('warning', 'There is no other challenge right now.');
        }

        return $suggestion->getMatch()
            ? $this->redirectToRoute('app_met', ['_fragment' => 'challenges'])
            : $this->redirectToRoute('app_event', ['id' => $suggestion->getEvent()->getId(), '_fragment' => 'challenges']);
    }

    #[Route('/settings/challenges', name: 'app_settings_challenges', methods: ['GET', 'POST'])]
    public function settings(Request $request, #[CurrentUser] User $user, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(ChallengeSettingsType::class, $user)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', 'Saved.');

            return $this->redirectToRoute('app_settings_challenges');
        }

        return $this->render('settings/challenges.html.twig', ['form' => $form]);
    }
}
