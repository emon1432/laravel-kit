<?php

declare(strict_types=1);

use Emon1432\LaravelKit\LaravelKitServiceProvider;
use Emon1432\LaravelKit\Support\KitManifest;
use Illuminate\Filesystem\Filesystem;

function makeSyncTestApp(Filesystem $files): string
{
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laravel-kit-sync-'.uniqid('', true);
    $files->makeDirectory($dir.DIRECTORY_SEPARATOR.'bootstrap', 0755, true);
    $files->makeDirectory($dir.DIRECTORY_SEPARATOR.'routes', 0755, true);
    $files->makeDirectory($dir.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'views', 0755, true);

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

    $files->put($dir.DIRECTORY_SEPARATOR.'routes'.DIRECTORY_SEPARATOR.'web.php', <<<'PHP'
<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('welcome'));
PHP);

    return $dir;
}

it('fails kit:sync cleanly when laravel-kit is not initialized', function (): void {
    $files = new Filesystem;
    $tmp = makeSyncTestApp($files);

    try {
        $this->artisan('kit:sync', ['--path' => $tmp])
            ->assertFailed();
    } finally {
        $files->deleteDirectory($tmp);
    }
});

it('re-syncs Blade views and clears compiled views with kit:sync --views-only', function (): void {
    $files = new Filesystem;
    $tmp = makeSyncTestApp($files);

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_2,
            '--prefix' => 'admin',
            '--modules' => 'settings,contact-us,activity-log',
            '--admin-name' => 'Test Admin',
            '--admin-email' => 'admin@example.com',
            '--admin-password' => 'password',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--path' => $tmp,
        ])->assertSuccessful();

        $dashboardView = $tmp.'/resources/views/admin/pages/dashboard.blade.php';
        $actionsComponentView = $tmp.'/resources/views/components/actions.blade.php';
        $controllerFile = $tmp.'/app/Http/Controllers/Admin/DashboardController.php';
        $compiledView = $tmp.'/storage/framework/views/stale_compiled.php';

        $files->put($dashboardView, '<!-- STALE CONTENT -->');
        $files->put($actionsComponentView, '<!-- STALE COMPONENT -->');
        $files->put($controllerFile, '<?php // CUSTOM CONTROLLER MARKER');
        $files->put($compiledView, '<?php // STALE COMPILED BLADE');

        $this->artisan('kit:sync', [
            '--views-only' => true,
            '--path' => $tmp,
        ])->assertSuccessful();

        expect($files->get($dashboardView))->not->toContain('STALE CONTENT')
            ->and($files->get($actionsComponentView))->not->toContain('STALE COMPONENT')
            ->and($files->get($controllerFile))->toContain('CUSTOM CONTROLLER MARKER')
            ->and($files->exists($compiledView))->toBeFalse();
    } finally {
        $files->deleteDirectory($tmp);
    }
});

it('symlinks Vuexy assets and performs full stub sync with kit:sync --symlink-assets', function (): void {
    $files = new Filesystem;
    $tmp = makeSyncTestApp($files);

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_4,
            '--prefix' => 'admin',
            '--portals' => 'admin,customer,seller',
            '--modules' => 'settings,contact-us,activity-log',
            '--admin-name' => 'Test Admin',
            '--admin-email' => 'admin@example.com',
            '--admin-password' => 'password',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--path' => $tmp,
        ])->assertSuccessful();

        $controllerFile = $tmp.'/app/Http/Controllers/Admin/DashboardController.php';
        $files->put($controllerFile, '<?php // OVERWRITTEN');

        $this->artisan('kit:sync', [
            '--symlink-assets' => true,
            '--path' => $tmp,
        ])->assertSuccessful();

        $publicAdmin = $tmp.'/public/admin';
        expect(is_link($publicAdmin))->toBeTrue()
            ->and(realpath($publicAdmin))->toBe(realpath(LaravelKitServiceProvider::packagePath('assets/vuexy')))
            ->and($files->get($controllerFile))->not->toContain('OVERWRITTEN');
    } finally {
        if (is_link($tmp.'/public/admin')) {
            @unlink($tmp.'/public/admin');
        }
        $files->deleteDirectory($tmp);
    }
});
