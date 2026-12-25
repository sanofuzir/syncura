<?php

declare(strict_types=1);

namespace App\Safety;

use App\Account\AccountModerator;
use App\Entity\Event;
use App\Entity\Report;
use App\Entity\User;
use App\Entity\UserBlock;
use App\Enum\MatchEnd;
use App\Enum\ReportReason;
use App\Matching\MatchEnder;
use App\Meeting\CodeGenerator;
use App\Repository\EventAnswerRepository;
use App\Repository\HiddenMatchRepository;
use App\Repository\UserBlockRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Reports and blocks. Never tells the user whether a code belonged to somebody. */
final readonly class SafetyManager
{
    public function __construct(
        private EventAnswerRepository $answers,
        private UserBlockRepository $blocks,
        private HiddenMatchRepository $matches,
        private MatchEnder $ender,
        private AccountModerator $moderator,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /** Who has this code for this event; null when nobody has it, or when it is the user's own. */
    public function findByCode(User $user, Event $event, ?string $code): ?User
    {
        $code = CodeGenerator::normalize($code);
        $found = '' === $code ? null : $this->answers->findOneBy(['event' => $event, 'code' => $code])?->getUser();

        return $found === $user ? null : $found;
    }

    /** @param User|null $reported when known: from a confirmed match or by findByCode() */
    public function report(User $reporter, ReportReason $reason, ?string $text, ?Event $event, ?User $reported, ?string $code = null): void
    {
        $code = CodeGenerator::normalize($code);
        $this->entityManager->persist(new Report($reporter, $reason, $text, $this->clock->now(), $event, $reported, '' === $code ? null : $code));
        $this->entityManager->flush();
        if ($reported && $reason->pausesAtOnce() && !$reported->isMatchingPaused()) {
            $this->moderator->pauseMatching($reported, null, 'Report: '.$reason->label());
        }
    }

    public function block(User $blocker, User $blocked): void
    {
        if ($blocker === $blocked || $this->blocks->hasBlocked($blocker, $blocked)) {
            return;
        }
        $this->entityManager->persist(new UserBlock($blocker, $blocked, $this->clock->now()));
        $this->entityManager->flush();
        foreach ($this->matches->findActiveOf($blocker) as $match) {
            if ($match->getOther($blocker) === $blocked) {
                $this->ender->end($match, MatchEnd::Blocked);
            }
        }
    }
}
