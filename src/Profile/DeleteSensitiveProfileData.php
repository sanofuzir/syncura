<?php

declare(strict_types=1);

namespace App\Profile;

use App\Consent\SensitiveConsentWithdrawn;
use App\Repository\ProfileRepository;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class DeleteSensitiveProfileData
{
    public function __construct(private ProfileRepository $profiles)
    {
    }

    public function __invoke(SensitiveConsentWithdrawn $event): void
    {
        $this->profiles->findOneFor($event->user)?->setGender(null);
    }
}
