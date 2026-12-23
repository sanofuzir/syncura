<?php

declare(strict_types=1);

namespace App\Criteria;

use App\Consent\SensitiveConsentWithdrawn;
use App\Enum\Side;
use App\Repository\SearchCriteriaRepository;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/** The gender(s) looked for can reveal the user's sexual orientation. */
#[AsEventListener]
final readonly class DeleteSensitiveCriteria
{
    public function __construct(private SearchCriteriaRepository $criteria)
    {
    }

    public function __invoke(SensitiveConsentWithdrawn $event): void
    {
        $this->criteria->findOneFor($event->user, Side::Soulmate)?->setGenders([]);
    }
}
