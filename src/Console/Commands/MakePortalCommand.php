<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Console\Commands;

use Emon1432\LaravelKit\Installers\PortalInstaller;
use Emon1432\LaravelKit\Support\KitManifest;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

final class MakePortalCommand extends Command
{
    protected $signature = 'kit:portal
        {name : Portal slug (e.g. seller, logistic)}
        {--path= : Custom target application base path}';

    protected $description = 'Scaffold a new role-group portal (routes, controller, Vuexy views) for Multi-Portal / Scoped apps.';

    public function handle(Filesystem $files): int
    {
        $pathOpt = $this->option('path');
        $basePath = is_string($pathOpt) && trim($pathOpt) !== '' ? trim($pathOpt) : null;

        $manifest = new KitManifest($files, $basePath);

        if (! $manifest->exists()) {
            $this->components->error('Laravel Kit is not initialized in this project. Run `php artisan kit:install` first.');

            return self::FAILURE;
        }

        if (! $manifest->hasRoleGroups()) {
            $this->components->error('`kit:portal` is only available for Multi-Portal (Tier 4), Scoped SaaS (Tier 5), or Custom role-group applications.');

            return self::FAILURE;
        }

        $nameArg = $this->argument('name');
        $name = is_string($nameArg) ? trim($nameArg) : '';
        $installer = new PortalInstaller(
            new StubPublisher($files),
            new RouteInjector($files, $basePath),
            $basePath,
        );

        $slug = $installer->install($name, true);
        $manifest->addPortal($slug);

        $this->components->info("Portal [{$slug}] scaffolded successfully!");
        $this->components->bulletList([
            "Routes: routes/{$slug}.php (prefix: /{$slug}, middleware: role.group:{$slug})",
            "View: resources/views/{$slug}/pages/dashboard.blade.php",
            "Remember to ensure a RoleGroup with slug '{$slug}' exists in your database.",
        ]);

        return self::SUCCESS;
    }
}
