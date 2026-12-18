<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit;

use Emon1432\LaravelKit\Console\Commands\AddModuleCommand;
use Emon1432\LaravelKit\Console\Commands\InstallCommand;
use Emon1432\LaravelKit\Console\Commands\MakeCrudCommand;
use Emon1432\LaravelKit\Console\Commands\MakePortalCommand;
use Emon1432\LaravelKit\Console\Commands\SyncCommand;
use Emon1432\LaravelKit\Console\Commands\UpgradeCommand;
use Illuminate\Support\ServiceProvider;

final class LaravelKitServiceProvider extends ServiceProvider
{
    public static function packagePath(string $path = ''): string
    {
        $root = dirname(__DIR__);

        return $path === ''
            ? $root
            : $root.DIRECTORY_SEPARATOR.ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
    }

    public function register(): void
    {
        // Pure --dev scaffolding package: no runtime bindings required.
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            InstallCommand::class,
            AddModuleCommand::class,
            MakePortalCommand::class,
            MakeCrudCommand::class,
            UpgradeCommand::class,
            SyncCommand::class,
        ]);
    }
}
