<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Theme;
use App\Enum\UserStatus;
use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * An account. The id must never appear in an address that other users can see.
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Always lower case. Compared exactly: MySQL's default would treat "jose" and "josé" as the same address. */
    #[ORM\Column(length: 180, unique: true, options: ['collation' => 'utf8mb4_bin'])]
    private string $email;

    /** @var list<string> */
    #[ORM\Column]
    private array $roles = [];

    #[ORM\Column]
    private string $password = '';

    #[ORM\Column]
    private bool $emailVerified = false;

    #[ORM\Column(length: 20)]
    private UserStatus $status = UserStatus::Active;

    /** What the user stated at registration; only an admin can change it. The proof comes from Verita. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateOfBirth;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    /** When the user was told that matching stops without a login. Starts again at every login. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $inactivityWarnedAt = null;

    /** By an admin or a report (App\Account\AccountModerator). */
    #[ORM\Column(options: ['default' => false])]
    private bool $matchingPaused = false;

    /** Emails about the account and its security always go out. */
    #[ORM\Column(options: ['default' => true])]
    private bool $eventEmails = true;

    /** Small tasks around events (App\Challenge\ChallengeManager). */
    #[ORM\Column(options: ['default' => true])]
    private bool $challenges = true;

    #[ORM\Column(options: ['default' => false])]
    private bool $harderChallenges = false;

    /** Waits until the link sent to it is opened (App\Account\EmailChange). */
    #[ORM\Column(length: 180, nullable: true)]
    private ?string $newEmail = null;

    #[ORM\Column(length: 10, options: ['default' => 'device'])]
    private Theme $theme = Theme::Device;

    /** Null: like the browser, and English in emails. */
    #[ORM\Column(length: 5, nullable: true)]
    private ?string $locale = null;

    /** Of the authenticator app, encrypted (App\TwoFactor\SecretCipher). Null: two-step login is off. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $twoFactorSecret = null;

    /** @var list<string>|null hashes of the ones not used yet (App\TwoFactor\RecoveryCodes) */
    #[ORM\Column(nullable: true)]
    private ?array $recoveryCodes = null;

    /** Made-up user of the local demo data (App\Dev). Never true in production. */
    #[ORM\Column]
    private bool $demo = false;

    public function __construct(string $email, \DateTimeImmutable $dateOfBirth, \DateTimeImmutable $createdAt)
    {
        $this->email = self::normalizeEmail($email);
        $this->dateOfBirth = $dateOfBirth;
        $this->createdAt = $createdAt;
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function __toString(): string
    {
        return $this->email;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function isMatchingPaused(): bool
    {
        return $this->matchingPaused;
    }

    public function setMatchingPaused(bool $paused): void
    {
        $this->matchingPaused = $paused;
    }

    public function wantsEventEmails(): bool
    {
        return $this->eventEmails;
    }

    public function setEventEmails(bool $eventEmails): void
    {
        $this->eventEmails = $eventEmails;
    }

    public function wantsChallenges(): bool
    {
        return $this->challenges;
    }

    public function setChallenges(bool $challenges): void
    {
        $this->challenges = $challenges;
    }

    public function wantsHarderChallenges(): bool
    {
        return $this->harderChallenges;
    }

    public function setHarderChallenges(bool $harderChallenges): void
    {
        $this->harderChallenges = $harderChallenges;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getNewEmail(): ?string
    {
        return $this->newEmail;
    }

    public function setNewEmail(string $email): void
    {
        $this->newEmail = self::normalizeEmail($email);
    }

    /** The link sent to it stops working. */
    public function forgetNewEmail(): void
    {
        $this->newEmail = null;
    }

    /** Only through App\Account\EmailChange. */
    public function useNewEmail(): void
    {
        $this->email = $this->newEmail ?? $this->email;
        $this->newEmail = null;
        $this->emailVerified = true; // the link proves that the address is theirs
    }

    public function hasTwoFactor(): bool
    {
        return null !== $this->twoFactorSecret;
    }

    public function getTwoFactorSecret(): ?string
    {
        return $this->twoFactorSecret;
    }

    /** Only through App\TwoFactor\AuthenticatorApp. */
    public function setTwoFactorSecret(?string $encrypted): void
    {
        $this->twoFactorSecret = $encrypted;
    }

    /** @return list<string> hashes */
    public function getRecoveryCodes(): array
    {
        return $this->recoveryCodes ?? [];
    }

    /** @param list<string> $hashes */
    public function setRecoveryCodes(array $hashes): void
    {
        $this->recoveryCodes = $hashes ?: null;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(?string $locale): void
    {
        $this->locale = $locale;
    }

    public function getTheme(): Theme
    {
        return $this->theme;
    }

    public function setTheme(Theme $theme): void
    {
        $this->theme = $theme;
    }

    public function getUserIdentifier(): string
    {
        \assert('' !== $this->email);

        return $this->email;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    public function isAdmin(): bool
    {
        return \in_array('ROLE_ADMIN', $this->roles, true);
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $hash): static
    {
        $this->password = $hash;

        return $this;
    }

    public function isEmailVerified(): bool
    {
        return $this->emailVerified;
    }

    public function setEmailVerified(bool $verified): static
    {
        $this->emailVerified = $verified;

        return $this;
    }

    public function getStatus(): UserStatus
    {
        return $this->status;
    }

    public function isBlocked(): bool
    {
        return UserStatus::Blocked === $this->status;
    }

    public function setStatus(UserStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getDateOfBirth(): \DateTimeImmutable
    {
        return $this->dateOfBirth;
    }

    /** Only for admins, through App\Account\AccountModerator. */
    public function changeDateOfBirth(\DateTimeImmutable $dateOfBirth): void
    {
        $this->dateOfBirth = $dateOfBirth;
    }

    public function isDemo(): bool
    {
        return $this->demo;
    }

    public function setDemo(bool $demo): static
    {
        $this->demo = $demo;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastLoginAt(): ?\DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function setLastLoginAt(\DateTimeImmutable $at): static
    {
        $this->lastLoginAt = $at;
        $this->inactivityWarnedAt = null;

        return $this;
    }

    public function getInactivityWarnedAt(): ?\DateTimeImmutable
    {
        return $this->inactivityWarnedAt;
    }

    public function setInactivityWarnedAt(\DateTimeImmutable $at): void
    {
        $this->inactivityWarnedAt = $at;
    }

    /**
     * The session keeps only a checksum of the password hash: enough to end it when the password changes.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = hash('crc32c', $this->password);

        return $data;
    }
}
