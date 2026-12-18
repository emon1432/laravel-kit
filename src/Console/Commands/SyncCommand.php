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
use Emon1432\LaravelKit\Installers\PortalInstaller;
use Emon1432\LaravelKit\Installers\ProfileModuleInstaller;
use Emon1432\LaravelKit\Installers\RbacInstaller;
use Emon1432\LaravelKit\Installers\RoleModuleInstaller;
use Emon1432\LaravelKit\Installers\SettingsModuleInstaller;
use Emon1432\LaravelKit\Installers\TrashModuleInstaller;
use Emon1432\LaravelKit\Installers\UserModuleInstaller;
use Emon1432\LaravelKit\Installers\VuexyInstaller;
use Emon1432\LaravelKit\LaravelKitServiceProvider;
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
use Throwable;

final class SyncCommand extends Command
{
    protected $signature = 'kit:sync
        {--watch : Watch package stubs/ and assets/ and re-sync automatically on save}
        {--interval=500 : Watch polling interval in milliseconds (minimum: 150)}
        {--views-only : Only re-publish Blade views (fastest for UI/design iteration)}
        {--symlink-assets : Replace public/admin with a live symlink to package assets/vuexy}
        {--skip-assets : Skip copying static Vuexy assets}
        {--path= : Custom target application base path}';

    protected $description = 'Re-sync package stubs and assets into an initialized Laravel app (supports --watch for live preview).';

    public function handle(Filesystem $files): int
    {
        $basePath = $this->resolveBasePath();
        $manifest = new KitManifest($files, $basePath);

        if (! $manifest->exists()) {
            $this->components->error('Laravel Kit is not initialized in this project. Run `php artisan kit:install` first.');

            return self::FAILURE;
        }

        if ((bool) $this->option('symlink-assets')) {
            $this->symlinkAssets($files, $basePath);
        }

        $viewsOnly = (bool) $this->option('views-only');
        $skipAssets = (bool) $this->option('skip-assets');

        $elapsedMs = $this->performSync($files, $manifest, $basePath, $viewsOnly, $skipAssets);
        $this->components->info("Synced Laravel Kit ({$manifest->tier()}) in {$elapsedMs}ms.");

        if (! (bool) $this->option('watch')) {
            return self::SUCCESS;
        }

        return $this->watchLoop($files, $manifest, $basePath, $viewsOnly, $skipAssets);
    }

    private function performSync(
        Filesystem $files,
        KitManifest $manifest,
        ?string $basePath,
        bool $viewsOnly,
        bool $skipAssets,
    ): int {
        $start = microtime(true);
        $base = $basePath ?? base_path();
        $blueprint = $manifest->blueprint();
        $modules = $blueprint->modules;

        $publisher = new StubPublisher($files);

        if ($viewsOnly) {
            $this->syncViewsOnly($publisher, $base, $blueprint, $modules);
        } else {
            $this->syncFull($files, $publisher, $basePath, $base, $blueprint, $modules, $skipAssets);
        }

        $this->clearCompiledViews($files, $base);

        return (int) round((microtime(true) - $start) * 1000);
    }

    /**
     * @param  list<string>  $modules
     */
    private function syncViewsOnly(
        StubPublisher $publisher,
        string $base,
        KitBlueprint $blueprint,
        array $modules,
    ): void {
        $viewsTarget = $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views';
        $adminViews = $viewsTarget.DIRECTORY_SEPARATOR.'admin';

        // Core Vuexy layouts, auth, dashboard, components, and welcome views
        $publisher->publishDirectory('vuexy/layouts', $adminViews.DIRECTORY_SEPARATOR.'layouts', [], true);
        $publisher->publishDirectory('vuexy/auth', $adminViews.DIRECTORY_SEPARATOR.'auth', [], true);
        $publisher->publishDirectory('vuexy/pages', $adminViews.DIRECTORY_SEPARATOR.'pages', [], true);
        $publisher->publishDirectory('vuexy/components', $viewsTarget.DIRECTORY_SEPARATOR.'components', [], true);
        $publisher->publish(
            'vuexy/vendor/lara-izitoast/toast.blade.php.stub',
            $viewsTarget.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'lara-izitoast'.DIRECTORY_SEPARATOR.'toast.blade.php',
            [],
            true,
        );
        $publisher->publish(
            'vuexy/welcome.blade.php.stub',
            $viewsTarget.DIRECTORY_SEPARATOR.'welcome.blade.php',
            [],
            true,
        );

        // Installed module views
        $moduleViewDirs = [
            'profile' => 'modules/profile/views',
            'users' => 'modules/users/views',
            'roles' => 'modules/roles/views',
            'settings' => 'modules/settings/views',
            'contact-us' => 'modules/contact-us/views',
            'activity-log' => 'modules/activity-log/views',
            'trash' => 'modules/trash/views',
            'invitations' => 'modules/invitations/views',
            'media' => 'modules/media/views',
            'account' => 'modules/account/views',
        ];

        foreach ($modules as $module) {
            if (! isset($moduleViewDirs[$module])) {
                continue;
            }

            if ($module === 'roles' && ! $blueprint->hasRbac()) {
                continue;
            }

            $publisher->publishDirectory($moduleViewDirs[$module], $viewsTarget, [], true);
        }

        // Extra role-group portal views (Tier 4 / Tier 5 / Custom)
        foreach ($blueprint->scaffoldablePortals() as $portalSlug) {
            $slug = Str::slug($portalSlug);
            $studly = Str::studly($slug);
            $publisher->publish(
                'portal/views/dashboard.blade.php.stub',
                $viewsTarget.DIRECTORY_SEPARATOR.$slug.DIRECTORY_SEPARATOR.'pages'.DIRECTORY_SEPARATOR.'dashboard.blade.php',
                [
                    'PORTAL_SLUG' => $slug,
                    'PORTAL_STUDLY' => $studly,
                    'PORTAL_TITLE' => Str::headline($slug),
                ],
                true,
            );
        }
    }

    /**
     * @param  list<string>  $modules
     */
    private function syncFull(
        Filesystem $files,
        StubPublisher $publisher,
        ?string $basePath,
        string $base,
        KitBlueprint $blueprint,
        array $modules,
        bool $skipAssets,
    ): void {
        $routeInjector = new RouteInjector($files, $basePath);
        $menuInjector = new MenuInjector($files, $basePath);
        $permissionInjector = new PermissionInjector($files, $basePath);
        $providerInjector = new ProviderInjector($files, $basePath);

        $publicAdminPath = $base.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'admin';
        $assetsLinked = is_link($publicAdminPath);

        if ($skipAssets || $assetsLinked) {
            // Publish Vuexy Blade views, components, controllers, Support, and View classes without touching symlinked/skipped assets
            $viewsTarget = $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'admin';
            $publisher->publishDirectory('vuexy/layouts', $viewsTarget.DIRECTORY_SEPARATOR.'layouts', [], true);
            $publisher->publishDirectory('vuexy/auth', $viewsTarget.DIRECTORY_SEPARATOR.'auth', [], true);
            $publisher->publishDirectory('vuexy/pages', $viewsTarget.DIRECTORY_SEPARATOR.'pages', [], true);
            $publisher->publishDirectory('vuexy/components', $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'components', [], true);
            $publisher->publish(
                'vuexy/vendor/lara-izitoast/toast.blade.php.stub',
                $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'lara-izitoast'.DIRECTORY_SEPARATOR.'toast.blade.php',
                [],
                true,
            );
            $publisher->publish(
                'vuexy/welcome.blade.php.stub',
                $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'welcome.blade.php',
                [],
                true,
            );
            $publisher->publish(
                'vuexy/controllers/DashboardController.php.stub',
                $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Controllers'.DIRECTORY_SEPARATOR.'Admin'.DIRECTORY_SEPARATOR.'DashboardController.php',
                [],
                true,
            );
            $publisher->publish(
                'vuexy/controllers/GlobalSearchController.php.stub',
                $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Controllers'.DIRECTORY_SEPARATOR.'Admin'.DIRECTORY_SEPARATOR.'GlobalSearchController.php',
                [],
                true,
            );
            $publisher->publishDirectory(
                'vuexy/Support',
                $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Support',
                [],
                true,
            );
            $publisher->publishDirectory(
                'vuexy/View',
                $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'View',
                [],
                true,
            );
            $publisher->publish(
                'config/lara-izitoast.php.stub',
                $base.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'lara-izitoast.php',
                [],
                true,
            );
        } else {
            (new VuexyInstaller($files, $publisher, $basePath))->install(true);
        }

        (new FortifyInstaller($files, $publisher, $routeInjector, $providerInjector, $basePath))
            ->install($blueprint, null, true);

        (new RbacInstaller($files, $publisher, $routeInjector, $providerInjector, $basePath))
            ->install([
                'blueprint' => $blueprint,
            ], true);

        if (in_array('profile', $modules, true)) {
            (new ProfileModuleInstaller($publisher, $routeInjector, $basePath))->install(true);
        }

        if (in_array('users', $modules, true)) {
            (new UserModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))
                ->install($blueprint, true);
        }

        if ($blueprint->hasRbac() && in_array('roles', $modules, true)) {
            (new RoleModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))
                ->install($blueprint, true);
        }

        if (in_array('settings', $modules, true)) {
            (new SettingsModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $providerInjector, $basePath))
                ->install($blueprint, true);
        }

        if (in_array('contact-us', $modules, true)) {
            (new ContactModuleInstaller($files, $publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))
                ->install($blueprint, true);
        }

        if (in_array('activity-log', $modules, true)) {
            (new ActivityLogModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))
                ->install($blueprint, true);
        }

        if (in_array('trash', $modules, true)) {
            (new TrashModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))
                ->install($blueprint, true);
        }

        if (in_array('invitations', $modules, true)) {
            (new InvitationModuleInstaller($files, $publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))
                ->install($blueprint, true);
        }

        if (in_array('media', $modules, true)) {
            (new MediaModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))
                ->install($blueprint, true);
        }

        if (in_array('account', $modules, true)) {
            (new AccountModuleInstaller($files, $publisher, $routeInjector, $basePath))
                ->install(true);
        }

        if ($blueprint->usesRoleGroups()) {
            $portalInstaller = new PortalInstaller($publisher, $routeInjector, $basePath);
            foreach ($blueprint->scaffoldablePortals() as $portalSlug) {
                $portalInstaller->install($portalSlug, true);
            }
        }

        if ($blueprint->hasApiChannel() || in_array('api-auth', $modules, true)) {
            (new ApiAuthInstaller($publisher, $routeInjector, $basePath))->install($blueprint, true);
        }

        (new EngineeringInstaller($files, $publisher, $providerInjector, $basePath))->install($blueprint, true);
    }

    private function symlinkAssets(Filesystem $files, ?string $basePath): void
    {
        $base = $basePath ?? base_path();
        $source = LaravelKitServiceProvider::packagePath('assets/vuexy');
        $target = $base.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'admin';

        if (! $files->isDirectory($source)) {
            $this->components->warn("Package assets directory not found: {$source}");

            return;
        }

        $files->ensureDirectoryExists(dirname($target));

        if (is_link($target)) {
            if (realpath($target) === realpath($source)) {
                $this->components->info('Vuexy assets are already symlinked (public/admin -> assets/vuexy).');

                return;
            }
            @unlink($target);
        } elseif ($files->isDirectory($target)) {
            $files->deleteDirectory($target);
        }

        $files->link($source, $target);
        $this->components->info("Symlinked public/admin -> {$source}");
    }

    private function clearCompiledViews(Filesystem $files, string $base): void
    {
        $compiledDir = $base.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'views';

        if (! $files->isDirectory($compiledDir)) {
            return;
        }

        foreach ($files->glob($compiledDir.DIRECTORY_SEPARATOR.'*.php') ?: [] as $compiledFile) {
            $files->delete($compiledFile);
        }
    }

    private function watchLoop(
        Filesystem $files,
        KitManifest $manifest,
        ?string $basePath,
        bool $viewsOnly,
        bool $skipAssets,
    ): int {
        $intervalMs = max(150, (int) $this->option('interval'));
        $watchDirs = [
            LaravelKitServiceProvider::packagePath('stubs'),
            LaravelKitServiceProvider::packagePath('assets/vuexy'),
        ];

        $this->components->info('Watching package stubs/ and assets/vuexy/ for changes... Press Ctrl+C to stop.');
        $snapshot = $this->snapshotDirectories($files, $watchDirs);

        while (true) {
            usleep($intervalMs * 1000);
            clearstatcache();

            $current = $this->snapshotDirectories($files, $watchDirs);
            $changed = $this->diffSnapshots($snapshot, $current);

            if ($changed === []) {
                continue;
            }

            $snapshot = $current;
            $timestamp = date('H:i:s');
            $summary = count($changed) <= 3
                ? implode(', ', $changed)
                : implode(', ', array_slice($changed, 0, 3)).' (+'.(count($changed) - 3).' more)';

            try {
                $elapsedMs = $this->performSync($files, $manifest, $basePath, $viewsOnly, $skipAssets);
                $this->line("  <fg=gray>[{$timestamp}]</> <fg=green>Synced</> {$summary} <fg=gray>({$elapsedMs}ms)</>");
            } catch (Throwable $e) {
                $this->line("  <fg=gray>[{$timestamp}]</> <fg=red>Sync error:</> {$e->getMessage()}");
            }
        }
    }

    /**
     * @param  list<string>  $directories
     * @return array<string, string>
     */
    private function snapshotDirectories(Filesystem $files, array $directories): array
    {
        $packageRoot = LaravelKitServiceProvider::packagePath();
        $snapshot = [];

        foreach ($directories as $dir) {
            if (! $files->isDirectory($dir)) {
                continue;
            }

            foreach ($files->allFiles($dir) as $file) {
                $path = $file->getPathname();
                $relative = ltrim(str_replace($packageRoot, '', $path), '/\\');
                $snapshot[$relative] = $file->getMTime().':'.$file->getSize();
            }
        }

        return $snapshot;
    }

    /**
     * @param  array<string, string>  $previous
     * @param  array<string, string>  $current
     * @return list<string>
     */
    private function diffSnapshots(array $previous, array $current): array
    {
        $changed = [];

        foreach ($current as $path => $signature) {
            if (! isset($previous[$path]) || $previous[$path] !== $signature) {
                $changed[] = $path;
            }
        }

        foreach ($previous as $path => $signature) {
            if (! isset($current[$path])) {
                $changed[] = $path.' (deleted)';
            }
        }

        return $changed;
    }

    private function resolveBasePath(): ?string
    {
        $path = $this->option('path');

        return is_string($path) && trim($path) !== '' ? trim($path) : null;
    }
}
