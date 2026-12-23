<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/** A date of birth of someone aged 18 or over (App\Age\AgeRule). */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class Adult extends Constraint
{
    public string $tooYoungMessage = 'SynCura is only for people aged 18 or over.';
    public string $invalidMessage = 'Please enter a valid date of birth.';
}
