<?php

declare(strict_types=1);

namespace App\Passkey;

use App\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Logs in with a passkey (assets/passkeys.js). Answers in JSON. */
final class PasskeyAuthenticator extends AbstractAuthenticator
{
    use TargetPathTrait;

    public function __construct(
        private readonly PasskeyManager $passkeys,
        private readonly UrlGeneratorInterface $urls,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function supports(Request $request): bool
    {
        return 'app_login_passkey' === $request->attributes->get('_route');
    }

    public function authenticate(Request $request): Passport
    {
        try {
            $user = $this->passkeys->logIn($request);
        } catch (\Throwable $e) {
            throw new CustomUserMessageAuthenticationException('This passkey didn’t work. Try again or use your password.', previous: $e);
        }

        return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), static fn (): User => $user));
    }

    public function createToken(Passport $passport, string $firewallName): TokenInterface
    {
        return new PasskeyToken($passport->getUser(), $firewallName, $passport->getUser()->getRoles());
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response
    {
        return new JsonResponse(['url' => $this->getTargetPath($request->getSession(), $firewallName) ?? $this->urls->generate('app_dashboard')]);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return new JsonResponse(['error' => $this->translator->trans($exception->getMessageKey(), $exception->getMessageData(), 'security')], Response::HTTP_UNAUTHORIZED);
    }
}
