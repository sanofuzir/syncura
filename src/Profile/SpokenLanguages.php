<?php

declare(strict_types=1);

namespace App\Profile;

/** The languages users can choose, as ISO 639-1 codes. */
final class SpokenLanguages
{
    private const CODES = [
        'sq', 'ar', 'bs', 'bg', 'zh', 'hr', 'cs', 'da', 'nl', 'en', 'et', 'fi', 'fr', 'de', 'el', 'hi', 'hu', 'it', 'ja',
        'lv', 'lt', 'mk', 'no', 'pl', 'pt', 'ro', 'ru', 'sr', 'sk', 'sl', 'es', 'sv', 'tr', 'uk',
    ];

    /** @return list<string> */
    public static function codes(): array
    {
        return self::CODES;
    }
}
