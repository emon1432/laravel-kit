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
use Emon1432\LaravelKit\Support\ComposerHelper;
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

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

final class InstallCommand extends Command
{
    protected $signature = 'kit:install
        {--tier= : Application preset (tier-1..tier-6, custom)}
        {--rbac= : Override RBAC mode (none, standard, multi-group, scoped)}
        {--registration= : Override public registration mode (disabled, open, approval, invite-only)}
        {--channels= : Override auth channels (comma-separated: web,api)}
        {--login-field= : Login identifier field (email, phone, both)}
        {--auth-layout= : Vuexy auth layout (basic, cover)}
        {--email-verification : Enable Fortify email verification}
        {--two-factor : Enable Fortify two-factor authentication}
        {--quality= : Engineering quality profile (standard, strict)}
        {--prefix= : Admin URL prefix (default: admin)}
        {--modules= : Comma-separated optional modules (settings,contact-us,activity-log,trash,invitations,media,account)}
        {--portals= : Comma-separated role groups/portals (e.g. admin,customer,seller)}
        {--admin-name= : Default Super Admin name}
        {--admin-email= : Default Super Admin email}
        {--admin-password= : Default Super Admin password}
        {--skip-composer : Skip installing laravel/fortify and appslabke/lara-izitoast}
        {--skip-migrate : Skip running migrations and seeders}
        {--force : Overwrite existing files}
        {--path= : Custom target application base path}';

    protected $description = 'Interactively scaffold Vuexy Admin Panel, Capability-Driven Auth/RBAC (Tiers 1-6 + Custom), and core modules.';

    public function handle(Filesystem $files): int
    {
        $basePath = $this->resolveBasePath();
        $overwrite = (bool) $this->option('force');

        $this->components->info('Setting up emon1432/laravel-kit...');

        // 1. Select Application Preset & Capability Blueprint
        $preset = $this->resolveTier();
        if (! in_array($preset, KitBlueprint::VALID_PRESETS, true)) {
            $this->components->error("Invalid tier [{$preset}]. Allowed: ".implode(', ', KitBlueprint::VALID_PRESETS));

            return self::FAILURE;
        }

        try {
            $blueprint = $this->resolveBlueprint($preset);
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        // 2. Portals / Role Groups (Multi-Group & Scoped blueprints)
        $portals = $this->resolvePortals($blueprint);
        $blueprint = $blueprint->withOverrides(['portals' => $portals]);

        // 3. Admin Prefix
        $adminPrefix = $this->resolveAdminPrefix();
        $blueprint = $blueprint->withOverrides(['admin_prefix' => $adminPrefix]);

        // 4. Optional Modules
        $optionalModules = $this->resolveOptionalModules($blueprint);

        // 5. Default Super Admin Account
        [$adminName, $adminEmail, $adminPassword] = $this->resolveAdminCredentials();

        // 6. Composer Dependencies (Fortify, lara-izitoast & optional Sanctum)
        if (! (bool) $this->option('skip-composer')) {
            $packages = ['laravel/fortify', 'appslabke/lara-izitoast'];
            if ($blueprint->hasApiChannel()) {
                $packages[] = 'laravel/sanctum';
            }

            $this->components->task('Installing '.implode(', ', $packages), function () use ($files, $basePath, $packages): void {
                $composer = new ComposerHelper($files, $basePath);
                $composer->requirePackages($packages);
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

        $this->components->task('Configuring Fortify authentication & User model', function () use ($files, $publisher, $routeInjector, $providerInjector, $basePath, $blueprint): void {
            (new FortifyInstaller($files, $publisher, $routeInjector, $providerInjector, $basePath))
                ->install($blueprint, null, true);
        });

        $this->components->task("Installing {$blueprint->rbacMode()} RBAC engine & seeders", function () use ($files, $publisher, $routeInjector, $providerInjector, $basePath, $blueprint, $adminName, $adminEmail, $adminPassword): void {
            (new RbacInstaller($files, $publisher, $routeInjector, $providerInjector, $basePath))->install([
                'blueprint' => $blueprint,
                'admin_name' => $adminName,
                'admin_email' => $adminEmail,
                'admin_password' => $adminPassword,
            ], true);
        });

        // 8. Install Core Modules
        $installedModules = ['profile', 'users'];

        $this->components->task('Installing Profile & Security module', function () use ($publisher, $routeInjector, $basePath): void {
            (new ProfileModuleInstaller($publisher, $routeInjector, $basePath))->install(true);
        });

        $this->components->task('Installing Users CRUD module', function () use ($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath, $blueprint): void {
            (new UserModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true);
        });

        if ($blueprint->hasRbac()) {
            $installedModules[] = 'roles';
            $this->components->task('Installing Roles & Permissions CRUD module', function () use ($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath, $blueprint): void {
                (new RoleModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true);
            });
        }

        // 9. Install Selected Optional Modules
        foreach ($optionalModules as $module) {
            match ($module) {
                'settings' => $this->components->task('Installing System Settings module', function () use ($publisher, $routeInjector, $menuInjector, $permissionInjector, $providerInjector, $basePath, $blueprint): void {
                    (new SettingsModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $providerInjector, $basePath))->install($blueprint, true);
                }),
                'contact-us' => $this->components->task('Installing Contact Us module', function () use ($files, $publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath, $blueprint): void {
                    (new ContactModuleInstaller($files, $publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true);
                }),
                'activity-log' => $this->components->task('Installing Activity Log module', function () use ($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath, $blueprint): void {
                    (new ActivityLogModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true);
                }),
                'trash' => $this->components->task('Installing Trash module', function () use ($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath, $blueprint): void {
                    (new TrashModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true);
                }),
                'invitations' => $this->components->task('Installing Invitations module', function () use ($files, $publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath, $blueprint): void {
                    (new InvitationModuleInstaller($files, $publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true);
                }),
                'media' => $this->components->task('Installing Media Library module', function () use ($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath, $blueprint): void {
                    (new MediaModuleInstaller($publisher, $routeInjector, $menuInjector, $permissionInjector, $basePath))->install($blueprint, true);
                }),
                'account' => $this->components->task('Installing Customer Account module', function () use ($files, $publisher, $routeInjector, $basePath): void {
                    (new AccountModuleInstaller($files, $publisher, $routeInjector, $basePath))->install(true);
                }),
                default => null,
            };

            if (in_array($module, ['settings', 'contact-us', 'activity-log', 'trash', 'invitations', 'media', 'account'], true)) {
                $installedModules[] = $module;
            }
        }

        // 10. Scaffold Extra Role-Group Portals (besides admin & customer)
        if ($blueprint->usesRoleGroups()) {
            $portalInstaller = new PortalInstaller($publisher, $routeInjector, $basePath);
            foreach ($blueprint->scaffoldablePortals() as $portalSlug) {
                $this->components->task("Scaffolding portal [{$portalSlug}]", function () use ($portalInstaller, $portalSlug, $overwrite): void {
                    $portalInstaller->install($portalSlug, $overwrite);
                });
            }
        }

        // 10b. Sanctum API Auth Layer
        if ($blueprint->hasApiChannel()) {
            $installedModules[] = 'api-auth';
            $this->components->task('Installing Sanctum API Auth layer (/api/v1/auth/*)', function () use ($publisher, $routeInjector, $basePath, $blueprint): void {
                (new ApiAuthInstaller($publisher, $routeInjector, $basePath))->install($blueprint, true);
            });
        }

        // 11. Write Kit Manifest (config/kit.php)
        $finalBlueprint = $blueprint->withOverrides([
            'modules' => array_values(array_unique($installedModules)),
        ]);
        $manifest->writeBlueprint($finalBlueprint);

        // 11b. Engineering Standards (Better Defaults, Enums, Quality/CI Pack, Generated Pest Tests, AGENTS.md)
        $this->components->task("Installing engineering standards ({$finalBlueprint->qualityProfile()} profile)", function () use ($files, $publisher, $providerInjector, $basePath, $finalBlueprint): void {
            (new EngineeringInstaller($files, $publisher, $providerInjector, $basePath))
                ->install($finalBlueprint, true);
        });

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
        $this->components->info("Laravel Kit ({$finalBlueprint->preset()}) installed successfully!");
        $this->components->bulletList([
            "Preset: {$finalBlueprint->preset()} (RBAC: {$finalBlueprint->rbacMode()} | Registration: {$finalBlueprint->registrationMode()} | Channels: ".implode(', ', $finalBlueprint->channels()).')',
            "Admin URL: /{$adminPrefix}/dashboard",
            "Admin Email: {$adminEmail}",
            'Installed Modules: '.implode(', ', $finalBlueprint->modules),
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
            label: 'Select your application architecture preset',
            options: [
                KitBlueprint::PRESET_TIER_1 => 'Tier 1: Simple Website + Admin Panel (No registration, no RBAC)',
                KitBlueprint::PRESET_TIER_2 => 'Tier 2: Website + Customer + RBAC Admin (e.g. E-commerce, Booking)',
                KitBlueprint::PRESET_TIER_3 => 'Tier 3: Internal App + RBAC (No public registration — e.g. HR, POS, News)',
                KitBlueprint::PRESET_TIER_4 => 'Tier 4: Multi-Portal / Multi-Group (No scoping — e.g. Hospital, School, Job Portal)',
                KitBlueprint::PRESET_TIER_5 => 'Tier 5: Multi-Tenant / Scoped SaaS & Multi-Vendor (Role Groups + Polymorphic Scoping)',
                KitBlueprint::PRESET_TIER_6 => 'Tier 6: API-First + Admin Panel (Web Admin + Sanctum API)',
                KitBlueprint::PRESET_CUSTOM => 'Custom Architecture (Configure capabilities manually)',
            ],
            default: KitBlueprint::PRESET_TIER_2,
        );
    }

    private function resolveBlueprint(string $preset): KitBlueprint
    {
        $blueprint = KitBlueprint::fromPreset($preset);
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

        $qualityOpt = $this->option('quality');
        if (is_string($qualityOpt) && trim($qualityOpt) !== '') {
            $overrides['quality_profile'] = trim($qualityOpt);
        }

        $authFeatureOverrides = [];
        $loginFieldOpt = $this->option('login-field');
        if (is_string($loginFieldOpt) && trim($loginFieldOpt) !== '') {
            $authFeatureOverrides['login_field'] = trim($loginFieldOpt);
        }

        $authLayoutOpt = $this->option('auth-layout');
        if (is_string($authLayoutOpt) && trim($authLayoutOpt) !== '') {
            $authFeatureOverrides['auth_layout'] = trim($authLayoutOpt);
        }

        if ((bool) $this->option('email-verification')) {
            $authFeatureOverrides['email_verification'] = true;
        }

        if ((bool) $this->option('two-factor')) {
            $authFeatureOverrides['two_factor'] = true;
        }

        if ($authFeatureOverrides !== []) {
            $overrides['auth_features'] = $authFeatureOverrides;
        }

        if ($overrides !== []) {
            $blueprint = $blueprint->withOverrides($overrides);
        }

        if (! $this->input->isInteractive()) {
            return $blueprint;
        }

        $tierWasPassed = is_string($this->option('tier')) && trim($this->option('tier')) !== '';
        $shouldCustomize = $preset === KitBlueprint::PRESET_CUSTOM
            || (! $tierWasPassed && $overrides === [] && confirm('Customize capabilities for this preset?', default: false));

        if (! $shouldCustomize) {
            return $blueprint;
        }

        $rbac = (string) select(
            label: 'Select RBAC depth',
            options: [
                KitBlueprint::RBAC_NONE => 'None (Single-level Admin only)',
                KitBlueprint::RBAC_STANDARD => 'Standard (Roles + Permissions)',
                KitBlueprint::RBAC_MULTI_GROUP => 'Multi-Group / Multi-Portal (Role Groups + Roles, no scoping)',
                KitBlueprint::RBAC_SCOPED => 'Scoped Multi-Tenant (Role Groups + Polymorphic Data Scoping)',
            ],
            default: $blueprint->rbacMode(),
        );

        $registration = (string) select(
            label: 'Select public registration mode',
            options: [
                KitBlueprint::REG_DISABLED => 'Disabled (Admin creates users)',
                KitBlueprint::REG_OPEN => 'Open (Public registration enabled)',
                KitBlueprint::REG_APPROVAL => 'Approval Required (Pending until admin approves)',
                KitBlueprint::REG_INVITE_ONLY => 'Invite-Only (Registration via invitation link)',
            ],
            default: $blueprint->registrationMode(),
        );

        /** @var list<string> $channels */
        $channels = multiselect(
            label: 'Select authentication channels',
            options: [
                KitBlueprint::CHANNEL_WEB => 'Web (Fortify + Blade)',
                KitBlueprint::CHANNEL_API => 'API (Sanctum Token Auth)',
            ],
            default: $blueprint->channels(),
            required: true,
        );

        $qualityProfile = (string) select(
            label: 'Select engineering quality profile',
            options: [
                KitBlueprint::QUALITY_STANDARD => 'Standard (Better Defaults + Pint)',
                KitBlueprint::QUALITY_STRICT => 'Strict (Better Defaults + Pint + Larastan + Rector + CI)',
            ],
            default: $blueprint->qualityProfile(),
        );

        return $blueprint->withOverrides([
            'rbac' => $rbac,
            'registration' => $registration,
            'channels' => $channels,
            'quality_profile' => $qualityProfile,
        ]);
    }

    /**
     * @return list<string>
     */
    private function resolvePortals(KitBlueprint $blueprint): array
    {
        if (! $blueprint->usesRoleGroups()) {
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

        if (! $this->input->isInteractive()) {
            return $blueprint->hasPublicRegistration()
                ? $blueprint->portals()
                : array_values(array_filter($blueprint->portals(), static fn (string $slug): bool => $slug !== 'customer'));
        }

        $defaultPortals = $blueprint->hasPublicRegistration()
            ? ['admin', 'customer', 'seller']
            : ['admin', 'branch'];

        /** @var list<string> $selected */
        $selected = multiselect(
            label: 'Select initial Role Groups / Portals',
            options: [
                'admin' => 'Admin Portal',
                'customer' => 'Customer (Web only, no sub-roles)',
                'seller' => 'Seller / Vendor Portal',
                'branch' => 'Branch / Workspace Portal',
                'logistic' => 'Logistics / Delivery Portal',
            ],
            default: $defaultPortals,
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
    private function resolveOptionalModules(KitBlueprint $blueprint): array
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

        $defaults = $blueprint->hasPublicRegistration()
            ? ['settings', 'contact-us']
            : ['settings'];

        if (($blueprint->scoping['invitations'] ?? false) === true || $blueprint->isInviteOnly()) {
            $defaults[] = 'invitations';
        }

        /** @var list<string> */
        return multiselect(
            label: 'Select optional modules to install',
            options: [
                'settings' => 'System Settings (Key-Value + Cache + setting() helper)',
                'contact-us' => 'Contact Us (Public submission + Admin inquiry inbox)',
                'activity-log' => 'Activity Log (Audit trail + LogsActivity trait)',
                'trash' => 'Trash (Restore or permanently delete soft-deleted records)',
                'invitations' => 'Invitations (Email invite links + scoped/role assignment)',
                'media' => 'Media Library (Upload & manage public files/images)',
                'account' => 'Customer Account (/account profile & password self-service)',
            ],
            default: array_values(array_unique($defaults)),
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
