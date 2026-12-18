<?php

declare(strict_types=1);

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\KitManifest;
use Illuminate\Filesystem\Filesystem;

function makePhase2Sandbox(): string
{
    $files = new Filesystem;
    $base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laravel-kit-p2-'.uniqid('', true);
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

it('installs Tier 4 Multi-Portal with portal menu config and no polymorphic scoping', function (): void {
    $files = new Filesystem;
    $base = makePhase2Sandbox();

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_4,
            '--prefix' => 'admin',
            '--portals' => 'admin,patient,doctor',
            '--modules' => 'settings',
            '--admin-name' => 'Clinic Admin',
            '--admin-email' => 'clinic@example.com',
            '--admin-password' => 'secret123',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        $this->artisan('kit:portal', [
            'name' => 'lab-tech',
            '--path' => $base,
        ])->assertExitCode(0);

        expect($base.'/config/doctor-menu.php')->toBeFile()
            ->and($base.'/routes/doctor.php')->toBeFile()
            ->and($base.'/app/Http/Controllers/Doctor/DashboardController.php')->toBeFile()
            ->and($base.'/resources/views/doctor/pages/dashboard.blade.php')->toBeFile()
            ->and($base.'/config/lab-tech-menu.php')->toBeFile()
            ->and($base.'/routes/lab-tech.php')->toBeFile()
            ->and($base.'/app/Traits/HasGroupRoles.php')->toBeFile()
            ->and($base.'/app/Traits/BelongsToScope.php')->not->toBeFile()
            ->and($base.'/app/Support/ScopeContext.php')->not->toBeFile();

        $doctorView = $files->get($base.'/resources/views/doctor/pages/dashboard.blade.php');
        expect($doctorView)
            ->toContain("@section('portal_menu_config', 'doctor-menu')")
            ->toContain("@section('portal_brand_title', 'Doctor')");

        $doctorMenu = $files->get($base.'/config/doctor-menu.php');
        expect($doctorMenu)->toContain("'route' => 'doctor.dashboard'");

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

it('installs Tier 5 Scoped SaaS with ScopeContext switcher and Invitations module', function (): void {
    $files = new Filesystem;
    $base = makePhase2Sandbox();

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_5,
            '--prefix' => 'admin',
            '--portals' => 'admin,customer,seller',
            '--modules' => 'settings,invitations',
            '--admin-name' => 'SaaS Owner',
            '--admin-email' => 'saas@example.com',
            '--admin-password' => 'secret123',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        $manifest = new KitManifest($files, $base);
        expect($manifest->blueprint()->rbacMode())->toBe(KitBlueprint::RBAC_SCOPED)
            ->and($manifest->hasModule('invitations'))->toBeTrue();

        expect($base.'/app/Support/ScopeContext.php')->toBeFile()
            ->and($base.'/app/Http/Middleware/ResolveActiveScope.php')->toBeFile()
            ->and($base.'/app/Http/Controllers/Admin/ScopeSwitchController.php')->toBeFile()
            ->and($base.'/app/Models/Invitation.php')->toBeFile()
            ->and($base.'/app/Notifications/UserInvitationNotification.php')->toBeFile()
            ->and($base.'/app/Actions/Invitations/CreateInvitationAction.php')->toBeFile()
            ->and($base.'/app/Actions/Invitations/AcceptInvitationAction.php')->toBeFile()
            ->and($base.'/app/Http/Controllers/Admin/InvitationController.php')->toBeFile()
            ->and($base.'/app/Http/Controllers/InvitationAcceptController.php')->toBeFile()
            ->and($base.'/resources/views/admin/pages/invitations/index.blade.php')->toBeFile()
            ->and($base.'/resources/views/admin/auth/accept-invitation.blade.php')->toBeFile()
            ->and($base.'/config/seller-menu.php')->toBeFile();

        $adminRoutes = $files->get($base.'/routes/admin.php');
        $webRoutes = $files->get($base.'/routes/web.php');
        $perms = $files->get($base.'/config/permissions.php');
        $menu = $files->get($base.'/config/admin-menu.php');
        $acceptAction = $files->get($base.'/app/Actions/Invitations/AcceptInvitationAction.php');

        expect($adminRoutes)
            ->toContain('ScopeSwitchController')
            ->toContain("name('scope.switch')")
            ->toContain('InvitationController')
            ->toContain('permission:invitations.view');
        expect($webRoutes)->toContain('InvitationAcceptController');
        expect($perms)->toContain("'invitations'");
        expect($menu)->toContain("'key' => 'invitations'");
        expect($acceptAction)->toContain('$user->assignRole($role, $scope)');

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

it('adds invitations module idempotently via kit:add on a Tier 3 app', function (): void {
    $files = new Filesystem;
    $base = makePhase2Sandbox();

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_3,
            '--modules' => '',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--no-interaction' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        $this->artisan('kit:add', [
            'module' => 'invitations',
            '--path' => $base,
        ])->assertExitCode(0);

        $this->artisan('kit:add', [
            'module' => 'invitations',
            '--path' => $base,
        ])->assertExitCode(0);

        $acceptAction = $files->get($base.'/app/Actions/Invitations/AcceptInvitationAction.php');
        $menu = $files->get($base.'/config/admin-menu.php');

        expect($acceptAction)->toContain('$user->syncRoles([$role->id])')
            ->and(substr_count($menu, "'key' => 'invitations'"))->toBe(1);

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
