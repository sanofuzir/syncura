<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/** The rules wherever a password is set. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class NewPassword extends Compound
{
    public const MIN_LENGTH = 12;

    protected function getConstraints(array $options): array
    {
        return [
            new Assert\Sequentially([
                new Assert\NotBlank(message: 'Please enter a password.'),
                new Assert\Length(min: self::MIN_LENGTH, max: 4096, minMessage: 'Your password must have at least {{ limit }} characters.'),
                // Switched off in tests. When the service can't be reached, the password is accepted.
                new Assert\NotCompromisedPassword(message: 'This password was in a data leak. Please choose another one.', skipOnError: true),
            ]),
        ];
    }
}
