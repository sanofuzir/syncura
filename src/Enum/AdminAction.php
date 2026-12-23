<?php

declare(strict_types=1);

namespace App\Enum;

enum AdminAction: string
{
    case Block = 'block';
    case Unblock = 'unblock';
    case ChangeDateOfBirth = 'change_date_of_birth';
    case AllowVerification = 'allow_verification';

    public function label(): string
    {
        return match ($this) {
            self::Block => 'Blocked',
            self::Unblock => 'Unblocked',
            self::ChangeDateOfBirth => 'Date of birth changed',
            self::AllowVerification => 'Another verification allowed',
        };
    }
}
