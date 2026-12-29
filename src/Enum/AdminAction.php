<?php

declare(strict_types=1);

namespace App\Enum;

enum AdminAction: string
{
    case Block = 'block';
    case Unblock = 'unblock';
    case PauseMatching = 'pause_matching';
    case ResumeMatching = 'resume_matching';
    case ChangeDateOfBirth = 'change_date_of_birth';
    case AllowVerification = 'allow_verification';
    case SendChallenge = 'send_challenge';

    public function label(): string
    {
        return match ($this) {
            self::Block => 'Blocked',
            self::Unblock => 'Unblocked',
            self::PauseMatching => 'Matching paused',
            self::ResumeMatching => 'Matching resumed',
            self::ChangeDateOfBirth => 'Date of birth changed',
            self::AllowVerification => 'Another verification allowed',
            self::SendChallenge => 'Challenge sent',
        };
    }
}
