<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\Enum\Side;
use App\Side\SideManager;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

final readonly class SideExtension
{
    public function __construct(private Security $security, private SideManager $sides)
    {
    }

    /** @return list<Side> the sides the logged-in user has switched on, for the menu */
    #[AsTwigFunction('active_sides')]
    public function activeSides(): array
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->sides->getActive($user) : [];
    }
}
