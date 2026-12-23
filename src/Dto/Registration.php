<?php

declare(strict_types=1);

namespace App\Dto;

use App\Validator\NewPassword;
use Symfony\Component\Validator\Constraints as Assert;

/** What a visitor fills in to register. */
final class Registration
{
    #[Assert\NotBlank(message: 'Please enter your email address.')]
    #[Assert\Email(message: 'Please enter a valid email address.')]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[NewPassword]
    public ?string $password = null;
}
