<?php

declare(strict_types=1);

namespace App\Controller\Dev;

use App\Dev\TestAccounts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Logs in as one of the local test accounts without a password. Only in dev and test, and only from this computer.
 */
#[When('dev')]
#[When('test')]
final class LoginController extends AbstractController
{
    private const HOSTS = ['localhost', '127.0.0.1'];
    private const CLIENTS = ['127.0.0.1', '::1'];

    #[Route('/_dev/login/{name}', name: '_dev_login', methods: ['GET'], env: ['dev', 'test'])]
    public function login(string $name, Request $request, TestAccounts $accounts, Security $security): Response
    {
        if (!isset(TestAccounts::ACCOUNTS[$name])
            || !\in_array($request->getHost(), self::HOSTS, true) || !\in_array($request->getClientIp(), self::CLIENTS, true)) {
            throw $this->createNotFoundException();
        }
        $user = $accounts->find($name);
        if (!$user) {
            return new Response("The test accounts don't exist yet. Run: symfony console app:dev:test-accounts\n", 404, ['Content-Type' => 'text/plain']);
        }
        if ($this->getUser()) {
            $security->logout(false);
        }
        $security->login($user, 'form_login', 'main');

        return $this->redirectToRoute($user->isAdmin() ? 'admin' : 'app_dashboard');
    }
}
