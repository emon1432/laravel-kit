<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Console\Commands;

use Emon1432\LaravelKit\Installers\ActivityLogModuleInstaller;
use Emon1432\LaravelKit\Installers\ContactModuleInstaller;
use Emon1432\LaravelKit\Installers\FortifyInstaller;
use Emon1432\LaravelKit\Installers\PortalInstaller;
use Emon1432\LaravelKit\Installers\ProfileModuleInstaller;
use Emon1432\LaravelKit\Installers\RbacInstaller;
use Emon1432\LaravelKit\Installers\RoleModuleInstaller;
use Emon1432\LaravelKit\Installers\SettingsModuleInstaller;
use Emon1432\LaravelKit\Installers\TrashModuleInstaller;
use Emon1432\LaravelKit\Installers\UserModuleInstaller;
use Emon1432\LaravelKit\Installers\VuexyInstaller;
use Emon1432\LaravelKit\Support\ComposerHelper;
use Emon1432\LaravelKit\Support\KitManifest;
use Emon1432\LaravelKit\Support\MenuInjector;
use Emon1432\LaravelKit\Support\PermissionInjector;
use Emon1432\LaravelKit\Support\ProviderInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

final class InstallCommand extends Command
{
    protected $signature = 'kit:install
        {--tier= : Application tier (tier-1, tier-2, tier-3, tier-4)}
        {--prefix= : Admin URL prefix (default: admin)}
        {--modules= : Comma-separated optional modules (settings,contact-us,activity-log)}
        {--portals= : Comma-separated Tier 4 role groups/portals (e.g. admin,customer,seller)}
        {--admin-name= : Default Super Admin name}
        {--admin-email= : Default Super Admin email}
        {--admin-password= : Default Super Admin password}
        {--skip-composer : Skip installing laravel/fortify and appslabke/lara-izitoast}
        {--skip-migrate : Skip running migrations and seeders}
        {--force : Overwrite existing files}
        {--path= : Custom target application base path}';

    protected $description = 'Interactively scaffold Vuexy Admin Panel, 4-Tier Auth & RBAC, and core modules.';

    public function handle(Filesystem $files): int
    {
        $basePath = $this->resolveBasePath();
        $overwrite = (bool) $this->option('force');

        $this->components->info('Setting up emon1432/laravel-kit...');

        // 1. Select Application Tier
        $tier = $this->resolveTier();
        if (! in_array($tier, KitManifest::VALID_TIERS, true)) {
            $this->components->error("Invalid tier [{$tier}]. Allowed: ".implode(', ', KitManifest::VALID_TIERS));

            return self::FAILURE;
        }

        // 2. Portals / Role Groups (Tier 4)
        $portals = $this->resolvePortals($tier);

        // 3. Admin Prefix
        $adminPrefix = $this->resolveAdminPrefix();

        // 4. Optional Modules
        $optionalModules = $this->resolveOptionalModules($tier);

        // 5. Default Super Admin Account
        [$adminName, $adminEmail, $adminPassword] = $this->resolveAdminCredentials();

        // 6. Composer Dependencies (Fortify & lara-izitoast)
        if (! (bool) $this->option('skip-composer')) {
            $this->components->task('Installing laravel/fortify & appslabke/lara-izitoast', function () use ($files, $basePath): void {
                $composer = new ComposerHelper($files, $basePath);
                $composer->requirePackages([
                    'laravel/fortify',
                    'appslabke/lara-izitoast',
                ]);
            });

            if (class_exists('LaraIzitoast\\LaraIzitoastServiceProvider')) {
                $this->components->task('Publishing lara-izitoast views & assets', function (): void {
                    $this->callSilent('vendor:publish', [
                        '--provider' => 'LaraIzitoast\\LaraIzitoastServiceProvider',
                        '--force' => true,
                    ]);
                });
            }
        }

        // Initialize shared support services
        $publisher = new StubPublisher($files);
        $routeInjector = new RouteInjector($files, $basePath);
        $menuInjector = new MenuInjector($files, $basePath);
        $permissionInjector = new PermissionInjector($files, $basePath);
        $providerInjector = new ProviderInjector($files, $basePath);
        $manifest = new KitManifest($files, $basePath);

        // 7. Install Core Stack
        $this->components->task('Publishing Vuexy assets & mastered Blade layouts', function () use ($files, $publisher, $basePath, $overwrite): void {
            (new VuexyInstaller($files, $publisher, $basePath))->install($overwrite);
        });

        $this->components->task('Configuring Fortify authentication & User model', function () use ($files, $publisher, $routeInjector, $providerInjector, $basePath, $tier, $adminPrefix): void {
            (new FortifyInstaller($files, $publisher, $routeInjector, $providerInjector, $basePath))
                ->install($tier, $adminPrefix, true);
        });

        $this->components->task("Installing {$tier} RBAC engine & seeders", function () use ($files, $publisher, $routeInjector, $providerInjector, $basePath, $tier, $adminName, $adminEmail, $adminPassword, $portals): void {
            (new RbacInstaller($files, $publisher, $routeInjector, $providerInjector, $basePath))->install([
                'tier' => $tier,
                'admin_name' => $adminName,
                'admin_email' => $adminEmail,
                'admin_password' => $adminPassword,
                'portals' => $portals,
            ], true);
        });

        // 8. Install Core Modules
        $installedModules = ['profile', 'users'];

        $this->components->task('Installing Profile & Security module', function () use ($publisher, $routeInjector, $basePath): void {
            (new ProfileModuleInstaller($publisher, $routeInjector, $basePath))->install(true);
        });

        $this->components->task('Installing Users CRUD module', function () use ($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath, $tier): void {
            (new UserModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($tier, true);
        });

        if ($tier !== KitManifest::TIER_1) {
            $installedModules[] = 'roles';
            $this->components->task('Installing Roles & Permissions CRUD module', function () use ($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath, $tier): void {
                (new RoleModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($tier, true);
            });
        }

        // 9. Install Selected Optional Modules
        foreach ($optionalModules as $module) {
            match ($module) {
                'settings' => $this->components->task('Installing System Settings module', function () use ($publisher, $routeInjector, $menuInjector, $permissionInjector, $providerInjector, $basePath, $tier): void {
                    (new SettingsModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $providerInjector, $basePath))->install($tier, true);
                }),
                'contact-us' => $this->components->task('Installing Contact Us module', function () use ($files, $publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath, $tier): void {
                    (new ContactModuleInstaller($files, $publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($tier, true);
                }),
                'activity-log' => $this->components->task('Installing Activity Log module', function () use ($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath, $tier): void {
                    (new ActivityLogModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($tier, true);
                }),
                'trash' => $this->components->task('Installing Trash module', function () use ($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath, $tier): void {
                    (new TrashModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($tier, true);
                }),
                default => null,
            };

            if (in_array($module, ['settings', 'contact-us', 'activity-log', 'trash'], true)) {
                $installedModules[] = $module;
            }
        }

        // 10. Scaffold Extra Tier 4 Portals (besides admin & customer)
        if ($tier === KitManifest::TIER_4) {
            $portalInstaller = new PortalInstaller($publisher, $routeInjector, $basePath);
            foreach ($portals as $portalSlug) {
                if (in_array($portalSlug, ['admin', 'customer'], true)) {
                    continue;
                }
                $this->components->task("Scaffolding Tier 4 portal [{$portalSlug}]", function () use ($portalInstaller, $portalSlug, $overwrite): void {
                    $portalInstaller->install($portalSlug, $overwrite);
                });
            }
        }

        // 11. Write Kit Manifest (config/kit.php)
        $manifest->write([
            'tier' => $tier,
            'admin_prefix' => $adminPrefix,
            'portals' => $portals,
            'modules' => array_values(array_unique($installedModules)),
        ]);

        // 12. Optional Migrations & Seeding
        if (! (bool) $this->option('skip-migrate')) {
            $shouldMigrate = $this->input->isInteractive()
                ? confirm('Run database migrations and seed the default admin account now?', default: true)
                : false;

            if ($shouldMigrate) {
                $this->call('migrate');
                $this->call('db:seed', ['--class' => 'Database\\Seeders\\KitDatabaseSeeder']);
            }
        }

        $this->newLine();
        $this->components->info("Laravel Kit ({$tier}) installed successfully!");
        $this->components->bulletList([
            "Admin URL: /{$adminPrefix}/dashboard",
            "Admin Email: {$adminEmail}",
            'Installed Modules: '.implode(', ', array_values(array_unique($installedModules))),
            'Next: Run `php artisan vendor:publish --provider="LaraIzitoast\\LaraIzitoastServiceProvider" --force` and `php artisan storage:link`.',
        ]);

        return self::SUCCESS;
    }

    private function resolveBasePath(): ?string
    {
        $path = $this->option('path');

        return is_string($path) && trim($path) !== '' ? trim($path) : null;
    }

    private function resolveTier(): string
    {
        $tierOption = $this->option('tier');
        if (is_string($tierOption) && trim($tierOption) !== '') {
            return trim($tierOption);
        }

        return (string) select(
            label: 'Select your application architecture tier',
            options: [
                KitManifest::TIER_1 => 'Tier 1: Simple Website + Admin Panel (No registration, no RBAC)',
                KitManifest::TIER_2 => 'Tier 2: Website + Customer + RBAC Admin (e.g. E-commerce)',
                KitManifest::TIER_3 => 'Tier 3: Admin Panel + RBAC (No public registration — e.g. News Portal, Blog, HR, POS)',
                KitManifest::TIER_4 => 'Tier 4: Multi-Group + Polymorphic Scoped RBAC (e.g. Multi-vendor, SaaS)',
            ],
            default: KitManifest::TIER_2,
        );
    }

    /**
     * @return list<string>
     */
    private function resolvePortals(string $tier): array
    {
        if ($tier !== KitManifest::TIER_4) {
            return ['admin'];
        }

        $portalsOption = $this->option('portals');
        if (is_string($portalsOption) && trim($portalsOption) !== '') {
            $parsed = array_filter(array_map(
                static fn (string $item): string => Str::slug(trim($item)),
                explode(',', $portalsOption),
            ));

            return array_values(array_unique(array_merge(['admin'], $parsed)));
        }

        /** @var list<string> $selected */
        $selected = multiselect(
            label: 'Select initial Role Groups / Portals',
            options: [
                'admin' => 'Admin Portal',
                'customer' => 'Customer (Web only, no sub-roles)',
                'seller' => 'Seller / Vendor Portal',
                'logistic' => 'Logistics / Delivery Portal',
            ],
            default: ['admin', 'customer', 'seller'],
            required: true,
        );

        return array_values(array_unique(array_merge(['admin'], $selected)));
    }

    private function resolveAdminPrefix(): string
    {
        $prefixOption = $this->option('prefix');
        if (is_string($prefixOption) && trim($prefixOption) !== '') {
            return trim($prefixOption, '/');
        }

        if (! $this->input->isInteractive()) {
            return 'admin';
        }

        return trim(text(
            label: 'Admin URL prefix',
            default: 'admin',
            required: true,
        ), '/');
    }

    /**
     * @return list<string>
     */
    private function resolveOptionalModules(string $tier): array
    {
        $modulesOption = $this->option('modules');
        if (is_string($modulesOption)) {
            if (trim($modulesOption) === '') {
                return [];
            }

            return array_values(array_filter(array_map('trim', explode(',', $modulesOption))));
        }

        if (! $this->input->isInteractive()) {
            return ['settings'];
        }

        $defaults = $tier === KitManifest::TIER_3
            ? ['settings']
            : ['settings', 'contact-us'];

        /** @var list<string> */
        return multiselect(
            label: 'Select optional modules to install',
            options: [
                'settings' => 'System Settings (Key-Value + Cache + setting() helper)',
                'contact-us' => 'Contact Us (Public submission + Admin inquiry inbox)',
                'activity-log' => 'Activity Log (Audit trail + LogsActivity trait)',
                'trash' => 'Trash (Restore or permanently delete soft-deleted records)',
            ],
            default: $defaults,
        );
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function resolveAdminCredentials(): array
    {
        $name = $this->option('admin-name');
        $email = $this->option('admin-email');
        $pass = $this->option('admin-password');

        if (! $this->input->isInteractive()) {
            return [
                is_string($name) && $name !== '' ? $name : 'Super Admin',
                is_string($email) && $email !== '' ? $email : 'admin@example.com',
                is_string($pass) && $pass !== '' ? $pass : 'password',
            ];
        }

        $resolvedName = is_string($name) && $name !== ''
            ? $name
            : text(label: 'Default Admin Name', default: 'Super Admin', required: true);

        $resolvedEmail = is_string($email) && $email !== ''
            ? $email
            : text(label: 'Default Admin Email', default: 'admin@example.com', required: true);

        $resolvedPassword = is_string($pass) && $pass !== ''
            ? $pass
            : password(label: 'Default Admin Password (leave blank for "password")');

        return [
            $resolvedName,
            $resolvedEmail,
            $resolvedPassword !== '' ? $resolvedPassword : 'password',
        ];
    }
}
