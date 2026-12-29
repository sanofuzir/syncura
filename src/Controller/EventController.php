<?php

declare(strict_types=1);

namespace App\Controller;

use App\Challenge\ChallengeManager;
use App\Entity\ChallengeSuggestion;
use App\Entity\Event;
use App\Entity\EventAnswer;
use App\Entity\User;
use App\Enum\NotificationType;
use App\Event\EventAccess;
use App\Event\EventAnswers;
use App\Meeting\MeetingManager;
use App\Repository\EventAnswerRepository;
use App\Repository\NotificationRepository;
use App\Security\VerifiedAdultVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class EventController extends AbstractController
{
    public function __construct(private readonly EventAccess $access, private readonly EventAnswers $answers, private readonly MeetingManager $meetings)
    {
    }

    #[Route('/events', name: 'app_events', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, EventAnswerRepository $answers): Response
    {
        $going = array_map(static fn (EventAnswer $answer): ?int => $answer->getEvent()->getId(), $answers->findBy(['user' => $user, 'going' => true]));

        return $this->render('event/index.html.twig', ['city' => $this->access->getCity($user), 'events' => $this->access->findComing($user), 'going' => $going]);
    }

    /** The same page for everybody who can see the event: nothing else here may depend on a match. */
    #[Route('/events/{id<\d+>}', name: 'app_event', methods: ['GET'])]
    public function show(Event $event, #[CurrentUser] User $user, EventAnswerRepository $repository, NotificationRepository $notifications, ChallengeManager $challenges): Response
    {
        if (!$this->access->canSee($user, $event)) {
            throw $this->createNotFoundException();
        }

        return $this->render('event/show.html.twig', [
            'event' => $event,
            'answer' => $answer = $repository->findOneFor($user, $event),
            // The one thing here that depends on a match, and only for the person it was sent to.
            'fallen_through' => $answer?->isGoing() && $this->answers->canAnswer($event) && \in_array($event->getId(), $notifications->findEventIds($user, NotificationType::FallenThrough), true),
            'question_open' => $this->meetings->isOpenFor($user, $event),
            // Everybody who is going has them, matched or not.
            'challenges' => array_values(array_filter($challenges->findVisible($user), static fn (ChallengeSuggestion $challenge): bool => null === $challenge->getMatch() && $challenge->getEvent() === $event)),
            'can_answer' => $this->answers->canAnswer($event),
        ]);
    }

    #[Route('/events/{id<\d+>}/answer', name: 'app_event_answer', methods: ['POST'])]
    #[IsCsrfTokenValid('answer')]
    public function answer(Event $event, Request $request, #[CurrentUser] User $user, #[Target('event_answers')] RateLimiterFactoryInterface $limiter): Response
    {
        if (!$limiter->create((string) $user->getId())->consume()->isAccepted()) {
            throw new TooManyRequestsHttpException();
        }
        if (!$this->access->canSee($user, $event)) {
            throw $this->createNotFoundException();
        }
        $going = $request->request->getBoolean('going');
        if ($going) {
            // Only verified adults meet here. Anybody can say no.
            $this->denyAccessUnlessGranted(VerifiedAdultVoter::VERIFIED_ADULT);
        }
        if ($this->answers->canAnswer($event)) {
            $this->answers->answer($user, $event, $going);
            $this->addFlash('success', $going ? 'Great, enjoy the event!' : 'Thanks, we’ve saved your answer.');
        } else {
            $this->addFlash('warning', 'It’s too late to change your answer.');
        }

        return $this->redirectToRoute('app_event', ['id' => $event->getId()]);
    }
}
