<?php

declare(strict_types=1);

namespace App\Passkey;

use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;

/** Not in the list of scheb_2fa.yaml: a login with a passkey doesn't need the code of the authenticator app too. */
final class PasskeyToken extends PostAuthenticationToken
{
}
