<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\AdminLog;
use App\Entity\Consent;
use App\Entity\Report;
use App\Entity\User;
use App\Locale\Locales;
use App\Mail\AppMailer;
use App\Matching\MatchEnder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Deletes an account at once, with everything that belongs to it (the database cascades). What stays has no link to the
 * person and no text that could point to them: consents, reports and the admin log.
 */
final readonly class AccountDeleter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MatchEnder $ender,
        private BlockedEmails $blockedEmails,
        private AppMailer $mailer,
        private ClockInterface $clock,
    ) {
    }

    public function delete(User $user, bool $notify = true): void
    {
        $email = $user->getEmail();
        $locale = $user->getLocale() ?? Locales::DEFAULT;
        $this->entityManager->wrapInTransaction(function () use ($user, $email): void {
            $this->ender->endAllOf($user);
            if ($user->isBlocked()) {
                $this->blockedEmails->remember($email);
            }
            $this->entityManager->createQuery('UPDATE '.Report::class.' r SET r.text = NULL, r.note = NULL, r.code = NULL WHERE r.reporter = :user OR r.reported = :user')
                ->execute(['user' => $user]);
            $this->entityManager->createQuery('UPDATE '.AdminLog::class.' l SET l.reason = NULL WHERE l.user = :user')->execute(['user' => $user]);
            // The end of these consents: from now on they are only a proof, kept for the time in App\Enum\Kept.
            $this->entityManager->createQuery('UPDATE '.Consent::class.' c SET c.withdrawnAt = :now WHERE c.user = :user AND c.withdrawnAt IS NULL')
                ->execute(['now' => $this->clock->now(), 'user' => $user]);
            $this->entityManager->remove($user);
        });
        if ($notify) {
            $this->mailer->send($email, 'Your account is deleted', 'email/account_deleted.html.twig', locale: $locale);
        }
    }
}
