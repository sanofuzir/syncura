<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\AdminLog;
use App\Entity\Report;
use App\Entity\User;
use App\Mail\AppMailer;
use App\Matching\MatchEnder;
use Doctrine\ORM\EntityManagerInterface;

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
    ) {
    }

    public function delete(User $user): void
    {
        $email = $user->getEmail();
        $this->entityManager->wrapInTransaction(function () use ($user, $email): void {
            $this->ender->endAllOf($user);
            if ($user->isBlocked()) {
                $this->blockedEmails->remember($email);
            }
            $this->entityManager->createQuery('UPDATE '.Report::class.' r SET r.text = NULL, r.note = NULL, r.code = NULL WHERE r.reporter = :user OR r.reported = :user')
                ->execute(['user' => $user]);
            $this->entityManager->createQuery('UPDATE '.AdminLog::class.' l SET l.reason = NULL WHERE l.user = :user')->execute(['user' => $user]);
            $this->entityManager->remove($user);
        });
        $this->mailer->send($email, 'Your account is deleted', 'email/account_deleted.html.twig');
    }
}
