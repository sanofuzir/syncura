<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Challenge;
use App\Entity\City;
use App\Entity\Interest;
use App\Locale\Locales;
use Symfony\Component\Translation\LocaleSwitcher;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/** Dates and names in the language of the page. */
final readonly class LocaleExtension
{
    private const TIMEZONE = 'Europe/Ljubljana';

    public function __construct(private LocaleSwitcher $switcher, private Locales $locales)
    {
    }

    /** @return array<string, string> names by code, for the switch */
    #[AsTwigFunction('languages')]
    public function getLanguages(): array
    {
        return $this->locales->getNames();
    }

    #[AsTwigFilter('local_name')]
    public function getName(City|Interest|Challenge $entity): string
    {
        return $entity->getNameIn($this->switcher->getLocale());
    }

    /**
     * 25 December 2026, with 'weekday': Friday 25 December 2026, with 'short': 25 December.
     *
     * @param string|false $timezone false: the date is already local
     */
    #[AsTwigFilter('day')]
    public function formatDay(\DateTimeInterface $date, string $style = '', string|false $timezone = self::TIMEZONE): string
    {
        $locale = $this->switcher->getLocale();
        $locale = 'en' === $locale ? 'en_GB' : $locale;
        $pattern = (string) (new \IntlDatePatternGenerator($locale))->getBestPattern(match ($style) {
            'weekday' => 'yMMMMEEEEd',
            'short' => 'MMMMd',
            default => 'yMMMMd',
        });

        return (string) \IntlDateFormatter::create($locale, timezone: $timezone ?: $date->getTimezone(), pattern: $pattern)->format($date);
    }
}
