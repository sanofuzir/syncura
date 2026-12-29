<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Side;
use App\Repository\PastPairRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * What stays of an old match without a confirmation: these two were already matched on this side, so never again. As
 * secret as the match was.
 */
#[ORM\Entity(repositoryClass: PastPairRepository::class)]
#[ORM\UniqueConstraint(fields: ['first', 'second', 'side'])]
class PastPair
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $first;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $second;
    #[ORM\Column(length: 10)]
    private Side $side;

    public function __construct(HiddenMatch $match)
    {
        [$this->first, $this->second] = $match->getUsers();
        $this->side = $match->getSide();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFirst(): User
    {
        return $this->first;
    }

    public function getSecond(): User
    {
        return $this->second;
    }

    public function getSide(): Side
    {
        return $this->side;
    }
}
