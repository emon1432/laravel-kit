<?php

declare(strict_types=1);

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\KitManifest;
use Illuminate\Filesystem\Filesystem;

function makePhase4Sandbox(): string
{
    $files = new Filesystem;
    $base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laravel-kit-p4-'.uniqid('', true);
    $files->makeDirectory($base.DIRECTORY_SEPARATOR.'bootstrap', 0755, true);
    $files->makeDirectory($base.DIRECTORY_SEPARATOR.'routes', 0755, true);

    $files->put($base.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php', <<<'PHP'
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

    $files->put($base.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'providers.php', <<<'PHP'
<?php

return [
    App\Providers\AppServiceProvider::class,
];
PHP);

    $files->put($base.DIRECTORY_SEPARATOR.'routes'.DIRECTORY_SEPARATOR.'web.php', "<?php\n\nuse Illuminate\Support\Facades\Route;\n");

    return $base;
}

it('generates full Vuexy CRUD module via kit:make-crud with soft-deletes and BelongsToScope', function (): void {
    $files = new Filesystem;
    $base = makePhase4Sandbox();

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_5,
            '--prefix' => 'admin',
            '--portals' => 'admin,seller',
            '--modules' => 'settings',
            '--admin-name' => 'SaaS Admin',
            '--admin-email' => 'saas@example.com',
            '--admin-password' => 'secret123',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        $this->artisan('kit:make-crud', [
            'model' => 'Product',
            '--fields' => 'name:string,price:decimal,is_active:boolean,status:enum,description:text',
            '--soft-deletes' => true,
            '--scoped' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        // Running again with --force must not duplicate routes, menu, permissions, or migration
        $this->artisan('kit:make-crud', [
            'model' => 'Product',
            '--fields' => 'name:string,price:decimal,is_active:boolean,status:enum,description:text',
            '--soft-deletes' => true,
            '--scoped' => true,
            '--force' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        $migrations = $files->glob($base.'/database/migrations/*create_products_table.php');
        expect($migrations)->toHaveCount(1);

        expect($base.'/app/Models/Product.php')->toBeFile()
            ->and($base.'/app/Http/Requests/Admin/StoreProductRequest.php')->toBeFile()
            ->and($base.'/app/Http/Requests/Admin/UpdateProductRequest.php')->toBeFile()
            ->and($base.'/app/Actions/Admin/SaveProductAction.php')->toBeFile()
            ->and($base.'/app/Http/Controllers/Admin/ProductController.php')->toBeFile()
            ->and($base.'/resources/views/admin/pages/products/index.blade.php')->toBeFile()
            ->and($base.'/resources/views/admin/pages/products/form.blade.php')->toBeFile()
            ->and($base.'/tests/Feature/Admin/ProductTest.php')->toBeFile();

        $modelContent = $files->get($base.'/app/Models/Product.php');
        $adminRoutes = $files->get($base.'/routes/admin.php');
        $menu = $files->get($base.'/config/admin-menu.php');
        $perms = $files->get($base.'/config/permissions.php');

        expect($modelContent)
            ->toContain('use SoftDeletes;')
            ->toContain('use BelongsToScope;')
            ->toContain("'price' => 'decimal:2'")
            ->toContain("'is_active' => 'boolean'");

        expect($adminRoutes)->toContain('ProductController')->toContain('permission:products.view');
        expect(substr_count($menu, "'key' => 'products'"))->toBe(1);
        expect($perms)->toContain("'products'");

        foreach ($files->allFiles($base) as $file) {
            if ($file->getExtension() === 'php') {
                $output = [];
                $code = 0;
                exec('php -l '.escapeshellarg($file->getPathname()).' 2>&1', $output, $code);
                expect($code)->toBe(0, 'Syntax error in '.$file->getPathname().': '.implode("\n", $output));
            }
        }
    } finally {
        $files->deleteDirectory($base);
    }
});

it('installs media library, customer account area, announcement banner, and activity log purge', function (): void {
    $files = new Filesystem;
    $base = makePhase4Sandbox();

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_2,
            '--prefix' => 'admin',
            '--modules' => 'settings,activity-log,media,account',
            '--admin-name' => 'Shop Admin',
            '--admin-email' => 'shop@example.com',
            '--admin-password' => 'secret123',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        // Idempotent kit:add checks
        $this->artisan('kit:add', ['module' => 'media', '--path' => $base])->assertExitCode(0);
        $this->artisan('kit:add', ['module' => 'account', '--path' => $base])->assertExitCode(0);

        expect($base.'/app/Models/Media.php')->toBeFile()
            ->and($base.'/app/Actions/Media/UploadMediaAction.php')->toBeFile()
            ->and($base.'/app/Http/Controllers/Admin/MediaController.php')->toBeFile()
            ->and($base.'/resources/views/admin/pages/media/index.blade.php')->toBeFile()
            ->and($base.'/app/Http/Controllers/Account/AccountController.php')->toBeFile()
            ->and($base.'/resources/views/account/dashboard.blade.php')->toBeFile()
            ->and($base.'/app/Console/Commands/PurgeActivityLogsCommand.php')->toBeFile();

        $activityModel = $files->get($base.'/app/Models/ActivityLog.php');
        $layout = $files->get($base.'/resources/views/admin/layouts/app.blade.php');
        $webRoutes = $files->get($base.'/routes/web.php');
        $menu = $files->get($base.'/config/admin-menu.php');
        $perms = $files->get($base.'/config/permissions.php');

        expect($activityModel)->toContain('use MassPrunable;')->toContain('public function prunable()');
        expect($layout)->toContain("setting('announcement_enabled'");
        expect($webRoutes)->toContain("prefix('account')")->toContain('AccountController');
        expect(substr_count($menu, "'key' => 'media'"))->toBe(1);
        expect($perms)->toContain("'media'");

        foreach ($files->allFiles($base) as $file) {
            if ($file->getExtension() === 'php') {
                $output = [];
                $code = 0;
                exec('php -l '.escapeshellarg($file->getPathname()).' 2>&1', $output, $code);
                expect($code)->toBe(0, 'Syntax error in '.$file->getPathname().': '.implode("\n", $output));
            }
        }
    } finally {
        $files->deleteDirectory($base);
    }
});

it('upgrades a Tier 1 app to Tier 2 with Sanctum API via kit:upgrade', function (): void {
    $files = new Filesystem;
    $base = makePhase4Sandbox();

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_1,
            '--prefix' => 'admin',
            '--modules' => 'settings',
            '--admin-name' => 'Starter Admin',
            '--admin-email' => 'starter@example.com',
            '--admin-password' => 'secret123',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        $manifest = new KitManifest($files, $base);
        expect($manifest->hasRbac())->toBeFalse()
            ->and($manifest->hasApiChannel())->toBeFalse()
            ->and($base.'/app/Models/Role.php')->not->toBeFile();

        $this->artisan('kit:upgrade', [
            '--tier' => KitManifest::TIER_2,
            '--channels' => 'web,api',
            '--path' => $base,
        ])->assertExitCode(0);

        $upgraded = $manifest->blueprint();
        expect($upgraded->preset())->toBe(KitBlueprint::PRESET_TIER_2)
            ->and($upgraded->usesStandardRbac())->toBeTrue()
            ->and($upgraded->hasApiChannel())->toBeTrue()
            ->and($upgraded->modules)->toContain('settings', 'roles', 'api-auth');

        expect($base.'/app/Models/Role.php')->toBeFile()
            ->and($base.'/app/Http/Controllers/Admin/RoleController.php')->toBeFile()
            ->and($base.'/routes/api.php')->toBeFile()
            ->and($files->get($base.'/app/Models/User.php'))->toContain('use HasApiTokens;');

        foreach ($files->allFiles($base) as $file) {
            if ($file->getExtension() === 'php') {
                $output = [];
                $code = 0;
                exec('php -l '.escapeshellarg($file->getPathname()).' 2>&1', $output, $code);
                expect($code)->toBe(0, 'Syntax error in '.$file->getPathname().': '.implode("\n", $output));
            }
        }
    } finally {
        $files->deleteDirectory($base);
    }
});
