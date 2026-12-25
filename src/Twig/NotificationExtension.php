<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\Repository\NotificationRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

final readonly class NotificationExtension
{
    public function __construct(private Security $security, private NotificationRepository $notifications)
    {
    }

    /** For the menu. */
    #[AsTwigFunction('unread_notifications')]
    public function unreadNotifications(): int
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->notifications->countUnread($user) : 0;
    }
}
