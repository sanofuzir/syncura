<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Consent\ConsentManager;
use App\Consent\SensitiveConsentWithdrawn;
use App\Enum\ConsentType;
use App\Repository\ConsentRepository;
use App\Tests\Support\UnitTester;
use Codeception\Test\Unit;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Translation\LocaleSwitcher;

final class ConsentManagerTest extends Unit
{
    protected UnitTester $tester;

    public function testWithdrawalTellsTheRestOfTheApp(): void
    {
        $told = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(SensitiveConsentWithdrawn::class, static function (SensitiveConsentWithdrawn $event) use (&$told): void {
            $told[] = $event->user;
        });
        $entityManager = $this->tester->grabService(EntityManagerInterface::class);
        $manager = new ConsentManager($this->tester->grabService(ConsentRepository::class), $entityManager, $dispatcher, new MockClock(), new LocaleSwitcher('sl', []));
        $user = $this->tester->haveUser();

        $manager->give($user, ConsentType::SensitiveData);
        $entityManager->flush();
        $this->assertTrue($manager->has($user, ConsentType::SensitiveData));

        $manager->withdrawSensitiveData($user);
        $this->assertFalse($manager->has($user, ConsentType::SensitiveData));
        $this->assertSame([$user], $told);
    }
}
