<?php

declare(strict_types=1);

namespace App\Verification;

/** The provider can't start a check now. Nobody is verified because of an error. */
final class VerificationUnavailable extends \RuntimeException
{
}
