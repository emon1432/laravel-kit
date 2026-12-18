<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Console\Commands;

use Emon1432\LaravelKit\Installers\ApiAuthInstaller;
use Emon1432\LaravelKit\Installers\FortifyInstaller;
use Emon1432\LaravelKit\Installers\PortalInstaller;
use Emon1432\LaravelKit\Installers\RbacInstaller;
use Emon1432\LaravelKit\Installers\RoleModuleInstaller;
use Emon1432\LaravelKit\Installers\UserModuleInstaller;
use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\KitManifest;
use Emon1432\LaravelKit\Support\MenuInjector;
use Emon1432\LaravelKit\Support\PermissionInjector;
use Emon1432\LaravelKit\Support\ProviderInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class UpgradeCommand extends Command
{
    protected $signature = 'kit:upgrade
        {--tier= : Target preset (tier-1..tier-6, custom)}
        {--rbac= : Target RBAC mode (none, standard, multi-group, scoped)}
        {--registration= : Target registration mode (disabled, open, approval, invite-only)}
        {--channels= : Target comma-separated auth channels (web,api)}
        {--portals= : Target comma-separated portals for multi-group/scoped RBAC}
        {--quality= : Target engineering quality profile (standard, strict)}
        {--path= : Custom target application base path}';

    protected $description = 'Upgrade an initialized laravel-kit application to a higher tier or add capabilities.';

    public function handle(Filesystem $files): int
    {
        $pathOpt = $this->option('path');
        $basePath = is_string($pathOpt) && trim($pathOpt) !== '' ? trim($pathOpt) : null;

        $manifest = new KitManifest($files, $basePath);
        if (! $manifest->exists()) {
            $this->components->error('Laravel Kit is not initialized in this project. Run `php artisan kit:install` first.');

            return self::FAILURE;
        }

        $current = $manifest->blueprint();

        try {
            $target = $this->resolveTargetBlueprint($current);
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $publisher = new StubPublisher($files);
        $routeInjector = new RouteInjector($files, $basePath);
        $menuInjector = new MenuInjector($files, $basePath);
        $permissionInjector = new PermissionInjector($files, $basePath);
        $providerInjector = new ProviderInjector($files, $basePath);

        $modules = $current->modules;

        $this->components->task("Upgrading Fortify & User model ({$target->preset()})", function () use ($files, $publisher, $routeInjector, $providerInjector, $basePath, $target): void {
            (new FortifyInstaller($files, $publisher, $routeInjector, $providerInjector, $basePath))
                ->install($target, null, true);
        });

        $this->components->task("Installing {$target->rbacMode()} RBAC engine", function () use ($files, $publisher, $routeInjector, $providerInjector, $basePath, $target): void {
            (new RbacInstaller($files, $publisher, $routeInjector, $providerInjector, $basePath))
                ->install(['blueprint' => $target], true);
        });

        $this->components->task('Updating Users CRUD module', function () use ($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath, $target): void {
            (new UserModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))
                ->install($target, true);
        });

        if ($target->hasRbac()) {
            $modules[] = 'roles';
            $this->components->task('Installing Roles & Permissions CRUD module', function () use ($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath, $target): void {
                (new RoleModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))
                    ->install($target, true);
            });
        }

        if ($target->usesRoleGroups()) {
            $portalInstaller = new PortalInstaller($publisher, $routeInjector, $basePath);
            foreach ($target->scaffoldablePortals() as $portalSlug) {
                $this->components->task("Scaffolding portal [{$portalSlug}]", function () use ($portalInstaller, $portalSlug): void {
                    $portalInstaller->install($portalSlug, true);
                });
            }
        }

        if ($target->hasApiChannel()) {
            $modules[] = 'api-auth';
            $this->components->task('Installing Sanctum API Auth layer (/api/v1/auth/*)', function () use ($publisher, $routeInjector, $basePath, $target): void {
                (new ApiAuthInstaller($publisher, $routeInjector, $basePath))->install($target, true);
            });
        }

        $finalBlueprint = $target->withOverrides([
            'modules' => array_values(array_unique($modules)),
        ]);

        $manifest->writeBlueprint($finalBlueprint);

        $this->components->info("Application upgraded to {$finalBlueprint->preset()} (RBAC: {$finalBlueprint->rbacMode()} | Channels: ".implode(', ', $finalBlueprint->channels()).').');
        $this->components->bulletList([
            'Run `php artisan migrate` to apply any new RBAC or Sanctum migrations.',
            'Run `php artisan optimize:clear` to refresh routes and configuration cache.',
        ]);

        return self::SUCCESS;
    }

    private function resolveTargetBlueprint(KitBlueprint $current): KitBlueprint
    {
        $tierOpt = $this->option('tier');
        $base = is_string($tierOpt) && trim($tierOpt) !== ''
            ? KitBlueprint::fromPreset(trim($tierOpt), [
                'admin_prefix' => $current->adminPrefix(),
                'auth_features' => $current->authFeatures,
                'modules' => $current->modules,
            ])
            : $current;

        $overrides = [];

        $rbacOpt = $this->option('rbac');
        if (is_string($rbacOpt) && trim($rbacOpt) !== '') {
            $overrides['rbac'] = trim($rbacOpt);
        }

        $regOpt = $this->option('registration');
        if (is_string($regOpt) && trim($regOpt) !== '') {
            $overrides['registration'] = trim($regOpt);
        }

        $channelsOpt = $this->option('channels');
        if (is_string($channelsOpt) && trim($channelsOpt) !== '') {
            $overrides['channels'] = array_values(array_filter(array_map('trim', explode(',', $channelsOpt))));
        }

        $portalsOpt = $this->option('portals');
        if (is_string($portalsOpt) && trim($portalsOpt) !== '') {
            $overrides['portals'] = array_values(array_filter(array_map(
                static fn (string $item): string => Str::slug(trim($item)),
                explode(',', $portalsOpt),
            )));
        }

        $qualityOpt = $this->option('quality');
        if (is_string($qualityOpt) && trim($qualityOpt) !== '') {
            $overrides['quality_profile'] = trim($qualityOpt);
        }

        return $overrides !== [] ? $base->withOverrides($overrides) : $base;
    }
}
