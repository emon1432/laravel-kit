<?php

declare(strict_types=1);

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\KitManifest;
use Illuminate\Filesystem\Filesystem;

function makeBlueprintSandbox(): string
{
    $files = new Filesystem;
    $base = sys_get_temp_dir().'/laravel-kit-bp-feature-'.uniqid();
    $files->ensureDirectoryExists($base.'/bootstrap');
    $files->ensureDirectoryExists($base.'/routes');

    $files->put($base.'/bootstrap/app.php', <<<'PHP'
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
PHP);

    $files->put($base.'/bootstrap/providers.php', <<<'PHP'
<?php

return [
    App\Providers\AppServiceProvider::class,
];
PHP);

    $files->put($base.'/routes/web.php', "<?php\n\nuse Illuminate\Support\Facades\Route;\n");

    return $base;
}

it('installs Tier 5 internal multi-branch ERP with public registration disabled and no customer portal', function (): void {
    $files = new Filesystem;
    $base = makeBlueprintSandbox();

    try {
        $this->artisan('kit:install', [
            '--tier' => 'tier-5',
            '--registration' => 'disabled',
            '--channels' => 'web,api',
            '--quality' => 'strict',
            '--prefix' => 'admin',
            '--portals' => 'admin,branch',
            '--modules' => 'settings',
            '--admin-name' => 'ERP Admin',
            '--admin-email' => 'erp@example.com',
            '--admin-password' => 'secret123',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        $manifest = new KitManifest($files, $base);
        $blueprint = $manifest->blueprint();

        expect($blueprint->preset())->toBe(KitBlueprint::PRESET_TIER_5)
            ->and($blueprint->isScoped())->toBeTrue()
            ->and($blueprint->hasPublicRegistration())->toBeFalse()
            ->and($blueprint->hasApiChannel())->toBeTrue()
            ->and($blueprint->isStrictQuality())->toBeTrue()
            ->and($blueprint->portals())->toBe(['admin', 'branch']);

        // Public registration must be disabled and CreateNewUser must not be generated
        $fortifyConfig = $files->get($base.'/config/fortify.php');
        expect($fortifyConfig)->not->toContain('Features::registration(),')
            ->and($files->exists($base.'/app/Actions/Fortify/CreateNewUser.php'))->toBeFalse();

        // Branch portal should be scaffolded, and kit:portal should work for additional portals
        expect($files->exists($base.'/routes/branch.php'))->toBeTrue();

        $this->artisan('kit:portal', [
            'name' => 'warehouse',
            '--path' => $base,
        ])->assertExitCode(0);

        expect($files->exists($base.'/routes/warehouse.php'))->toBeTrue()
            ->and($manifest->blueprint()->portals())->toContain('warehouse')
            ->and($manifest->blueprint()->hasPublicRegistration())->toBeFalse();
    } finally {
        $files->deleteDirectory($base);
    }
});

it('installs Tier 6 API-First + Admin preset with web and api channels recorded in manifest', function (): void {
    $files = new Filesystem;
    $base = makeBlueprintSandbox();

    try {
        $this->artisan('kit:install', [
            '--tier' => 'tier-6',
            '--prefix' => 'admin',
            '--modules' => 'settings',
            '--admin-name' => 'API Admin',
            '--admin-email' => 'api@example.com',
            '--admin-password' => 'secret123',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        $manifest = new KitManifest($files, $base);
        $blueprint = $manifest->blueprint();

        expect($blueprint->preset())->toBe(KitBlueprint::PRESET_TIER_6)
            ->and($blueprint->usesStandardRbac())->toBeTrue()
            ->and($blueprint->hasPublicRegistration())->toBeTrue()
            ->and($blueprint->hasWebChannel())->toBeTrue()
            ->and($blueprint->hasApiChannel())->toBeTrue()
            ->and($blueprint->usesUserTypeColumn())->toBeTrue();

        // kit:portal should be rejected for standard RBAC Tier 6
        $this->artisan('kit:portal', [
            'name' => 'seller',
            '--path' => $base,
        ])->assertExitCode(1);
    } finally {
        $files->deleteDirectory($base);
    }
});
