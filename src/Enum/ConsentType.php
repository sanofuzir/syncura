<?php

declare(strict_types=1);

namespace App\Enum;

enum ConsentType: string
{
    case Terms = 'terms';
    /** Information, not an agreement: records which version the user was shown. */
    case Privacy = 'privacy';
    /** Explicit consent for data that can reveal e.g. sexual orientation (GDPR Art. 9). */
    case SensitiveData = 'sensitive_data';

    /** Change it when the text changes: users are then asked again. */
    public function currentVersion(): string
    {
        return match ($this) {
            self::Terms, self::Privacy, self::SensitiveData => 'draft-1',
        };
    }
}
