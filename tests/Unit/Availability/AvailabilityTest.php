<?php

declare(strict_types=1);

namespace App\Tests\Unit\Availability;

use App\Availability\Availability;
use App\Entity\Consent;
use App\Entity\User;
use App\Enum\ConsentType;
use App\Enum\Requirement;
use App\Enum\Side;
use App\Enum\UserStatus;
use App\Repository\ProfileRepository;
use App\Repository\SearchCriteriaRepository;
use App\Repository\VerificationRepository;
use App\Side\SideManager;
use App\Tests\Support\UnitTester;
use Codeception\Attribute\DataProvider;
use Codeception\Test\Unit;
use Doctrine\ORM\EntityManagerInterface;

final class AvailabilityTest extends Unit
{
    protected UnitTester $tester;

    #[DataProvider('conditions')]
    public function testEveryConditionCounts(Requirement $lost, Side $side = Side::Soulmate): void
    {
        $user = $this->tester->haveReadyUser($side);
        $availability = $this->tester->grabService(Availability::class);
        $this->assertSame([], $availability->getMissing($user, $side));
        $this->assertTrue($availability->switchOn($user, $side));
        $this->assertTrue($availability->isAvailable($user, $side));

        $this->lose($lost, $user, $side);
        $this->tester->grabService(EntityManagerInterface::class)->flush();
        $this->assertSame([$lost], $availability->getMissing($user, $side));
        $this->assertFalse($availability->isAvailable($user, $side));

        $availability->recheck($user);
        $availability->recheck($user);
        $this->assertFalse($availability->isSwitchedOn($user, $side));
        $this->assertFalse($availability->switchOn($user, $side));
        if (Requirement::SideOn !== $lost) { // that the user did themselves
            $emails = $this->tester->grabQueuedEmails($user->getEmail());
            $this->assertCount(1, $emails);
            $this->assertStringContainsString($lost->reason(), html_entity_decode((string) $emails[0]->getHtmlBody(), \ENT_QUOTES | \ENT_HTML5));
        }
    }

    /** @return iterable<string, array{0: Requirement, 1?: Side}> */
    public static function conditions(): iterable
    {
        foreach (Requirement::cases() as $requirement) {
            if (Requirement::NotPaused !== $requirement) { // see testAPauseChangesNothingTheUserSet()
                yield $requirement->value => [$requirement];
            }
        }
        yield 'Orbit without criteria' => [Requirement::Criteria, Side::Orbit];
    }

    public function testAPauseChangesNothingTheUserSet(): void
    {
        $user = $this->tester->haveReadyUser(Side::Orbit);
        $availability = $this->tester->grabService(Availability::class);
        $availability->switchOn($user, Side::Orbit);
        $user->setMatchingPaused(true);
        $this->assertSame([Requirement::NotPaused], $availability->getMissing($user, Side::Orbit));
        $this->assertFalse($availability->isAvailable($user, Side::Orbit));
        $availability->recheck($user);
        $this->assertTrue($availability->isSwitchedOn($user, Side::Orbit));
        $this->assertSame([], $this->tester->grabQueuedEmails($user->getEmail()));
        $user->setMatchingPaused(false);
        $this->assertTrue($availability->isAvailable($user, Side::Orbit));
    }

    public function testOrbitNeedsNoSensitiveConsentAndNoGender(): void
    {
        $user = $this->tester->haveReadyUser(Side::Orbit);
        $this->profile($user)->setGender(null);
        $this->assertSame([], $this->tester->grabService(Availability::class)->getMissing($user, Side::Orbit));
    }

    public function testNobodyIsSwitchedOffWithoutTheWarning(): void
    {
        $user = $this->tester->haveReadyUser(Side::Orbit);
        $availability = $this->tester->grabService(Availability::class);
        $availability->switchOn($user, Side::Orbit);

        $user->setLastLoginAt(new \DateTimeImmutable('-52 days'));
        $availability->warnIfInactive($user);
        $this->assertSame([], $this->tester->grabQueuedSubjects($user->getEmail()));

        $user->setLastLoginAt(new \DateTimeImmutable('-90 days'));
        $availability->warnIfInactive($user);
        $availability->warnIfInactive($user);
        $availability->recheck($user);
        $this->assertSame(['Are you still looking?'], $this->tester->grabQueuedSubjects($user->getEmail()));
        $this->assertTrue($availability->isAvailable($user, Side::Orbit), 'a week to react');

        $user->setInactivityWarnedAt(new \DateTimeImmutable('-7 days'));
        $this->assertFalse($availability->isAvailable($user, Side::Orbit));
        $user->setLastLoginAt(new \DateTimeImmutable());
        $this->assertTrue($availability->isAvailable($user, Side::Orbit), 'a login starts the time again');
    }

    private function lose(Requirement $requirement, User $user, Side $side): void
    {
        match ($requirement) {
            Requirement::NotBlocked => $user->setStatus(UserStatus::Blocked),
            Requirement::NotPaused => $user->setMatchingPaused(true),
            Requirement::EmailConfirmed => $user->setEmailVerified(false),
            Requirement::Consents => $this->withdraw($user, ConsentType::Terms),
            Requirement::SideOn => $this->tester->grabService(SideManager::class)->switch($user, $side, false),
            Requirement::Adult => $user->changeDateOfBirth(new \DateTimeImmutable('-17 years')),
            Requirement::Verified => $this->tester->grabService(VerificationRepository::class)->findLatest($user)->expire(new \DateTimeImmutable('-1 minute')),
            Requirement::SensitiveConsent => $this->withdraw($user, ConsentType::SensitiveData),
            Requirement::Profile => $this->profile($user)->setGender(null),
            Requirement::OpenCity => $this->profile($user)->getCity()->setOpen(false),
            Requirement::Criteria => $this->tester->grabService(EntityManagerInterface::class)->remove($this->tester->grabService(SearchCriteriaRepository::class)->findOneFor($user, $side)),
            Requirement::Active => $user->setLastLoginAt(new \DateTimeImmutable('-61 days'))->setInactivityWarnedAt(new \DateTimeImmutable('-8 days')),
        };
    }

    private function withdraw(User $user, ConsentType $type): void
    {
        foreach ($this->tester->grabEntitiesFromRepository(Consent::class, ['user' => $user->getId(), 'type' => $type]) as $consent) {
            $consent->withdraw(new \DateTimeImmutable());
        }
    }

    private function profile(User $user): \App\Entity\Profile
    {
        return $this->tester->grabService(ProfileRepository::class)->findOneFor($user);
    }
}
