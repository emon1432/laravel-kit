<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Console\Commands;

use Emon1432\LaravelKit\Installers\ActivityLogModuleInstaller;
use Emon1432\LaravelKit\Installers\ContactModuleInstaller;
use Emon1432\LaravelKit\Installers\InvitationModuleInstaller;
use Emon1432\LaravelKit\Installers\SettingsModuleInstaller;
use Emon1432\LaravelKit\Installers\TrashModuleInstaller;
use Emon1432\LaravelKit\Support\KitManifest;
use Emon1432\LaravelKit\Support\MenuInjector;
use Emon1432\LaravelKit\Support\PermissionInjector;
use Emon1432\LaravelKit\Support\ProviderInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

use function Laravel\Prompts\select;

final class AddModuleCommand extends Command
{
    protected $signature = 'kit:add
        {module? : Module slug to install (settings, contact-us, activity-log, trash, invitations)}
        {--path= : Custom target application base path}';

    protected $description = 'Add an optional laravel-kit module to an existing project.';

    public function handle(Filesystem $files): int
    {
        $pathOpt = $this->option('path');
        $basePath = is_string($pathOpt) && trim($pathOpt) !== '' ? trim($pathOpt) : null;

        $manifest = new KitManifest($files, $basePath);

        if (! $manifest->exists()) {
            $this->components->error('Laravel Kit is not initialized in this project. Run `php artisan kit:install` first.');

            return self::FAILURE;
        }

        $module = $this->argument('module');
        if (! is_string($module) || trim($module) === '') {
            $module = (string) select(
                label: 'Which module would you like to add?',
                options: [
                    'settings' => 'System Settings (Key-Value + Cache + setting() helper)',
                    'contact-us' => 'Contact Us (Public submission + Admin inquiry inbox)',
                    'activity-log' => 'Activity Log (Audit trail + LogsActivity trait)',
                    'trash' => 'Trash (Restore or permanently delete soft-deleted records)',
                    'invitations' => 'Invitations (Email invite links + scoped/role assignment)',
                ],
            );
        }

        $module = trim($module);
        $blueprint = $manifest->blueprint();
        $tier = $blueprint->preset();

        $publisher = new StubPublisher($files);
        $routeInjector = new RouteInjector($files, $basePath);
        $menuInjector = new MenuInjector($files, $basePath);
        $permissionInjector = new PermissionInjector($files, $basePath);
        $providerInjector = new ProviderInjector($files, $basePath);

        match ($module) {
            'settings' => (new SettingsModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $providerInjector, $basePath))->install($blueprint, true),
            'contact-us' => (new ContactModuleInstaller($files, $publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true),
            'activity-log' => (new ActivityLogModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true),
            'trash' => (new TrashModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true),
            'invitations' => (new InvitationModuleInstaller($files, $publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true),
            default => null,
        };

        if (! in_array($module, ['settings', 'contact-us', 'activity-log', 'trash', 'invitations'], true)) {
            $this->components->error("Unknown module [{$module}]. Available modules: settings, contact-us, activity-log, trash, invitations.");

            return self::FAILURE;
        }

        $manifest->addModule($module);

        $this->components->info("Module [{$module}] installed successfully for {$tier}. Run `php artisan migrate` to apply new tables.");

        return self::SUCCESS;
    }
}
