<?php

declare(strict_types=1);

namespace App\Availability;

use App\Consent\SensitiveConsentWithdrawn;
use App\Enum\Side;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class AvailabilityListener
{
    public function __construct(private Availability $availability)
    {
    }

    #[AsEventListener]
    public function onChange(AccountChanged $event): void
    {
        $this->availability->recheck($event->user);
    }

    /** Both sides, at once and without an email: the page already says that matching has stopped. */
    #[AsEventListener]
    public function onWithdrawal(SensitiveConsentWithdrawn $event): void
    {
        $this->availability->switchOff($event->user, ...Side::cases());
    }
}
