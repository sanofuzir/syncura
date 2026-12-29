<?php

declare(strict_types=1);

namespace App\Enum;

enum ContactTopic: string
{
    case Question = 'question';
    case Account = 'account';
    case Privacy = 'privacy';
    case Partner = 'partner';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Question => 'A question about SynCura',
            self::Account => 'A problem with my account',
            self::Privacy => 'My data and privacy',
            self::Partner => 'Events, venues or press',
            self::Other => 'Something else',
        };
    }
}
