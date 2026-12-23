<?php

declare(strict_types=1);

namespace App\Validator;

use App\Age\AgeRule;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class AdultValidator extends ConstraintValidator
{
    public function __construct(private readonly AgeRule $ageRule)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof Adult) {
            throw new UnexpectedTypeException($constraint, Adult::class);
        }
        if (null === $value) {
            return;
        }
        if (!$value instanceof \DateTimeImmutable) {
            throw new UnexpectedValueException($value, \DateTimeImmutable::class);
        }

        // The date itself is never part of the message or the violation's parameters.
        if (!$this->ageRule->isPlausible($value)) {
            $this->context->addViolation($constraint->invalidMessage);
        } elseif (!$this->ageRule->isAdult($value)) {
            $this->context->addViolation($constraint->tooYoungMessage);
        }
    }
}
