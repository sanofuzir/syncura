<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Tests\Support\UnitTester;
use Codeception\Test\Unit;
use Symfony\Component\HttpFoundation\Session\Storage\MockFileSessionStorageFactory;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Validator\Constraints\NotCompromisedPassword;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Since Symfony 8.2 these test settings are framework defaults (framework.test: true),
 * so the config no longer sets them. These tests fail if a config change turns them off.
 */
final class TestEnvironmentTest extends Unit
{
    protected UnitTester $tester;

    public function testSessionsUseMockStorage(): void
    {
        $this->assertInstanceOf(
            MockFileSessionStorageFactory::class,
            $this->tester->grabService('session.storage.factory'),
        );
    }

    public function testCompromisedPasswordCheckMakesNoHttpCall(): void
    {
        /** @var ValidatorInterface $validator */
        $validator = $this->tester->grabService(ValidatorInterface::class);

        // 'password' is in every breach list: a violation would mean the real API was called.
        $this->assertCount(0, $validator->validate('password', new NotCompromisedPassword()));
    }

    public function testPasswordHashingUsesTheLowestCost(): void
    {
        /** @var PasswordHasherFactoryInterface $factory */
        $factory = $this->tester->grabService(PasswordHasherFactoryInterface::class);
        $hash = $factory->getPasswordHasher('Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface')->hash('secret');

        // bcrypt hashes start with $2y$<cost>$; argon2 hashes contain m=<memory>,t=<time>.
        $this->assertMatchesRegularExpression('/^\$2y\$04\$|m=8,t=1|m=10,t=3/', $hash);
    }
}
