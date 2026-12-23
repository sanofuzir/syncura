<?php

declare(strict_types=1);

namespace App\Enum;

/** Answers to the optional questions about the user, and at the same time what others can prefer. */
enum Answer: string
{
    case SmokingNo = 'smoking:no';
    case SmokingSometimes = 'smoking:sometimes';
    case SmokingYes = 'smoking:yes';
    case ChildrenNo = 'children:no';
    case ChildrenYes = 'children:yes';
    case PetsNo = 'pets:no';
    case PetsYes = 'pets:yes';
    case Evenings = 'time:evenings';
    case Weekends = 'time:weekends';

    /** @return list<self> */
    public static function forQuestion(string $question): array
    {
        return array_values(array_filter(self::cases(), static fn (self $answer): bool => str_starts_with($answer->value, $question.':')));
    }

    /** @return list<self> */
    public static function for(Side $side): array
    {
        return array_merge(...array_map(self::forQuestion(...), Side::Soulmate === $side ? ['smoking', 'children', 'pets'] : ['time']));
    }

    /** As the user's own answer. */
    public function label(): string
    {
        return match ($this) {
            self::SmokingNo => 'I don’t smoke',
            self::SmokingSometimes => 'I smoke sometimes',
            self::SmokingYes => 'I smoke',
            self::ChildrenNo => 'I don’t have children',
            self::ChildrenYes => 'I have children',
            self::PetsNo => 'I don’t have pets',
            self::PetsYes => 'I have pets',
            self::Evenings => 'Weekday evenings',
            self::Weekends => 'Weekends',
        };
    }

    /** As a preference about somebody else. */
    public function preferenceLabel(): string
    {
        return match ($this) {
            self::SmokingNo => 'Doesn’t smoke',
            self::SmokingSometimes => 'Smokes sometimes',
            self::SmokingYes => 'Smokes',
            self::ChildrenNo => 'Has no children',
            self::ChildrenYes => 'Has children',
            self::PetsNo => 'Has no pets',
            self::PetsYes => 'Has pets',
            self::Evenings => 'Has time on weekday evenings',
            self::Weekends => 'Has time at weekends',
        };
    }
}
