<?php

declare(strict_types=1);

use Emon1432\LaravelKit\Support\KitManifest;
use Illuminate\Filesystem\Filesystem;

function makePhaseFiveApp(Filesystem $files): string
{
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laravel-kit-p5-'.uniqid('', true);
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

    $files->put($dir.DIRECTORY_SEPARATOR.'routes'.DIRECTORY_SEPARATOR.'web.php', <<<'PHP'
<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('welcome'));
PHP);

    return $dir;
}

it('runs kit:install end-to-end for Tier 4 with all optional modules and extra portal', function (): void {
    $files = new Filesystem;
    $tmp = makePhaseFiveApp($files);

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_4,
            '--prefix' => 'admin',
            '--portals' => 'admin,customer,seller',
            '--modules' => 'settings,contact-us,activity-log,trash',
            '--admin-name' => 'Master Admin',
            '--admin-email' => 'master@example.com',
            '--admin-password' => 'secret123',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--path' => $tmp,
        ])->assertSuccessful();

        // Manifest
        $manifest = new KitManifest($files, $tmp);
        expect($manifest->tier())->toBe('tier-4')
            ->and($manifest->read()['portals'])->toContain('admin', 'customer', 'seller')
            ->and($manifest->read()['modules'])->toContain('profile', 'users', 'roles', 'settings', 'contact-us', 'activity-log', 'trash');

        // Optional module files
        expect($tmp.'/app/Models/Setting.php')->toBeFile()
            ->and($tmp.'/app/Support/helpers.php')->toBeFile()
            ->and($tmp.'/app/Providers/SettingsServiceProvider.php')->toBeFile()
            ->and($tmp.'/app/Models/ContactMessage.php')->toBeFile()
            ->and($tmp.'/app/Http/Controllers/ContactController.php')->toBeFile()
            ->and($tmp.'/app/Http/Controllers/Admin/ContactMessageController.php')->toBeFile()
            ->and($tmp.'/app/Models/ActivityLog.php')->toBeFile()
            ->and($tmp.'/app/Traits/LogsActivity.php')->toBeFile()
            ->and($tmp.'/app/Http/Controllers/Admin/ActivityLogController.php')->toBeFile()
            ->and($tmp.'/resources/views/admin/pages/activity-logs/show.blade.php')->toBeFile()
            ->and($tmp.'/app/Http/Controllers/Admin/TrashController.php')->toBeFile()
            ->and($tmp.'/resources/views/admin/pages/trash/index.blade.php')->toBeFile();

        // Extra Seller portal
        expect($tmp.'/app/Http/Controllers/Seller/DashboardController.php')->toBeFile()
            ->and($tmp.'/routes/seller.php')->toBeFile()
            ->and($tmp.'/resources/views/seller/pages/dashboard.blade.php')->toBeFile();

        // Wiring checks
        $webRoutes = $files->get($tmp.'/routes/web.php');
        $adminRoutes = $files->get($tmp.'/routes/admin.php');
        $perms = $files->get($tmp.'/config/permissions.php');
        $bootstrap = $files->get($tmp.'/bootstrap/app.php');
        $providers = $files->get($tmp.'/bootstrap/providers.php');

        expect($webRoutes)->toContain("Route::post('/contact'")
            ->and($adminRoutes)->toContain('SettingController')->toContain('ContactMessageController')->toContain('ActivityLogController')->toContain('TrashController')
            ->and($adminRoutes)->toContain("name('global-search')")->toContain("name('clear-cache')")->toContain("name('show')")->toContain("name('restore')")
            ->and($perms)->toContain("'settings'")->toContain("'contacts'")->toContain("'activity-logs'")->toContain("'trash'")
            ->and($bootstrap)->toContain("base_path('routes/seller.php')")
            ->and($providers)->toContain('App\Providers\SettingsServiceProvider::class');

        // PHP syntax validation on every generated .php file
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

it('adds optional modules via kit:add on an existing Tier 2 app idempotently', function (): void {
    $files = new Filesystem;
    $tmp = makePhaseFiveApp($files);

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_2,
            '--modules' => '',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--no-interaction' => true,
            '--path' => $tmp,
        ])->assertSuccessful();

        expect($tmp.'/app/Models/ActivityLog.php')->not->toBeFile();

        $this->artisan('kit:add', [
            'module' => 'activity-log',
            '--path' => $tmp,
        ])->assertSuccessful();

        // Run a second time to verify idempotency
        $this->artisan('kit:add', [
            'module' => 'activity-log',
            '--path' => $tmp,
        ])->assertSuccessful();

        $this->artisan('kit:add', [
            'module' => 'trash',
            '--path' => $tmp,
        ])->assertSuccessful();

        $this->artisan('kit:add', [
            'module' => 'trash',
            '--path' => $tmp,
        ])->assertSuccessful();

        $manifest = new KitManifest($files, $tmp);
        $menu = $files->get($tmp.'/config/admin-menu.php');

        expect($tmp.'/app/Models/ActivityLog.php')->toBeFile()
            ->and($tmp.'/app/Http/Controllers/Admin/TrashController.php')->toBeFile()
            ->and($manifest->hasModule('activity-log'))->toBeTrue()
            ->and($manifest->hasModule('trash'))->toBeTrue()
            ->and(substr_count($menu, "'key' => 'activity-logs'"))->toBe(1)
            ->and(substr_count($menu, "'key' => 'trash'"))->toBe(1);
    } finally {
        $files->deleteDirectory($tmp);
    }
});

it('scaffolds new portals via kit:portal only on Tier 4 apps', function (): void {
    $files = new Filesystem;
    $tmpTier1 = makePhaseFiveApp($files);
    $tmpTier4 = makePhaseFiveApp($files);

    try {
        // Tier 1 should reject kit:portal
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_1,
            '--modules' => '',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--no-interaction' => true,
            '--path' => $tmpTier1,
        ])->assertSuccessful();

        $this->artisan('kit:portal', [
            'name' => 'logistic',
            '--path' => $tmpTier1,
        ])->assertFailed();

        // Tier 4 should scaffold logistic portal
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_4,
            '--portals' => 'admin,customer',
            '--modules' => '',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--no-interaction' => true,
            '--path' => $tmpTier4,
        ])->assertSuccessful();

        $this->artisan('kit:portal', [
            'name' => 'logistic',
            '--path' => $tmpTier4,
        ])->assertSuccessful();

        $manifest = new KitManifest($files, $tmpTier4);
        expect($tmpTier4.'/app/Http/Controllers/Logistic/DashboardController.php')->toBeFile()
            ->and($tmpTier4.'/routes/logistic.php')->toBeFile()
            ->and($tmpTier4.'/resources/views/logistic/pages/dashboard.blade.php')->toBeFile()
            ->and($manifest->read()['portals'])->toContain('logistic');
    } finally {
        $files->deleteDirectory($tmpTier1);
        $files->deleteDirectory($tmpTier4);
    }
});
