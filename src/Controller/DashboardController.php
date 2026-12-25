<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dashboard\DashboardFactory;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class DashboardController extends AbstractController
{
    /** The first page after login. */
    #[Route('/dashboard', name: 'app_dashboard', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, DashboardFactory $dashboard): Response
    {
        return $this->render('dashboard/index.html.twig', $dashboard->create($user));
    }
}
