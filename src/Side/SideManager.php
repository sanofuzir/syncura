<?php

declare(strict_types=1);

namespace App\Side;

use App\Entity\User;
use App\Entity\UserSide;
use App\Enum\Side;
use App\Repository\UserSideRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Which sides a user uses. One account can use both, each is switched on separately. */
final readonly class SideManager
{
    public function __construct(private UserSideRepository $sides, private EntityManagerInterface $entityManager, private ClockInterface $clock)
    {
    }

    public function isOn(User $user, Side $side): bool
    {
        return $this->sides->findOneFor($user, $side)?->isEnabled() ?? false;
    }

    /** @return list<Side> */
    public function getActive(User $user): array
    {
        return array_values(array_filter(Side::cases(), fn (Side $side): bool => $this->isOn($user, $side)));
    }

    /** Whether the user answered the first question: which side(s) to start with. */
    public function hasChosen(User $user): bool
    {
        return 0 < $this->sides->count(['user' => $user]);
    }

    /** @param iterable<Side> $chosen the sides to start with; the others stay off */
    public function choose(User $user, iterable $chosen): void
    {
        $chosen = [...$chosen];
        foreach (Side::cases() as $side) {
            $this->set($user, $side, \in_array($side, $chosen, true));
        }
        $this->entityManager->flush();
    }

    /** What the user entered for a side stays when it is switched off. */
    public function switch(User $user, Side $side, bool $on): void
    {
        $this->set($user, $side, $on);
        $this->entityManager->flush();
    }

    private function set(User $user, Side $side, bool $on): void
    {
        $record = $this->sides->findOneFor($user, $side);
        if (!$record) {
            $record = new UserSide($user, $side, $this->clock->now());
            $this->entityManager->persist($record);
        }
        $record->setEnabled($on, $this->clock->now());
    }
}
