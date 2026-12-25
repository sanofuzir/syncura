<?php

declare(strict_types=1);

namespace App\Availability;

use App\Age\AgeRule;
use App\Consent\ConsentManager;
use App\Entity\User;
use App\Enum\ConsentType;
use App\Enum\Requirement;
use App\Enum\Side;
use App\Mail\AppMailer;
use App\Profile\ProfileCompleteness;
use App\Repository\ProfileRepository;
use App\Repository\SearchCriteriaRepository;
use App\Repository\UserSideRepository;
use App\Side\SideManager;
use App\Verification\VerificationManager;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The switch "I'm available for a match", one for each side, and the only place that decides who may be matched.
 * Matching must ask isAvailable(): the switch alone isn't enough, because a condition can be lost at any moment.
 */
final readonly class Availability
{
    /** Without a login for this long nobody is matched any more. */
    private const INACTIVE_AFTER = '-60 days';
    /** The warning comes this long before. */
    private const WARN_AFTER = '-53 days';
    private const WARNED_FOR = '-7 days';

    public function __construct(
        private UserSideRepository $userSides,
        private SideManager $sides,
        private VerificationManager $verifications,
        private AgeRule $ageRule,
        private ConsentManager $consents,
        private ProfileRepository $profiles,
        private ProfileCompleteness $completeness,
        private SearchCriteriaRepository $criteria,
        private AppMailer $mailer,
        private UrlGeneratorInterface $urls,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /** @return list<Requirement> what is missing; empty: the user may switch it on */
    public function getMissing(User $user, Side $side): array
    {
        $profile = $this->profiles->findOneFor($user);
        $met = [
            Requirement::NotBlocked->value => !$user->isBlocked(),
            Requirement::NotPaused->value => !$user->isMatchingPaused(),
            Requirement::EmailConfirmed->value => $user->isEmailVerified(),
            Requirement::Consents->value => !$this->consents->needsRenewal($user),
            Requirement::SideOn->value => $this->sides->isOn($user, $side),
            Requirement::Adult->value => $this->ageRule->isAdult($user->getDateOfBirth()),
            Requirement::Verified->value => $this->verifications->isVerified($user),
            // Orbit saves nothing sensitive, so it works without this consent.
            Requirement::SensitiveConsent->value => Side::Soulmate !== $side || $this->consents->has($user, ConsentType::SensitiveData),
            Requirement::Profile->value => $this->completeness->isComplete($user, $side),
            Requirement::OpenCity->value => null === $profile || true === $profile->getCity()?->isOpen(),
            Requirement::Criteria->value => $this->criteria->findOneFor($user, $side)?->isComplete() ?? false,
            Requirement::Active->value => !$this->isInactive($user),
        ];

        return array_values(array_filter(Requirement::cases(), static fn (Requirement $requirement): bool => !$met[$requirement->value]));
    }

    /** Whether the user can be matched on this side right now. */
    public function isAvailable(User $user, Side $side): bool
    {
        return $this->isSwitchedOn($user, $side) && [] === $this->getMissing($user, $side);
    }

    public function isSwitchedOn(User $user, Side $side): bool
    {
        return $this->userSides->findOneFor($user, $side)?->isAvailable() ?? false;
    }

    /** @return bool whether it was allowed */
    public function switchOn(User $user, Side $side): bool
    {
        if ([] !== $this->getMissing($user, $side)) {
            return false;
        }
        $this->userSides->findOneFor($user, $side)?->setAvailable(true, $this->clock->now());
        $this->entityManager->flush();

        return true;
    }

    public function switchOff(User $user, Side ...$sides): void
    {
        foreach ($sides as $side) {
            $this->userSides->findOneFor($user, $side)?->setAvailable(false, $this->clock->now());
        }
        $this->entityManager->flush();
    }

    /** Switches off every side whose conditions are lost. The user gets one email with the reasons. A pause isn't one. */
    public function recheck(User $user): void
    {
        $lost = [];
        foreach (Side::cases() as $side) {
            if ($this->isSwitchedOn($user, $side) && $missing = array_values(array_filter($this->getMissing($user, $side), static fn (Requirement $requirement): bool => Requirement::NotPaused !== $requirement))) {
                $lost[$side->label()] = $missing;
            }
        }
        if ([] === $lost) {
            return;
        }
        $this->switchOff($user, ...array_filter(Side::cases(), static fn (Side $side): bool => isset($lost[$side->label()])));
        $this->mailer->send($user->getEmail(), 'You’re not available for a match any more', 'email/availability_off.html.twig', [
            'lost' => $lost,
            'link' => $this->urls->generate('app_dashboard', [], UrlGeneratorInterface::ABSOLUTE_URL),
        ]);
    }

    /** Tells a user who hasn't logged in for a long time that the switch goes off in a week. Once. */
    public function warnIfInactive(User $user): void
    {
        if (null !== $user->getInactivityWarnedAt() || $this->lastSeen($user) > $this->clock->now()->modify(self::WARN_AFTER)) {
            return;
        }
        $user->setInactivityWarnedAt($this->clock->now());
        $this->entityManager->flush();
        $this->mailer->send($user->getEmail(), 'Are you still looking?', 'email/inactivity_warning.html.twig', [
            'link' => $this->urls->generate('app_login', [], UrlGeneratorInterface::ABSOLUTE_URL),
        ]);
    }

    /** Only after the warning: nobody is switched off without it. */
    private function isInactive(User $user): bool
    {
        $now = $this->clock->now();

        return $this->lastSeen($user) <= $now->modify(self::INACTIVE_AFTER)
            && null !== $user->getInactivityWarnedAt() && $user->getInactivityWarnedAt() <= $now->modify(self::WARNED_FOR);
    }

    private function lastSeen(User $user): \DateTimeImmutable
    {
        return $user->getLastLoginAt() ?? $user->getCreatedAt();
    }
}
