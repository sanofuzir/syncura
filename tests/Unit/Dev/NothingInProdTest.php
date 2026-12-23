<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dev;

use App\Tests\Support\ProdKernel;
use Codeception\Test\Unit;
use Symfony\Bundle\FrameworkBundle\Console\Application;

/** The tools for local tests must not exist in production. */
final class NothingInProdTest extends Unit
{
    public function testNoDevPages(): void
    {
        $routes = array_keys(ProdKernel::get()->getContainer()->get('router')->getRouteCollection()->all());
        $this->assertContains('app_login', $routes, 'the routes are really there');
        $this->assertSame([], preg_grep('/^_dev/', $routes));
    }

    public function testNoDevCommands(): void
    {
        $application = new Application(ProdKernel::get());
        $this->assertTrue($application->has('app:user:promote'), 'the commands are really there');
        $this->assertFalse($application->has('app:dev:test-accounts'));
        $this->assertFalse($application->has('app:demo-data'));
    }
}
