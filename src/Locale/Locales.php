<?php

declare(strict_types=1);

namespace App\Locale;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Intl\Languages;

/** The languages of the site (enabled_locales in config/packages/framework.yaml) and which one a visitor gets. */
final readonly class Locales
{
    public const DEFAULT = 'en';
    private const SESSION_KEY = '_locale';

    /** @param list<string> $enabled */
    public function __construct(
        #[Autowire('%kernel.enabled_locales%')]
        private array $enabled,
        private Security $security,
    ) {
    }

    /** @return array<string, string> every language in its own words, by code */
    public function getNames(): array
    {
        return array_map(static fn (string $locale): string => mb_ucfirst(Languages::getName($locale, $locale)), array_combine($this->enabled, $this->enabled));
    }

    /** @return list<string> all but English */
    public function getTranslated(): array
    {
        return array_values(array_diff($this->enabled, [self::DEFAULT]));
    }

    public function isEnabled(string $locale): bool
    {
        return \in_array($locale, $this->enabled, true);
    }

    /** The user's setting, what a guest chose, or the browser. The admin area is only in English. */
    public function choose(Request $request): string
    {
        if (str_starts_with($request->getPathInfo(), '/admin')) {
            return self::DEFAULT;
        }
        $user = $this->security->getUser();
        $chosen = $user instanceof User ? $user->getLocale() : null;
        if (null === $chosen && $request->hasPreviousSession()) {
            $chosen = $request->getSession()->get(self::SESSION_KEY);
        }

        return \is_string($chosen) && $this->isEnabled($chosen) ? $chosen : (string) $request->getPreferredLanguage([self::DEFAULT, ...$this->getTranslated()]);
    }

    /** For a guest, until the browser is closed. */
    public function remember(Request $request, string $locale): void
    {
        $request->getSession()->set(self::SESSION_KEY, $locale);
    }
}
