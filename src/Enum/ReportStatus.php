<?php

declare(strict_types=1);

namespace App\Enum;

enum ReportStatus: string
{
    case Open = 'open';
    case InReview = 'in_review';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::InReview => 'In review',
            self::Closed => 'Closed',
        };
    }
}
