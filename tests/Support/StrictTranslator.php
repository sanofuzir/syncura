<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The translator of the tests: every text that a page or an email shows must exist in every language, whatever language
 * the test uses. Only the admin area and the tools for development are in English.
 */
final readonly class StrictTranslator implements TranslatorInterface, TranslatorBagInterface, LocaleAwareInterface
{
    /** @param list<string> $locales */
    public function __construct(
        private TranslatorInterface&TranslatorBagInterface&LocaleAwareInterface $inner,
        private RequestStack $requests,
        private array $locales,
    ) {
    }

    /** @param array<string, mixed> $parameters */
    public function trans(?string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        $domain ??= 'messages';
        $path = (string) $this->requests->getMainRequest()?->getPathInfo();
        if (null !== $id && '' !== $id && 'EasyAdminBundle' !== $domain && !preg_match('#^/(admin|_dev)#', $path)) {
            foreach ($this->locales as $other) {
                if ('en' !== $other && !$this->inner->getCatalogue($other)->defines($id, $domain)) {
                    if ($file = getenv('MISSING_TRANSLATIONS')) {
                        file_put_contents($file, json_encode([$other, $domain, $id], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)."\n", \FILE_APPEND);
                        continue;
                    }
                    throw new \LogicException(\sprintf('Not translated into "%s": "%s" (translations/%s.%s.yaml).', $other, $id, $domain, $other));
                }
            }
        }

        return $this->inner->trans($id, $parameters, $domain, $locale);
    }

    public function getCatalogue(?string $locale = null): MessageCatalogueInterface
    {
        return $this->inner->getCatalogue($locale);
    }

    /** @return array<MessageCatalogueInterface> */
    public function getCatalogues(): array
    {
        return $this->inner->getCatalogues();
    }

    public function setLocale(string $locale): void
    {
        $this->inner->setLocale($locale);
    }

    public function getLocale(): string
    {
        return $this->inner->getLocale();
    }
}
