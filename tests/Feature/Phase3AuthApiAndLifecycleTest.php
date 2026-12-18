<?php

declare(strict_types=1);

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\KitManifest;
use Illuminate\Filesystem\Filesystem;

function makePhase3Sandbox(): string
{
    $files = new Filesystem;
    $base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laravel-kit-p3-'.uniqid('', true);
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

it('installs Tier 6 with Sanctum API Auth layer, HasApiTokens, and User Lifecycle ops', function (): void {
    $files = new Filesystem;
    $base = makePhase3Sandbox();

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_6,
            '--prefix' => 'admin',
            '--modules' => 'settings',
            '--admin-name' => 'API Master',
            '--admin-email' => 'api@example.com',
            '--admin-password' => 'secret123',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        $manifest = new KitManifest($files, $base);
        expect($manifest->hasApiChannel())->toBeTrue()
            ->and($manifest->hasModule('api-auth'))->toBeTrue();

        expect($base.'/app/Support/ApiResponse.php')->toBeFile()
            ->and($base.'/app/Http/Requests/Api/ApiLoginRequest.php')->toBeFile()
            ->and($base.'/app/Http/Requests/Api/ApiRegisterRequest.php')->toBeFile()
            ->and($base.'/app/Http/Controllers/Api/V1/AuthController.php')->toBeFile()
            ->and($base.'/routes/api.php')->toBeFile()
            ->and($base.'/app/Actions/Admin/SuspendUserAction.php')->toBeFile()
            ->and($base.'/app/Http/Controllers/Admin/ImpersonationController.php')->toBeFile();

        $userModel = $files->get($base.'/app/Models/User.php');
        $bootstrap = $files->get($base.'/bootstrap/app.php');
        $adminRoutes = $files->get($base.'/routes/admin.php');
        $webRoutes = $files->get($base.'/routes/web.php');
        $layout = $files->get($base.'/resources/views/admin/layouts/app.blade.php');

        expect($userModel)
            ->toContain('use Laravel\Sanctum\HasApiTokens;')
            ->toContain('use HasApiTokens;')
            ->toContain('isSuspended()')
            ->toContain('isPendingApproval()');
        expect($bootstrap)->toContain("base_path('routes/api.php')");
        expect($adminRoutes)
            ->toContain("name('suspend')")
            ->toContain("name('unsuspend')")
            ->toContain("name('impersonate')");
        expect($webRoutes)->toContain("name('impersonate.leave')");
        expect($layout)->toContain("session()->has('kit.impersonator_id')");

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

it('adds Sanctum api-auth idempotently to an existing Tier 2 app via kit:add', function (): void {
    $files = new Filesystem;
    $base = makePhase3Sandbox();

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_2,
            '--prefix' => 'admin',
            '--modules' => '',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--no-interaction' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        $manifest = new KitManifest($files, $base);
        expect($manifest->hasApiChannel())->toBeFalse()
            ->and($base.'/routes/api.php')->not->toBeFile();

        $this->artisan('kit:add', [
            'module' => 'api-auth',
            '--path' => $base,
        ])->assertExitCode(0);

        // Second run must be idempotent
        $this->artisan('kit:add', [
            'module' => 'api-auth',
            '--path' => $base,
        ])->assertExitCode(0);

        expect($manifest->hasApiChannel())->toBeTrue()
            ->and($manifest->hasModule('api-auth'))->toBeTrue()
            ->and($base.'/routes/api.php')->toBeFile()
            ->and($files->get($base.'/app/Models/User.php'))->toContain('use HasApiTokens;');

        $bootstrap = $files->get($base.'/bootstrap/app.php');
        expect(substr_count($bootstrap, "base_path('routes/api.php')"))->toBe(1);
    } finally {
        $files->deleteDirectory($base);
    }
});

it('supports approval registration, email verification, 2FA, cover layout, and phone+email login hardening', function (): void {
    $files = new Filesystem;
    $base = makePhase3Sandbox();

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_2,
            '--registration' => KitBlueprint::REG_APPROVAL,
            '--login-field' => 'both',
            '--auth-layout' => 'cover',
            '--email-verification' => true,
            '--two-factor' => true,
            '--prefix' => 'admin',
            '--modules' => 'settings',
            '--admin-name' => 'Hardened Admin',
            '--admin-email' => 'hardened@example.com',
            '--admin-password' => 'secret123',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        $userModel = $files->get($base.'/app/Models/User.php');
        $fortifyConfig = $files->get($base.'/config/fortify.php');
        $createNewUser = $files->get($base.'/app/Actions/Fortify/CreateNewUser.php');
        $fortifyProvider = $files->get($base.'/app/Providers/FortifyServiceProvider.php');
        $activeMiddleware = $files->get($base.'/app/Http/Middleware/EnsureUserIsActive.php');

        expect($userModel)
            ->toContain('implements MustVerifyEmail')
            ->toContain('use TwoFactorAuthenticatable;');

        expect($fortifyConfig)
            ->toContain("env('KIT_AUTH_LAYOUT', 'cover')")
            ->toContain('Features::emailVerification()')
            ->toContain('Features::twoFactorAuthentication(');

        expect($createNewUser)->toContain("'status' => 'pending'");

        expect($fortifyProvider)
            ->toContain("->orWhere('phone', \$identifier)")
            ->toContain('isSuspended()')
            ->toContain('isPendingApproval()');

        expect($activeMiddleware)->toContain("response()->json(['message' => \$message], 403)");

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
