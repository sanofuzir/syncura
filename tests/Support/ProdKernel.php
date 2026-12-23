<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Kernel;
use Symfony\Component\Filesystem\Filesystem;

/** The app as it is in production, built in a temporary folder so var/cache/prod stays untouched. */
final class ProdKernel extends Kernel
{
    private static ?self $shared = null;

    private function __construct(private readonly string $dir)
    {
        parent::__construct('prod', false);
    }

    /** Built once for all tests, because it takes a few seconds. */
    public static function get(): self
    {
        if (!self::$shared) {
            // Building the container with EasyAdmin needs more than PHP's default 128 MB.
            ini_set('memory_limit', '512M');
            $dir = sys_get_temp_dir().'/syncura-prod-'.bin2hex(random_bytes(4));
            register_shutdown_function(static fn () => (new Filesystem())->remove($dir));
            self::$shared = new self($dir);
            self::$shared->boot();
        }

        return self::$shared;
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__, 2);
    }

    public function getCacheDir(): string
    {
        return $this->dir.'/cache';
    }

    public function getBuildDir(): string
    {
        return $this->dir.'/cache';
    }

    public function getLogDir(): string
    {
        return $this->dir.'/log';
    }
}
