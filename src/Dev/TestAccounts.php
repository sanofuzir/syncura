<?php

declare(strict_types=1);

namespace App\Dev;

use App\Consent\ConsentManager;
use App\Entity\Consent;
use App\Entity\User;
use App\Enum\ConsentType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Local accounts for browser tests, opened through /_dev/login/{name} (App\Controller\Dev\LoginController). Their
 * passwords are random and thrown away. Nothing of this exists in prod.
 */
#[When('dev')]
#[When('test')]
final readonly class TestAccounts
{
    /** Name => [email, roles] */
    public const ACCOUNTS = [
        'test-a' => ['test-a@example.com', []],
        'test-b' => ['test-b@example.com', []],
        'test-admin' => ['test-admin@example.com', ['ROLE_ADMIN']],
    ];

    public function __construct(
        private UserRepository $users,
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $hasher,
        private ConsentManager $consents,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Makes the accounts that don't exist yet. The others stay as they are.
     *
     * @return array<string, bool> name => whether it is new
     */
    public function create(): array
    {
        $created = [];
        foreach (self::ACCOUNTS as $name => [$email, $roles]) {
            $created[$name] = null === $this->find($name);
            if ($created[$name]) {
                $user = (new User($email, new \DateTimeImmutable('1990-05-15'), $this->clock->now()))->setRoles($roles)->setEmailVerified(true)->setDemo(true);
                $user->setPassword($this->hasher->hashPassword($user, bin2hex(random_bytes(32))));
                $this->entityManager->persist($user);
                $this->consents->give($user, ConsentType::Terms, ConsentType::Privacy);
            }
        }
        $this->entityManager->flush();

        return $created;
    }

    /** Removes the accounts with everything they entered. */
    public function remove(): void
    {
        $emails = array_column(self::ACCOUNTS, 0);
        $this->entityManager->createQuery('DELETE FROM '.Consent::class.' c WHERE c.user IN (SELECT u FROM '.User::class.' u WHERE u.email IN (:emails))')
            ->execute(['emails' => $emails]); // would stay otherwise
        $this->entityManager->createQuery('DELETE FROM '.User::class.' u WHERE u.email IN (:emails)')
            ->execute(['emails' => $emails]);
        $this->entityManager->clear();
    }

    public function find(string $name): ?User
    {
        return isset(self::ACCOUNTS[$name]) ? $this->users->findOneByEmail(self::ACCOUNTS[$name][0]) : null;
    }
}
