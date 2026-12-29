<?php

declare(strict_types=1);

namespace App\Routing;

use App\Controller\ContactController;
use App\Controller\HomeController;
use App\Controller\LegalController;
use App\Controller\PublicController;
use App\Controller\RegistrationController;
use App\Controller\SafetyController;
use App\Locale\Locales;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Loader\AttributeClassLoader;
use Symfony\Component\Routing\RouteCollection;

/**
 * Gives the public pages an address for every other language, e.g. /sl/contact for /contact. The route keeps its name:
 * the router takes the address of the current language. Used in config/routes.yaml.
 */
#[Autoconfigure(tags: ['routing.route_loader'])]
final readonly class TranslatedPages
{
    /** What search engines may show, too. Their templates use public/_layout.html.twig. */
    public const PAGES = ['app_home', 'app_how_it_works', 'app_safety', 'app_register', 'app_contact', 'app_terms', 'app_privacy'];
    private const CONTROLLERS = [HomeController::class, PublicController::class, SafetyController::class, RegistrationController::class, ContactController::class, LegalController::class];

    public function __construct(
        #[Autowire(service: 'routing.loader.attribute')]
        private AttributeClassLoader $attributes,
        private Locales $locales,
    ) {
    }

    public function load(): RouteCollection
    {
        $pages = new RouteCollection();
        foreach (self::CONTROLLERS as $controller) {
            foreach ($this->attributes->load($controller) as $name => $route) {
                if (\in_array($name, self::PAGES, true)) {
                    foreach ([Locales::DEFAULT, ...$this->locales->getTranslated()] as $locale) {
                        $page = clone $route;
                        $page->setPath(Locales::DEFAULT === $locale ? $route->getPath() : rtrim('/'.$locale.$route->getPath(), '/'));
                        $page->addDefaults(['_locale' => $locale, '_canonical_route' => $name]);
                        $page->setRequirement('_locale', $locale);
                        $pages->add($name.'.'.$locale, $page);
                    }
                }
            }
        }

        return $pages;
    }
}
