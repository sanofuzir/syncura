<?php

declare(strict_types=1);

namespace App\Meeting;

use App\Entity\Event;
use App\Repository\EventAnswerRepository;

/** Personal codes to swap in person. Everybody who is going gets one, so having a code says nothing. */
final readonly class CodeGenerator
{
    public const LENGTH = 6;
    /** Without 0 O, 1 I L, 2 Z, 5 S, 8 B and U V, which look alike. */
    private const ALPHABET = 'ACDEFGHJKMNPQRTWXY34679';

    public function __construct(private EventAnswerRepository $answers)
    {
    }

    public function generate(Event $event): string
    {
        do {
            $code = '';
            for ($i = 0; $i < self::LENGTH; ++$i) {
                $code .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
            }
        } while ($this->answers->count(['event' => $event, 'code' => $code]));

        return $code;
    }

    /** What somebody typed, as it is saved: "abc-def" and "ABC DEF" are the same code. */
    public static function normalize(?string $code): string
    {
        return substr((string) preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $code)), 0, self::LENGTH);
    }
}
