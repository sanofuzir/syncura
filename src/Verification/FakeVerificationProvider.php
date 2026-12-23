<?php

declare(strict_types=1);

namespace App\Verification;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * For dev and tests: a page with a button for each result (App\Controller\Dev\FakeVerificationController). The app
 * refuses to start with it in production (NoFakeProviderInProdPass).
 */
#[When('dev')]
#[When('test')]
#[AsAlias(VerificationProvider::class, when: ['dev', 'test'])]
final readonly class FakeVerificationProvider implements VerificationProvider
{
    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function createVerification(string $reference): string
    {
        return $this->urls->generate('_dev_verification', ['reference' => $reference]);
    }
}
