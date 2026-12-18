<?php

declare(strict_types=1);

use Emon1432\LaravelKit\Installers\VuexyInstaller;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Filesystem\Filesystem;

beforeEach(function (): void {
    $this->files = new Filesystem;
    $this->tmpDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laravel-kit-vuexy-'.uniqid('', true);
    $this->files->makeDirectory($this->tmpDir, 0755, true);
});

afterEach(function (): void {
    if (isset($this->tmpDir) && $this->files->isDirectory($this->tmpDir)) {
        $this->files->deleteDirectory($this->tmpDir);
    }
});

it('installs curated Vuexy assets, mastered Blade layouts, auth views, controller, and admin menu config', function (): void {
    $installer = new VuexyInstaller($this->files, new StubPublisher($this->files), $this->tmpDir);

    $installer->install();

    // Curated Vuexy assets
    expect($this->tmpDir.'/public/admin/vendor/css/core.css')->toBeFile()
        ->and($this->tmpDir.'/public/admin/css/demo.css')->toBeFile()
        ->and($this->tmpDir.'/public/admin/js/main.js')->toBeFile()
        ->and($this->tmpDir.'/public/admin/vendor/libs/sweetalert2/sweetalert2.js')->toBeFile();

    // Mastered Blade layouts & includes
    expect($this->tmpDir.'/resources/views/admin/layouts/app.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/layouts/includes/head.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/layouts/includes/sidebar.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/layouts/includes/navbar.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/layouts/includes/footer.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/layouts/includes/scripts.blade.php')->toBeFile();

    // Auth, dashboard & welcome views
    expect($this->tmpDir.'/resources/views/admin/auth/layout.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/auth/partials/brand.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/auth/login.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/auth/register.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/auth/forgot-password.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/auth/reset-password.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/pages/dashboard.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/welcome.blade.php')->toBeFile();

    $welcome = $this->files->get($this->tmpDir.'/resources/views/welcome.blade.php');
    expect($welcome)
        ->toContain('welcome-hero')
        ->toContain('data-bs-theme-value')
        ->toContain("route('login')");

    $authLayout = $this->files->get($this->tmpDir.'/resources/views/admin/auth/layout.blade.php');
    expect($authLayout)
        ->toContain('data-bs-theme-value')
        ->toContain('js-auth-form')
        ->toContain('js-password-strength')
        ->toContain('js-caps-warning')
        ->toContain('authentication-cover');

    // Controller & config
    expect($this->tmpDir.'/app/Http/Controllers/Admin/DashboardController.php')->toBeFile()
        ->and($this->tmpDir.'/config/admin-menu.php')->toBeFile();

    // Verify lara-izitoast and SweetAlert2 wiring
    $scripts = $this->files->get($this->tmpDir.'/resources/views/admin/layouts/includes/scripts.blade.php');
    expect($scripts)
        ->toContain('vendor.lara-izitoast.toast')
        ->toContain('iziToast.js')
        ->toContain('js-delete-form');
});
