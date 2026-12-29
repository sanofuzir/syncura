<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What isn't kept for ever, and for how long. The only list of these times: App\Retention\DataCleaner follows it, and the
 * privacy policy has to say the same.
 */
enum Kept: string
{
    case UnconfirmedAccounts = 'unconfirmed_accounts';
    case ResetRequests = 'reset_requests';
    case Notifications = 'notifications';
    case EventAnswers = 'event_answers';
    case Challenges = 'challenges';
    /** With their attempts. The pair itself is remembered (App\Entity\PastPair). */
    case EndedMatches = 'ended_matches';
    case ClosedReports = 'closed_reports';
    case AdminLog = 'admin_log';
    case ConsentsWithoutAccount = 'consents_without_account';
    case BlockedEmails = 'blocked_emails';

    public function time(): string
    {
        return match ($this) {
            self::ResetRequests => '1 day',
            self::UnconfirmedAccounts => '7 days',
            self::Notifications => '6 months',
            self::EventAnswers, self::Challenges, self::EndedMatches, self::BlockedEmails => '12 months',
            self::ClosedReports, self::AdminLog => '24 months',
            self::ConsentsWithoutAccount => '5 years',
        };
    }

    /** What the time is counted from. */
    public function countedFrom(): string
    {
        return match ($this) {
            self::ResetRequests => 'the link stops working',
            self::UnconfirmedAccounts => 'registration, if the email address isn’t confirmed',
            self::Notifications, self::AdminLog => 'it was written',
            self::EventAnswers, self::Challenges => 'the end of the event',
            self::EndedMatches => 'the match ended without a confirmation',
            self::ClosedReports => 'the report was closed',
            self::ConsentsWithoutAccount => 'the account was deleted, or an earlier withdrawal',
            self::BlockedEmails => 'a blocked account was deleted',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::UnconfirmedAccounts => 'Unconfirmed accounts',
            self::ResetRequests => 'Password reset links',
            self::Notifications => 'Notifications',
            self::EventAnswers => 'Event answers',
            self::Challenges => 'Challenges people got, and what they did with them',
            self::EndedMatches => 'Ended matches and their attempts',
            self::ClosedReports => 'Closed reports',
            self::AdminLog => 'Admin log',
            self::ConsentsWithoutAccount => 'Consents of deleted accounts',
            self::BlockedEmails => 'Blocked email addresses',
        };
    }

    /** Older than this moment: delete. */
    public function limit(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify('-'.$this->time());
    }
}
