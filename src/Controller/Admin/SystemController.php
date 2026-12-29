<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Repository\JobRunRepository;
use App\System\FailedMessages;
use App\System\HealthCheck;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

/** The details behind /health. Only to look at. */
final class SystemController extends AbstractController
{
    #[AdminRoute('/system', name: 'system')]
    public function index(HealthCheck $health, JobRunRepository $runs, FailedMessages $failed): Response
    {
        return $this->render('admin/system.html.twig', [
            'checks' => $health->run(),
            'runs' => $runs->findNewest(10),
            'waiting' => $health->countWaiting(),
            'failed' => $failed->findSome(),
        ]);
    }
}
