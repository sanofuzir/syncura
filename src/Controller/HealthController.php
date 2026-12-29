<?php

declare(strict_types=1);

namespace App\Controller;

use App\System\HealthCheck;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/** For an uptime checker. No details: they are in the admin area under System. */
#[AsController]
final class HealthController
{
    #[Route('/health', name: 'app_health', methods: ['GET'])]
    public function __invoke(HealthCheck $health): Response
    {
        $ok = !\in_array(false, $health->run(), true);

        return new Response($ok ? 'ok' : 'error', $ok ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE, ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store']);
    }
}
