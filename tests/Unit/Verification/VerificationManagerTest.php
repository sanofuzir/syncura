<?php

declare(strict_types=1);

namespace App\Tests\Unit\Verification;

use App\Entity\User;
use App\Entity\Verification;
use App\Enum\VerificationStatus;
use App\Repository\VerificationRepository;
use App\Tests\Support\ProdKernel;
use App\Tests\Support\UnitTester;
use App\Verification\FakeVerificationProvider;
use App\Verification\NoFakeProviderInProdPass;
use App\Verification\NoVerificationProvider;
use App\Verification\VerificationManager;
use App\Verification\VerificationProvider;
use App\Verification\VerificationUnavailable;
use Codeception\Test\Unit;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class VerificationManagerTest extends Unit
{
    protected UnitTester $tester;
    private MockClock $clock;
    private User $user;

    protected function _before(): void
    {
        $this->clock = new MockClock('2026-12-22 12:00');
        $this->user = $this->tester->haveUser();
    }

    public function testVerifiedLastsTwelveMonthsOrUntilTheProvidersDate(): void
    {
        $manager = $this->manager();
        $manager->start($this->user);
        $this->assertSame(VerificationStatus::Pending, $manager->getStatus($this->user));
        $manager->finish($this->latest(), VerificationStatus::Verified);
        $this->clock->modify('2027-12-22 11:59');
        $this->assertTrue($manager->isVerified($this->user));
        $this->clock->modify('2027-12-22 12:00');
        $this->assertSame(VerificationStatus::Expired, $manager->getStatus($this->user));

        $manager->start($this->user);
        $manager->finish($this->latest(), VerificationStatus::Verified, new \DateTimeImmutable('2028-01-01'));
        $this->clock->modify('2028-01-01 00:00');
        $this->assertFalse($manager->isVerified($this->user));
    }

    public function testThreeTriesWithADayBetweenThem(): void
    {
        $manager = $this->manager();
        for ($try = 1; $try <= 3; ++$try) {
            $this->assertTrue($manager->canStart($this->user), "try $try");
            $manager->start($this->user);
            $manager->finish($this->latest(), VerificationStatus::Rejected);
            $this->clock->modify('+23 hours');
            $this->assertFalse($manager->canStart($this->user), 'too early');
            $this->clock->modify('+1 hour');
        }
        $this->assertTrue($manager->needsAdmin($this->user));
        $this->expectException(\DomainException::class);
        $manager->start($this->user);
    }

    public function testAResultNeverChangesLater(): void
    {
        $manager = $this->manager();
        $manager->start($this->user);
        $manager->finish($this->latest(), VerificationStatus::Rejected);
        $manager->finish($this->latest(), VerificationStatus::Verified);
        $this->assertSame(VerificationStatus::Rejected, $manager->getStatus($this->user));
    }

    public function testANewStartClosesTheOpenTry(): void
    {
        $manager = $this->manager();
        $manager->start($this->user);
        $first = $this->latest();
        $manager->start($this->user);
        $this->assertSame(VerificationStatus::Expired, $first->getStatus());
        $manager->finish($first, VerificationStatus::Verified);
        $this->assertFalse($manager->isVerified($this->user));
    }

    public function testNothingIsSavedWhenTheProviderFails(): void
    {
        $manager = $this->manager(new NoVerificationProvider());
        try {
            $manager->start($this->user);
            $this->fail('the provider is not available');
        } catch (VerificationUnavailable) {
            $this->assertNull($this->latest());
        }
    }

    public function testProductionHasNoFakeProvider(): void
    {
        $this->assertFalse(ProdKernel::get()->getContainer()->has(FakeVerificationProvider::class));

        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'prod');
        (new NoFakeProviderInProdPass())->process($container);
        $container->register(VerificationProvider::class, FakeVerificationProvider::class);
        $this->expectExceptionMessage('must never be used in production');
        (new NoFakeProviderInProdPass())->process($container);
    }

    private function latest(): ?Verification
    {
        return $this->tester->grabService(VerificationRepository::class)->findLatest($this->user);
    }

    private function manager(?VerificationProvider $provider = null): VerificationManager
    {
        return new VerificationManager(
            $provider ?? $this->tester->grabService(VerificationProvider::class),
            $this->tester->grabService(VerificationRepository::class),
            $this->tester->grabService(EntityManagerInterface::class),
            $this->clock,
            new EventDispatcher(),
        );
    }
}
