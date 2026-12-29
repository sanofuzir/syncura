<?php

declare(strict_types=1);

namespace App\Enum;

enum Theme: string
{
    /** Follows the device. */
    case Device = 'device';
    case Light = 'light';
    case Dark = 'dark';

    public function label(): string
    {
        return match ($this) {
            self::Device => 'Same as my device',
            self::Light => 'Light',
            self::Dark => 'Dark',
        };
    }
}
