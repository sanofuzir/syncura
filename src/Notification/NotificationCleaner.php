<?php

declare(strict_types=1);

namespace App\Notification;

use App\Repository\NotificationRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

#[AsCronTask('30 4 * * *', timezone: 'Europe/Ljubljana')]
final readonly class NotificationCleaner
{
    private const KEEP = '-90 days';

    public function __construct(private NotificationRepository $notifications, private ClockInterface $clock)
    {
    }

    public function __invoke(): void
    {
        $this->notifications->deleteBefore($this->clock->now()->modify(self::KEEP));
    }
}
