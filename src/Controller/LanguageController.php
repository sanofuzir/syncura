<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Locale\Locales;
use App\Routing\TranslatedPages;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class LanguageController extends AbstractController
{
    /** The switch in the footer. Goes back to the same page. */
    #[Route('/language', name: 'app_language', methods: ['POST'])]
    #[IsCsrfTokenValid('language')]
    public function change(Request $request, Locales $locales, EntityManagerInterface $entityManager): Response
    {
        $locale = $request->request->getString('language');
        if (!$locales->isEnabled($locale)) {
            throw $this->createNotFoundException();
        }
        $user = $this->getUser();
        if ($user instanceof User) {
            $user->setLocale($locale);
            $entityManager->flush();
        } else {
            $locales->remember($request, $locale);
        }
        $page = $request->request->getString('page');
        if (\in_array($page, TranslatedPages::PAGES, true)) {
            return $this->redirectToRoute($page, ['_locale' => $locale]);
        }
        $back = $request->request->getString('back');

        // Only an address on this site: one slash, then no second one and no backslash.
        return $this->redirect(preg_match('#^/(?![/\\\\])[^\\\\\s]*$#D', $back) ? $back : $this->generateUrl('app_home', ['_locale' => $locale]));
    }
}
