<?php

declare(strict_types=1);

namespace App\Passkey;

use App\Entity\Passkey;
use App\Entity\User;
use App\Repository\PasskeyRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\Bundle\Service\WebauthnOptionsResponse;
use Webauthn\Bundle\Service\WebauthnResponseVerifier;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * Passkeys (WebAuthn): the browser asks for options, the device signs them, and we check the answer. The device always
 * checks the person (fingerprint, face or PIN), so a passkey also counts as the second login step.
 */
final readonly class PasskeyManager
{
    /** So an answer to one can't be used for the other. */
    private const ADD = 'add-passkey';
    private const LOG_IN = 'log-in';

    public function __construct(
        private WebauthnOptionsResponse $options,
        private WebauthnResponseVerifier $verifier,
        private PasskeyRepository $passkeys,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        #[Autowire('%app.passkey_domain%')]
        private string $domain,
    ) {
    }

    public function canAdd(User $user): bool
    {
        return $this->passkeys->count(['user' => $user]) < Passkey::MAX;
    }

    public function getAddOptions(User $user, Request $request): JsonResponse
    {
        $handle = ($this->passkeys->findOf($user)[0] ?? null)?->getUserHandle() ?? random_bytes(32);

        return $this->options->forCreation($this->domain, PublicKeyCredentialUserEntity::create($user->getEmail(), $handle, $user->getEmail()))
            ->withRpName('') // the domain; a name of our own is deprecated
            ->withScope(self::ADD)
            ->withAuthenticatorSelectionCriteria(AuthenticatorSelectionCriteria::create(
                userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
                residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED,
            ))
            ->build($request);
    }

    /** @throws \Throwable when the answer of the device is wrong */
    public function add(User $user, Request $request, string $name): Passkey
    {
        $record = $this->verifier->forAttestation($this->domain)
            ->withScope(self::ADD)
            ->withAllowedOrigins([$request->getSchemeAndHttpHost()])
            ->withSaveCredential(false)
            ->verify($request)->credentialRecord;
        if ($this->passkeys->findOneByRecord($record)) {
            throw new \DomainException('This passkey is already in use.');
        }
        $passkey = new Passkey($user, $name, $record, $this->clock->now());
        $this->entityManager->persist($passkey);
        $this->entityManager->flush();

        return $passkey;
    }

    /** The same for everybody: the device knows whose passkeys it has. */
    public function getLoginOptions(Request $request): JsonResponse
    {
        return $this->options->forRequest($this->domain)
            ->withScope(self::LOG_IN)
            ->withUserVerification(AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED)
            ->build($request);
    }

    /** @throws \Throwable when the answer of the device is wrong */
    public function logIn(Request $request): User
    {
        $record = $this->verifier->forAssertion($this->domain)
            ->withScope(self::LOG_IN)
            ->withAllowedOrigins([$request->getSchemeAndHttpHost()])
            ->verify($request)->credentialRecord;
        $passkey = $this->passkeys->findOneByRecord($record) ?? throw new \DomainException('Unknown passkey.');
        $passkey->used($record, $this->clock->now());
        $this->entityManager->flush();

        return $passkey->getUser();
    }
}
