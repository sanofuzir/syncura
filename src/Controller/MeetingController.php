<?php

declare(strict_types=1);

namespace App\Controller;

use App\Challenge\ChallengeManager;
use App\Entity\Event;
use App\Entity\User;
use App\Form\MetCodesType;
use App\Meeting\ConfirmedMatches;
use App\Meeting\MeetingManager;
use App\Repository\EventAnswerRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
final class MeetingController extends AbstractController
{
    /** The same for everybody who was going to the event. */
    #[Route('/events/{id<\d+>}/met', name: 'app_event_met', methods: ['GET', 'POST'])]
    public function question(Event $event, Request $request, #[CurrentUser] User $user, MeetingManager $meetings, EventAnswerRepository $answers, #[Target('met_codes')] RateLimiterFactoryInterface $metCodesLimiter, TranslatorInterface $translator): Response
    {
        if (!$meetings->isOpenFor($user, $event)) {
            throw $this->createNotFoundException();
        }
        $form = $this->createForm(MetCodesType::class, $answers->findOneFor($user, $event)?->getMetCodes())->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if (!$metCodesLimiter->create((string) $user->getId())->consume()->isAccepted()) {
                $form->addError(new FormError($translator->trans('That was a lot of tries for one day. Please try again tomorrow.')));
            } elseif ($meetings->save($user, $event, $form->getData())) {
                return $this->redirectToRoute('app_met');
            } else {
                $this->addFlash('success', 'Thanks, we’ve saved your answer.');

                return $this->redirectToRoute('app_event', ['id' => $event->getId()]);
            }
        }

        return $this->render('meeting/question.html.twig', ['event' => $event, 'form' => $form]);
    }

    /** Only confirmed matches. In the menu of everybody, so the link says nothing. */
    #[Route('/met', name: 'app_met', methods: ['GET'])]
    public function log(#[CurrentUser] User $user, ConfirmedMatches $matches, ChallengeManager $manager): Response
    {
        $challenges = [];
        foreach ($manager->findVisible($user) as $challenge) {
            if ($match = $challenge->getMatch()) {
                $challenges[(string) $match->getReference()][] = $challenge;
            }
        }

        return $this->render('meeting/log.html.twig', ['people' => $matches->findFor($user), 'challenges' => $challenges]);
    }
}
