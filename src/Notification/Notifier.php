<?php

declare(strict_types=1);

namespace App\Notification;

use App\Entity\Attempt;
use App\Entity\Event;
use App\Entity\Notification;
use App\Entity\User;
use App\Enum\NotificationType;
use App\Mail\AppMailer;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Tells people about events: always in the app, most messages also by email if they want that. */
final readonly class Notifier
{
    /** The same for every message: other people can see it on a phone. */
    private const SUBJECT = 'An event for you on SynCura';

    public function __construct(
        private HintChooser $hints,
        private AppMailer $mailer,
        private UrlGeneratorInterface $urls,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /** Exactly the same message to both, at the same moment. */
    public function suggest(Attempt $attempt): void
    {
        [$hint, $interest] = $this->hints->choose($attempt);
        $now = $this->clock->now();
        $this->send(array_map(
            static fn (User $user): Notification => new Notification($user, NotificationType::Suggestion, $attempt->getEvent(), $now, $hint, $interest),
            $attempt->getMatch()->getUsers(),
        ));
    }

    /** @param array<User> $users everybody once */
    public function tell(NotificationType $type, Event $event, array $users): void
    {
        $now = $this->clock->now();
        $this->send(array_map(static fn (User $user): Notification => new Notification($user, $type, $event, $now), array_values($users)));
    }

    /** @param array<Notification> $notifications */
    private function send(array $notifications): void
    {
        // First all of them in the app, in one transaction: never only one of two people.
        array_map($this->entityManager->persist(...), $notifications);
        $this->entityManager->flush();
        foreach ($notifications as $notification) {
            $user = $notification->getUser();
            if ($notification->getType()->hasEmail() && $user->wantsEventEmails() && $user->isEmailVerified() && !$user->isBlocked()) {
                $this->mailer->send($user->getEmail(), self::SUBJECT, 'email/event.html.twig', [
                    'notification' => $notification,
                    'link' => $this->urls->generate('app_event', ['id' => $notification->getEvent()->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
                    'settings' => $this->urls->generate('app_settings_emails', [], UrlGeneratorInterface::ABSOLUTE_URL),
                ]);
            }
        }
    }
}
