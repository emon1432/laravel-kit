<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\ProviderInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

final class RbacInstaller
{
    public function __construct(
        private readonly Filesystem $files,
        private readonly StubPublisher $publisher,
        private readonly RouteInjector $routeInjector,
        private readonly ProviderInjector $providerInjector,
        private readonly ?string $basePath = null,
    ) {}

    /**
     * @param  array{
     *     tier?: string,
     *     blueprint?: KitBlueprint,
     *     admin_name?: string,
     *     admin_email?: string,
     *     admin_password?: string,
     *     portals?: list<string>
     * }  $options
     */
    public function install(array $options, bool $overwrite = true): void
    {
        $base = $this->basePath ?? base_path();
        $blueprint = isset($options['blueprint']) && $options['blueprint'] instanceof KitBlueprint
            ? $options['blueprint']
            : KitBlueprint::fromPreset((string) ($options['tier'] ?? KitBlueprint::PRESET_TIER_1));

        if (isset($options['portals']) && is_array($options['portals'])) {
            $blueprint = $blueprint->withOverrides(['portals' => $options['portals']]);
        }

        $adminName = (string) ($options['admin_name'] ?? 'Super Admin');
        $adminEmail = (string) ($options['admin_email'] ?? 'admin@example.com');
        $adminPassword = (string) ($options['admin_password'] ?? 'password');

        if (! $blueprint->hasRbac()) {
            // No RBAC tables or middleware — only seed the default admin user.
            $this->publisher->publish(
                'auth/Seeders/KitDatabaseSeeder.php.stub',
                $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'seeders'.DIRECTORY_SEPARATOR.'KitDatabaseSeeder.php',
                [
                    'ADMIN_NAME' => addslashes($adminName),
                    'ADMIN_EMAIL' => addslashes($adminEmail),
                    'ADMIN_PASSWORD' => addslashes($adminPassword),
                ],
                $overwrite,
            );

            return;
        }

        // All RBAC-enabled blueprints use config/permissions.php
        $this->publisher->publish(
            'config/permissions.php.stub',
            $base.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'permissions.php',
            [],
            false,
        );

        if ($blueprint->usesRoleGroups()) {
            $this->installScopedRbac($base, $adminName, $adminEmail, $adminPassword, $blueprint->portals(), $overwrite);

            return;
        }

        $this->installStandardRbac($base, $blueprint, $adminName, $adminEmail, $adminPassword, $overwrite);
    }

    private function installStandardRbac(
        string $base,
        KitBlueprint $blueprint,
        string $adminName,
        string $adminEmail,
        string $adminPassword,
        bool $overwrite,
    ): void {
        $this->publisher->publishDirectory('rbac/standard/migrations', $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'migrations', [], $overwrite);
        $this->publisher->publishDirectory('rbac/standard/Models', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Models', [], $overwrite);
        $this->publisher->publishDirectory('rbac/standard/Traits', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Traits', [], $overwrite);
        $this->publisher->publishDirectory('rbac/standard/Http/Middleware', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Middleware', [], $overwrite);
        $this->publisher->publishDirectory('rbac/standard/Providers', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Providers', [], $overwrite);

        $adminExtra = $blueprint->usesUserTypeColumn()
            ? "'user_type' => 'admin',"
            : '// Standard internal user.';

        $this->publisher->publish(
            'rbac/standard/Seeders/KitDatabaseSeeder.php.stub',
            $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'seeders'.DIRECTORY_SEPARATOR.'KitDatabaseSeeder.php',
            [
                'ADMIN_NAME' => addslashes($adminName),
                'ADMIN_EMAIL' => addslashes($adminEmail),
                'ADMIN_PASSWORD' => addslashes($adminPassword),
                'ADMIN_EXTRA_ATTRIBUTES' => $adminExtra,
            ],
            $overwrite,
        );

        $this->routeInjector->registerMiddlewareAliases([
            'permission' => '\App\Http\Middleware\EnsurePermission::class',
        ]);
        $this->providerInjector->register('App\Providers\RbacServiceProvider::class');
    }

    /**
     * @param  list<string>  $portals
     */
    private function installScopedRbac(
        string $base,
        string $adminName,
        string $adminEmail,
        string $adminPassword,
        array $portals,
        bool $overwrite,
    ): void {
        $this->publisher->publishDirectory('rbac/scoped/migrations', $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'migrations', [], $overwrite);
        $this->publisher->publishDirectory('rbac/scoped/Models', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Models', [], $overwrite);
        $this->publisher->publishDirectory('rbac/scoped/Traits', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Traits', [], $overwrite);
        $this->publisher->publishDirectory('rbac/scoped/Http/Middleware', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Middleware', [], $overwrite);
        $this->publisher->publishDirectory('rbac/scoped/Providers', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Providers', [], $overwrite);

        $normalizedPortals = array_values(array_unique(array_merge(['admin'], $portals)));
        $groupLines = [];

        foreach ($normalizedPortals as $slug) {
            $slug = Str::slug($slug);
            $name = Str::headline($slug);
            $isCustomer = $slug === 'customer';
            $portalPrefix = $isCustomer ? 'null' : "'{$slug}'";
            $hasSubRoles = $isCustomer ? 'false' : 'true';

            $groupLines[] = "                ['name' => '{$name}', 'slug' => '{$slug}', 'portal_prefix' => {$portalPrefix}, 'has_sub_roles' => {$hasSubRoles}, 'status' => 'active'],";
        }

        $this->publisher->publish(
            'rbac/scoped/Seeders/KitDatabaseSeeder.php.stub',
            $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'seeders'.DIRECTORY_SEPARATOR.'KitDatabaseSeeder.php',
            [
                'ADMIN_NAME' => addslashes($adminName),
                'ADMIN_EMAIL' => addslashes($adminEmail),
                'ADMIN_PASSWORD' => addslashes($adminPassword),
                'ROLE_GROUPS_SEED' => implode("\n", $groupLines),
            ],
            $overwrite,
        );

        $this->routeInjector->registerMiddlewareAliases([
            'role.group' => '\App\Http\Middleware\EnsureRoleGroup::class',
            'permission' => '\App\Http\Middleware\EnsurePermission::class',
            'scope.access' => '\App\Http\Middleware\EnsureScopeAccess::class',
        ]);
        $this->providerInjector->register('App\Providers\RbacServiceProvider::class');
    }

    public function files(): Filesystem
    {
        return $this->files;
    }
}
