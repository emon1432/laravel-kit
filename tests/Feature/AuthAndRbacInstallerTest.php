<?php

declare(strict_types=1);

use Emon1432\LaravelKit\Installers\FortifyInstaller;
use Emon1432\LaravelKit\Installers\RbacInstaller;
use Emon1432\LaravelKit\Support\KitManifest;
use Emon1432\LaravelKit\Support\ProviderInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Filesystem\Filesystem;

function makeSkeletonApp(Filesystem $files): string
{
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laravel-kit-auth-'.uniqid('', true);
    $files->makeDirectory($dir.DIRECTORY_SEPARATOR.'bootstrap', 0755, true);
    $files->makeDirectory($dir.DIRECTORY_SEPARATOR.'routes', 0755, true);

    $files->put($dir.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php', <<<'PHP'
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
PHP);

    $files->put($dir.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'providers.php', <<<'PHP'
<?php

return [
    App\Providers\AppServiceProvider::class,
];
PHP);

    return $dir;
}

it('installs Tier 1 cleanly with zero RBAC tables or middleware', function (): void {
    $files = new Filesystem;
    $tmp = makeSkeletonApp($files);

    try {
        $publisher = new StubPublisher($files);
        $routes = new RouteInjector($files, $tmp);
        $providers = new ProviderInjector($files, $tmp);

        (new FortifyInstaller($files, $publisher, $routes, $providers, $tmp))->install(KitManifest::TIER_1, 'admin');
        (new RbacInstaller($files, $publisher, $routes, $providers, $tmp))->install([
            'tier' => KitManifest::TIER_1,
            'admin_email' => 'owner@site.test',
        ]);

        expect($tmp.'/app/Models/User.php')->toBeFile()
            ->and($tmp.'/config/fortify.php')->toBeFile()
            ->and($tmp.'/app/Actions/Fortify/ResetUserPassword.php')->toBeFile()
            ->and($tmp.'/database/seeders/KitDatabaseSeeder.php')->toBeFile()
            ->and($tmp.'/config/permissions.php')->not->toBeFile()
            ->and($tmp.'/app/Models/Role.php')->not->toBeFile()
            ->and($tmp.'/app/Actions/Fortify/CreateNewUser.php')->not->toBeFile();

        $fortify = $files->get($tmp.'/config/fortify.php');
        expect($fortify)
            ->toContain("'auth_layout'")
            ->not->toContain('Features::registration()');

        $providersFile = $files->get($tmp.'/bootstrap/providers.php');
        expect($providersFile)
            ->toContain('App\Providers\FortifyServiceProvider::class')
            ->not->toContain('RbacServiceProvider');
    } finally {
        $files->deleteDirectory($tmp);
    }
});

it('installs Tier 2 with customer registration, admin middleware, and standard 2-table RBAC', function (): void {
    $files = new Filesystem;
    $tmp = makeSkeletonApp($files);

    try {
        $publisher = new StubPublisher($files);
        $routes = new RouteInjector($files, $tmp);
        $providers = new ProviderInjector($files, $tmp);

        (new FortifyInstaller($files, $publisher, $routes, $providers, $tmp))->install(KitManifest::TIER_2, 'admin');
        (new RbacInstaller($files, $publisher, $routes, $providers, $tmp))->install(['tier' => KitManifest::TIER_2]);

        expect($tmp.'/app/Actions/Fortify/CreateNewUser.php')->toBeFile()
            ->and($tmp.'/app/Actions/Fortify/ResetUserPassword.php')->toBeFile()
            ->and($tmp.'/app/Http/Middleware/EnsureUserIsAdmin.php')->toBeFile()
            ->and($tmp.'/app/Models/Role.php')->toBeFile()
            ->and($tmp.'/app/Traits/HasRoles.php')->toBeFile()
            ->and($tmp.'/app/Http/Middleware/EnsurePermission.php')->toBeFile()
            ->and($tmp.'/app/Providers/RbacServiceProvider.php')->toBeFile()
            ->and($tmp.'/config/permissions.php')->toBeFile()
            ->and($tmp.'/app/Models/RoleGroup.php')->not->toBeFile();

        $bootstrap = $files->get($tmp.'/bootstrap/app.php');
        expect($bootstrap)
            ->toContain("'admin' => \\App\\Http\\Middleware\\EnsureUserIsAdmin::class")
            ->toContain("'permission' => \\App\\Http\\Middleware\\EnsurePermission::class");

        $fortifyProvider = $files->get($tmp.'/app/Providers/FortifyServiceProvider.php');
        expect($fortifyProvider)
            ->toContain("Fortify::registerView(static fn () => view('admin.auth.register'))")
            ->toContain('Fortify::createUsersUsing(\App\Actions\Fortify\CreateNewUser::class)')
            ->toContain('Fortify::resetUserPasswordsUsing(\App\Actions\Fortify\ResetUserPassword::class)')
            ->toContain('ValidationException::withMessages');

        $createNewUser = $files->get($tmp.'/app/Actions/Fortify/CreateNewUser.php');
        expect($createNewUser)->toContain("'terms' => ['accepted']");

        $fortifyConfig = $files->get($tmp.'/config/fortify.php');
        expect($fortifyConfig)
            ->toContain('Features::registration()')
            ->toContain("'auth_layout'")
            ->toContain("'register' => '/'");
    } finally {
        $files->deleteDirectory($tmp);
    }
});

it('installs Tier 3 internal app without public registration and with standard RBAC', function (): void {
    $files = new Filesystem;
    $tmp = makeSkeletonApp($files);

    try {
        $publisher = new StubPublisher($files);
        $routes = new RouteInjector($files, $tmp);
        $providers = new ProviderInjector($files, $tmp);

        (new FortifyInstaller($files, $publisher, $routes, $providers, $tmp))->install(KitManifest::TIER_3, 'admin');
        (new RbacInstaller($files, $publisher, $routes, $providers, $tmp))->install(['tier' => KitManifest::TIER_3]);

        expect($tmp.'/app/Actions/Fortify/CreateNewUser.php')->not->toBeFile()
            ->and($tmp.'/app/Http/Middleware/EnsureUserIsAdmin.php')->not->toBeFile()
            ->and($tmp.'/app/Models/Role.php')->toBeFile()
            ->and($tmp.'/app/Traits/HasRoles.php')->toBeFile();
    } finally {
        $files->deleteDirectory($tmp);
    }
});

it('installs Tier 4 with multi-group RBAC (HasGroupRoles, role_groups) without polymorphic scoping', function (): void {
    $files = new Filesystem;
    $tmp = makeSkeletonApp($files);

    try {
        $publisher = new StubPublisher($files);
        $routes = new RouteInjector($files, $tmp);
        $providers = new ProviderInjector($files, $tmp);

        (new FortifyInstaller($files, $publisher, $routes, $providers, $tmp))->install(KitManifest::TIER_4, 'admin');
        (new RbacInstaller($files, $publisher, $routes, $providers, $tmp))->install([
            'tier' => KitManifest::TIER_4,
            'portals' => ['admin', 'customer', 'seller', 'logistic'],
        ]);

        expect($tmp.'/app/Models/RoleGroup.php')->toBeFile()
            ->and($tmp.'/app/Models/Role.php')->toBeFile()
            ->and($tmp.'/app/Models/RoleUser.php')->toBeFile()
            ->and($tmp.'/app/Traits/HasGroupRoles.php')->toBeFile()
            ->and($tmp.'/app/Http/Middleware/EnsureRoleGroup.php')->toBeFile()
            ->and($tmp.'/app/Http/Middleware/EnsurePermission.php')->toBeFile()
            ->and($tmp.'/app/Traits/HasScopedRoles.php')->not->toBeFile()
            ->and($tmp.'/app/Traits/BelongsToScope.php')->not->toBeFile()
            ->and($tmp.'/app/Http/Middleware/EnsureScopeAccess.php')->not->toBeFile()
            ->and($tmp.'/app/Support/ScopeContext.php')->not->toBeFile();

        $seeder = $files->get($tmp.'/database/seeders/KitDatabaseSeeder.php');
        expect($seeder)
            ->toContain("'slug' => 'seller'")
            ->toContain("'slug' => 'logistic'");

        // Verify every generated PHP file has valid PHP syntax
        foreach ($files->allFiles($tmp) as $file) {
            if ($file->getExtension() === 'php') {
                $output = [];
                $code = 0;
                exec('php -l '.escapeshellarg($file->getPathname()).' 2>&1', $output, $code);
                expect($code)->toBe(0, 'Syntax error in '.$file->getPathname().': '.implode("\n", $output));
            }
        }
    } finally {
        $files->deleteDirectory($tmp);
    }
});

it('installs Tier 5 with role_groups, polymorphic scoped roles, BelongsToScope, ScopeContext, and all middlewares', function (): void {
    $files = new Filesystem;
    $tmp = makeSkeletonApp($files);

    try {
        $publisher = new StubPublisher($files);
        $routes = new RouteInjector($files, $tmp);
        $providers = new ProviderInjector($files, $tmp);

        (new FortifyInstaller($files, $publisher, $routes, $providers, $tmp))->install(KitManifest::TIER_5, 'admin');
        (new RbacInstaller($files, $publisher, $routes, $providers, $tmp))->install([
            'tier' => KitManifest::TIER_5,
            'portals' => ['admin', 'customer', 'seller', 'logistic'],
        ]);

        expect($tmp.'/app/Models/RoleGroup.php')->toBeFile()
            ->and($tmp.'/app/Models/Role.php')->toBeFile()
            ->and($tmp.'/app/Models/RoleUser.php')->toBeFile()
            ->and($tmp.'/app/Traits/HasScopedRoles.php')->toBeFile()
            ->and($tmp.'/app/Traits/BelongsToScope.php')->toBeFile()
            ->and($tmp.'/app/Support/ScopeContext.php')->toBeFile()
            ->and($tmp.'/app/Http/Middleware/EnsureRoleGroup.php')->toBeFile()
            ->and($tmp.'/app/Http/Middleware/EnsurePermission.php')->toBeFile()
            ->and($tmp.'/app/Http/Middleware/EnsureScopeAccess.php')->toBeFile()
            ->and($tmp.'/app/Http/Middleware/ResolveActiveScope.php')->toBeFile()
            ->and($tmp.'/app/Http/Controllers/Admin/ScopeSwitchController.php')->toBeFile();

        $seeder = $files->get($tmp.'/database/seeders/KitDatabaseSeeder.php');
        expect($seeder)
            ->toContain("'slug' => 'seller'")
            ->toContain("'slug' => 'logistic'");

        $bootstrap = $files->get($tmp.'/bootstrap/app.php');
        expect($bootstrap)
            ->toContain("'scope.access' => \\App\\Http\\Middleware\\EnsureScopeAccess::class")
            ->toContain("'scope.resolve' => \\App\\Http\\Middleware\\ResolveActiveScope::class");

        // Verify every generated PHP file has valid PHP syntax
        foreach ($files->allFiles($tmp) as $file) {
            if ($file->getExtension() === 'php') {
                $output = [];
                $code = 0;
                exec('php -l '.escapeshellarg($file->getPathname()).' 2>&1', $output, $code);
                expect($code)->toBe(0, 'Syntax error in '.$file->getPathname().': '.implode("\n", $output));
            }
        }
    } finally {
        $files->deleteDirectory($tmp);
    }
});
