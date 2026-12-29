<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Event;
use App\Entity\HiddenMatch;
use App\Entity\User;
use App\Event\EventAccess;
use App\Form\BlockByCodeType;
use App\Form\ReportType;
use App\Meeting\ConfirmedMatches;
use App\Safety\SafetyManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

final class SafetyController extends AbstractController
{
    private const THANKS = 'Thank you, we’ll look into it.';
    /** Never says whether the code belonged to somebody. */
    private const BLOCKED = 'Thanks, we’ve saved it. If this person is on SynCura, we won’t match you with them.';

    public function __construct(private readonly SafetyManager $safety, #[Target('safety_forms')] private readonly RateLimiterFactoryInterface $safetyFormsLimiter, private readonly TranslatorInterface $translator)
    {
    }

    #[Route('/safety', name: 'app_safety', methods: ['GET'])]
    public function tips(): Response
    {
        return $this->render('safety/tips.html.twig');
    }

    #[Route('/events/{id<\d+>}/report', name: 'app_event_report', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function reportFromEvent(Event $event, Request $request, #[CurrentUser] User $user, EventAccess $access): Response
    {
        $this->checkEvent($access, $user, $event);
        $form = $this->createForm(ReportType::class)->handleRequest($request);
        if ($this->isAccepted($form, $user)) {
            $data = $form->getData();
            $person = $this->safety->findByCode($user, $event, $data['code']);
            $this->safety->report($user, $data['reason'], $data['text'], $event, $person, $data['code']);
            if ($data['block'] && $person) {
                $this->safety->block($user, $person);
            }
            $this->addFlash('success', self::THANKS);

            return $this->redirectToRoute('app_event', ['id' => $event->getId()]);
        }

        return $this->render('safety/report.html.twig', ['form' => $form, 'back' => $this->generateUrl('app_event', ['id' => $event->getId()])]);
    }

    #[Route('/events/{id<\d+>}/block', name: 'app_event_block', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function blockFromEvent(Event $event, Request $request, #[CurrentUser] User $user, EventAccess $access): Response
    {
        $this->checkEvent($access, $user, $event);
        $form = $this->createForm(BlockByCodeType::class)->handleRequest($request);
        if ($this->isAccepted($form, $user)) {
            $person = $this->safety->findByCode($user, $event, $form->getData()['code']);
            if ($person) {
                $this->safety->block($user, $person);
            }
            $this->addFlash('success', self::BLOCKED);

            return $this->redirectToRoute('app_event', ['id' => $event->getId()]);
        }

        return $this->render('safety/block.html.twig', ['form' => $form, 'name' => null, 'back' => $this->generateUrl('app_event', ['id' => $event->getId()])]);
    }

    #[Route('/met/{reference<[0-9a-f]{32}>}/report', name: 'app_met_report', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function reportMatch(string $reference, Request $request, #[CurrentUser] User $user, ConfirmedMatches $matches): Response
    {
        $person = $this->getMatch($matches, $user, $reference)->getOther($user);
        $form = $this->createForm(ReportType::class, null, ['with_code' => false])->handleRequest($request);
        if ($this->isAccepted($form, $user)) {
            $data = $form->getData();
            $this->safety->report($user, $data['reason'], $data['text'], null, $person);
            if ($data['block']) {
                $this->safety->block($user, $person);
            }
            $this->addFlash('success', self::THANKS);

            return $this->redirectToRoute('app_met');
        }

        return $this->render('safety/report.html.twig', ['form' => $form, 'back' => $this->generateUrl('app_met')]);
    }

    #[Route('/met/{reference<[0-9a-f]{32}>}/block', name: 'app_met_block', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function blockMatch(string $reference, Request $request, #[CurrentUser] User $user, ConfirmedMatches $matches): Response
    {
        $match = $this->getMatch($matches, $user, $reference);
        $form = $this->createForm(FormType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->safety->block($user, $match->getOther($user));
            $this->addFlash('success', 'Saved. We won’t match you with this person again.');

            return $this->redirectToRoute('app_met');
        }

        return $this->render('safety/block.html.twig', ['form' => $form, 'name' => $matches->getName($match, $user), 'back' => $this->generateUrl('app_met')]);
    }

    private function checkEvent(EventAccess $access, User $user, Event $event): void
    {
        if (!$access->canSee($user, $event)) {
            throw $this->createNotFoundException();
        }
    }

    private function getMatch(ConfirmedMatches $matches, User $user, string $reference): HiddenMatch
    {
        return $matches->findOne($user, $reference) ?? throw $this->createNotFoundException();
    }

    /**
     * Limited, so nobody can try out codes.
     *
     * @param FormInterface<mixed> $form
     */
    private function isAccepted(FormInterface $form, User $user): bool
    {
        if (!$form->isSubmitted() || !$form->isValid()) {
            return false;
        }
        if (!$this->safetyFormsLimiter->create((string) $user->getId())->consume()->isAccepted()) {
            $form->addError(new FormError($this->translator->trans('That was a lot of messages for one day. Please try again tomorrow. In an emergency call 112.')));

            return false;
        }

        return true;
    }
}
