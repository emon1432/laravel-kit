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

    // Curated Vuexy assets & newly ported vendor libs
    expect($this->tmpDir.'/public/admin/vendor/css/core.css')->toBeFile()
        ->and($this->tmpDir.'/public/admin/css/demo.css')->toBeFile()
        ->and($this->tmpDir.'/public/admin/js/main.js')->toBeFile()
        ->and($this->tmpDir.'/public/admin/vendor/libs/sweetalert2/sweetalert2.js')->toBeFile()
        ->and($this->tmpDir.'/public/admin/vendor/libs/@form-validation/popular.js')->toBeFile()
        ->and($this->tmpDir.'/public/admin/vendor/libs/bs-stepper/bs-stepper.js')->toBeFile()
        ->and($this->tmpDir.'/public/admin/vendor/libs/tagify/tagify.js')->toBeFile()
        ->and($this->tmpDir.'/public/admin/vendor/libs/@algolia/autocomplete-js.js')->toBeFile()
        ->and($this->tmpDir.'/public/admin/vendor/libs/iziToast/iziToast.js')->toBeFile();

    // Mastered Blade layouts & includes
    expect($this->tmpDir.'/resources/views/admin/layouts/app.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/layouts/includes/head.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/layouts/includes/sidebar.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/layouts/includes/navbar.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/layouts/includes/footer.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/admin/layouts/includes/scripts.blade.php')->toBeFile();

    // Reusable Blade UI Components (views + classes)
    expect($this->tmpDir.'/resources/views/components/actions.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/components/status-badge.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/components/user-info.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/components/form-action-button.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/components/contact-info.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/components/total-users.blade.php')->toBeFile()
        ->and($this->tmpDir.'/resources/views/components/permissions-view-modal.blade.php')->toBeFile()
        ->and($this->tmpDir.'/app/View/Components/Actions.php')->toBeFile()
        ->and($this->tmpDir.'/app/View/Components/StatusBadge.php')->toBeFile()
        ->and($this->tmpDir.'/app/View/Components/UserInfo.php')->toBeFile()
        ->and($this->tmpDir.'/app/View/Components/FormActionButton.php')->toBeFile()
        ->and($this->tmpDir.'/app/View/Components/ContactInfo.php')->toBeFile()
        ->and($this->tmpDir.'/app/View/Components/TotalUsers.php')->toBeFile()
        ->and($this->tmpDir.'/app/View/Components/PermissionsViewModal.php')->toBeFile();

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

    // Controllers, Datatable Support & config
    expect($this->tmpDir.'/app/Http/Controllers/Admin/DashboardController.php')->toBeFile()
        ->and($this->tmpDir.'/app/Http/Controllers/Admin/GlobalSearchController.php')->toBeFile()
        ->and($this->tmpDir.'/app/Support/Datatable/ServerSideDatatable.php')->toBeFile()
        ->and($this->tmpDir.'/config/admin-menu.php')->toBeFile()
        ->and($this->tmpDir.'/config/lara-izitoast.php')->toBeFile();

    expect($this->files->get($this->tmpDir.'/config/lara-izitoast.php'))
        ->toContain("'titleSize' => '16'")
        ->toContain("'messageSize' => '14'");

    // Verify lara-izitoast safe override, SweetAlert2, DataTable, FormValidation, and Global Search wiring
    $toastView = $this->tmpDir.'/resources/views/vendor/lara-izitoast/toast.blade.php';
    expect($toastView)->toBeFile();
    expect($this->files->get($toastView))
        ->toContain("collect(session('toasts', []))")
        ->not->toContain('->toArray()');

    $scripts = $this->files->get($this->tmpDir.'/resources/views/admin/layouts/includes/scripts.blade.php');
    expect($scripts)
        ->toContain('vendor.lara-izitoast.toast')
        ->toContain('iziToast.js')
        ->toContain('js-delete-form')
        ->toContain('.common-datatable')
        ->toContain('.common-form')
        ->toContain('.delete-record')
        ->toContain('initAdminGlobalSearch');

    // Syntax validate generated PHP files
    foreach ($this->files->allFiles($this->tmpDir) as $file) {
        if ($file->getExtension() === 'php') {
            $output = [];
            $code = 0;
            exec('php -l '.escapeshellarg($file->getPathname()).' 2>&1', $output, $code);
            expect($code)->toBe(0, 'Syntax error in '.$file->getPathname().': '.implode("\n", $output));
        }
    }
});
