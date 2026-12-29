<?php

declare(strict_types=1);

namespace App\TwoFactor;

use App\Entity\User;
use Scheb\TwoFactorBundle\Security\TwoFactor\AuthenticationContextInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\DefaultTwoFactorFormRenderer;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\TwoFactorFormRendererInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\TwoFactorProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Twig\Environment;

/** Asks for the code after the password. The bundle's own provider would need the decrypted key in the User. */
#[AutoconfigureTag('scheb_two_factor.provider', ['alias' => 'app'])]
final readonly class AuthenticatorAppProvider implements TwoFactorProviderInterface
{
    public function __construct(private AuthenticatorApp $app, private Environment $twig)
    {
    }

    public function beginAuthentication(AuthenticationContextInterface $context): bool
    {
        $user = $context->getUser();

        return $user instanceof User && $user->hasTwoFactor();
    }

    public function needsPreparation(): bool
    {
        return false;
    }

    public function prepareAuthentication(object $user): void
    {
    }

    public function validateAuthenticationCode(object $user, #[\SensitiveParameter] string $authenticationCode): bool
    {
        return $user instanceof User && null !== $user->getTwoFactorSecret() && $this->app->isValid($user, $user->getTwoFactorSecret(), $authenticationCode);
    }

    public function getFormRenderer(): TwoFactorFormRendererInterface
    {
        return new DefaultTwoFactorFormRenderer($this->twig, 'security/two_factor.html.twig');
    }
}
