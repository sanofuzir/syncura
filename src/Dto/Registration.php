<?php

declare(strict_types=1);

namespace App\Dto;

use App\Validator\Adult;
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

    #[Assert\NotNull(message: 'Please enter your date of birth.')]
    #[Adult]
    public ?\DateTimeImmutable $dateOfBirth = null;

    #[Assert\IsTrue(message: 'Please tick the box to continue.')]
    public bool $agreeTerms = false;
}
