<?php

declare(strict_types=1);

namespace App\Verification;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/** Stops the app from starting in any environment but dev and test when the fake provider is configured. */
final class NoFakeProviderInProdPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (\in_array($container->getParameter('kernel.environment'), ['dev', 'test'], true)) {
            return;
        }
        foreach ($container->getDefinitions() as $id => $definition) {
            if (!$definition->isAbstract() && !$definition->hasTag('container.excluded') && FakeVerificationProvider::class === ($definition->getClass() ?? $id)) {
                throw new \LogicException('The fake verification provider must never be used in production.');
            }
        }
    }
}
