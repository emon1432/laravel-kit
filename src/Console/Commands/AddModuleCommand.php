<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Console\Commands;

use Emon1432\LaravelKit\Installers\AccountModuleInstaller;
use Emon1432\LaravelKit\Installers\ActivityLogModuleInstaller;
use Emon1432\LaravelKit\Installers\ApiAuthInstaller;
use Emon1432\LaravelKit\Installers\ContactModuleInstaller;
use Emon1432\LaravelKit\Installers\EngineeringInstaller;
use Emon1432\LaravelKit\Installers\FortifyInstaller;
use Emon1432\LaravelKit\Installers\InvitationModuleInstaller;
use Emon1432\LaravelKit\Installers\MediaModuleInstaller;
use Emon1432\LaravelKit\Installers\SettingsModuleInstaller;
use Emon1432\LaravelKit\Installers\TrashModuleInstaller;
use Emon1432\LaravelKit\Support\KitBlueprint;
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
        {module? : Module slug to install (settings, contact-us, activity-log, trash, invitations, media, account, api-auth, quality)}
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
                    'media' => 'Media Library (Upload & manage public files/images)',
                    'account' => 'Customer Account (/account profile & password self-service)',
                    'api-auth' => 'Sanctum API Auth (/api/v1/auth/* endpoints + HasApiTokens)',
                    'quality' => 'Strict Quality & CI Pack (PHPStan, Rector, GitHub Actions CI, Pint, Better Defaults)',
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

        if ($module === 'api-auth') {
            $updatedBlueprint = $blueprint->withOverrides([
                'channels' => array_values(array_unique(array_merge($blueprint->channels(), [KitBlueprint::CHANNEL_API]))),
                'modules' => array_values(array_unique(array_merge($blueprint->modules, ['api-auth']))),
            ]);

            (new FortifyInstaller($files, $publisher, $routeInjector, $providerInjector, $basePath))
                ->install($updatedBlueprint, null, true);
            (new ApiAuthInstaller($publisher, $routeInjector, $basePath))
                ->install($updatedBlueprint, true);

            $manifest->writeBlueprint($updatedBlueprint);
            $this->components->info("Module [api-auth] installed successfully for {$tier}. Ensure `laravel/sanctum` is installed and run `php artisan migrate`.");

            return self::SUCCESS;
        }

        if ($module === 'quality') {
            $updatedBlueprint = $blueprint->withOverrides([
                'quality_profile' => KitBlueprint::QUALITY_STRICT,
                'modules' => array_values(array_unique(array_merge($blueprint->modules, ['quality']))),
            ]);

            (new EngineeringInstaller($files, $publisher, $providerInjector, $basePath))
                ->install($updatedBlueprint, true);

            $manifest->writeBlueprint($updatedBlueprint);
            $this->components->info("Strict Quality & CI Pack installed for {$tier} (Larastan, Rector, Pint, GitHub Actions CI, Better Defaults).");

            return self::SUCCESS;
        }

        match ($module) {
            'settings' => (new SettingsModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $providerInjector, $basePath))->install($blueprint, true),
            'contact-us' => (new ContactModuleInstaller($files, $publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true),
            'activity-log' => (new ActivityLogModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true),
            'trash' => (new TrashModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true),
            'invitations' => (new InvitationModuleInstaller($files, $publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true),
            'media' => (new MediaModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true),
            'account' => (new AccountModuleInstaller($files, $publisher, $routeInjector, $basePath))->install(true),
            default => null,
        };

        if (! in_array($module, ['settings', 'contact-us', 'activity-log', 'trash', 'invitations', 'media', 'account'], true)) {
            $this->components->error("Unknown module [{$module}]. Available modules: settings, contact-us, activity-log, trash, invitations, media, account, api-auth, quality.");

            return self::FAILURE;
        }

        $manifest->addModule($module);

        $this->components->info("Module [{$module}] installed successfully for {$tier}. Run `php artisan migrate` to apply new tables.");

        return self::SUCCESS;
    }
}
