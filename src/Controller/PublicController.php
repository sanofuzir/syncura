<?php

declare(strict_types=1);

namespace App\Controller;

use App\Routing\TranslatedPages;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Pages for everybody, and what search engines read. Every other page is noindex (templates/base.html.twig). */
final class PublicController extends AbstractController
{
    #[Route('/how-it-works', name: 'app_how_it_works', methods: ['GET'])]
    public function howItWorks(): Response
    {
        return $this->render('public/how_it_works.html.twig');
    }

    #[Route('/sitemap.xml', name: 'app_sitemap', methods: ['GET'], format: 'xml')]
    public function sitemap(): Response
    {
        return $this->render('public/sitemap.xml.twig', ['pages' => TranslatedPages::PAGES]);
    }

    /** Private pages aren't listed here: they say noindex, and a search engine has to be able to read that. */
    #[Route('/robots.txt', name: 'app_robots', methods: ['GET'], format: 'txt')]
    public function robots(): Response
    {
        return new Response("User-agent: *\nDisallow:\n\nSitemap: ".$this->generateUrl('app_sitemap', [], UrlGeneratorInterface::ABSOLUTE_URL)."\n");
    }
}
