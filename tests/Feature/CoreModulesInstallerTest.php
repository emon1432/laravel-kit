<?php

declare(strict_types=1);

use Emon1432\LaravelKit\Installers\ProfileModuleInstaller;
use Emon1432\LaravelKit\Installers\RoleModuleInstaller;
use Emon1432\LaravelKit\Installers\UserModuleInstaller;
use Emon1432\LaravelKit\Support\KitManifest;
use Emon1432\LaravelKit\Support\MenuInjector;
use Emon1432\LaravelKit\Support\PermissionInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Filesystem\Filesystem;

function makeCoreModulesSkeleton(Filesystem $files): string
{
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laravel-kit-core-'.uniqid('', true);
    $files->makeDirectory($dir.DIRECTORY_SEPARATOR.'config', 0755, true);
    $files->makeDirectory($dir.DIRECTORY_SEPARATOR.'routes', 0755, true);

    $files->put(
        $dir.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'admin-menu.php',
        "<?php\n\nreturn [\n    ".MenuInjector::MARKER."\n];\n"
    );

    $files->put(
        $dir.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'permissions.php',
        "<?php\n\nreturn [\n    ".PermissionInjector::MARKER."\n];\n"
    );

    $files->put(
        $dir.DIRECTORY_SEPARATOR.'routes'.DIRECTORY_SEPARATOR.'admin.php',
        "<?php\n\nuse Illuminate\Support\Facades\Route;\n\n".RouteInjector::ROUTE_MARKER."\n"
    );

    return $dir;
}

function assertAllPhpFilesValidSyntax(Filesystem $files, string $dir): void
{
    foreach ($files->allFiles($dir) as $file) {
        if ($file->getExtension() === 'php') {
            $output = [];
            $code = 0;
            exec('php -l '.escapeshellarg($file->getPathname()).' 2>&1', $output, $code);
            expect($code)->toBe(0, 'Syntax error in '.$file->getPathname().': '.implode("\n", $output));
        }
    }
}

it('installs Profile and Users modules in Tier 1 without RBAC or Roles module', function (): void {
    $files = new Filesystem;
    $tmp = makeCoreModulesSkeleton($files);

    try {
        $publisher = new StubPublisher($files);
        $routes = new RouteInjector($files, $tmp);
        $menu = new MenuInjector($files, $tmp);
        $permissions = new PermissionInjector($files, $tmp);

        (new ProfileModuleInstaller($publisher, $routes, $tmp))->install();
        (new UserModuleInstaller($publisher, $routes, $menu, $permissions, $tmp))->install(KitManifest::TIER_1);
        (new RoleModuleInstaller($publisher, $routes, $menu, $permissions, $tmp))->install(KitManifest::TIER_1);

        expect($tmp.'/app/Http/Controllers/Admin/ProfileController.php')->toBeFile()
            ->and($tmp.'/resources/views/admin/pages/profile/edit.blade.php')->toBeFile()
            ->and($tmp.'/app/Http/Controllers/Admin/UserController.php')->toBeFile()
            ->and($tmp.'/app/Actions/Admin/SaveUserAction.php')->toBeFile()
            ->and($tmp.'/resources/views/admin/pages/users/index.blade.php')->toBeFile()
            ->and($tmp.'/resources/views/admin/pages/users/form.blade.php')->toBeFile()
            ->and($tmp.'/app/Http/Controllers/Admin/RoleController.php')->not->toBeFile();

        $adminRoutes = $files->get($tmp.'/routes/admin.php');
        expect($adminRoutes)
            ->toContain("prefix('profile')")
            ->toContain("prefix('users')")
            ->not->toContain('permission:users.');

        $adminMenu = $files->get($tmp.'/config/admin-menu.php');
        expect($adminMenu)
            ->toContain("'key' => 'users'")
            ->not->toContain("'permission' => 'users.view'");

        assertAllPhpFilesValidSyntax($files, $tmp);
    } finally {
        $files->deleteDirectory($tmp);
    }
});

it('installs Users and Roles modules in Tier 2 with user_type and syncRoles', function (): void {
    $files = new Filesystem;
    $tmp = makeCoreModulesSkeleton($files);

    try {
        $publisher = new StubPublisher($files);
        $routes = new RouteInjector($files, $tmp);
        $menu = new MenuInjector($files, $tmp);
        $permissions = new PermissionInjector($files, $tmp);

        (new ProfileModuleInstaller($publisher, $routes, $tmp))->install();
        (new UserModuleInstaller($publisher, $routes, $menu, $permissions, $tmp))->install(KitManifest::TIER_2);
        (new RoleModuleInstaller($publisher, $routes, $menu, $permissions, $tmp))->install(KitManifest::TIER_2);

        $storeUserReq = $files->get($tmp.'/app/Http/Requests/Admin/StoreUserRequest.php');
        $saveUserAction = $files->get($tmp.'/app/Actions/Admin/SaveUserAction.php');
        $storeRoleReq = $files->get($tmp.'/app/Http/Requests/Admin/StoreRoleRequest.php');

        expect($storeUserReq)->toContain("'user_type'")->toContain("'role_ids'")
            ->and($saveUserAction)->toContain('syncRoles(')
            ->and($storeRoleReq)->not->toContain('role_group_id')
            ->and($tmp.'/resources/views/admin/pages/roles/index.blade.php')->toBeFile()
            ->and($tmp.'/resources/views/admin/pages/roles/form.blade.php')->toBeFile();

        $permsConfig = $files->get($tmp.'/config/permissions.php');
        expect($permsConfig)
            ->toContain("'users' => ['view', 'create', 'edit', 'delete']")
            ->toContain("'roles' => ['view', 'create', 'edit', 'delete']");

        assertAllPhpFilesValidSyntax($files, $tmp);
    } finally {
        $files->deleteDirectory($tmp);
    }
});

it('installs Users and Roles modules in Tier 4 with syncGlobalRoles, role_group_id, and idempotency', function (): void {
    $files = new Filesystem;
    $tmp = makeCoreModulesSkeleton($files);

    try {
        $publisher = new StubPublisher($files);
        $routes = new RouteInjector($files, $tmp);
        $menu = new MenuInjector($files, $tmp);
        $permissions = new PermissionInjector($files, $tmp);

        $userInstaller = new UserModuleInstaller($publisher, $routes, $menu, $permissions, $tmp);
        $roleInstaller = new RoleModuleInstaller($publisher, $routes, $menu, $permissions, $tmp);

        // Run twice to verify idempotency
        $userInstaller->install(KitManifest::TIER_4);
        $roleInstaller->install(KitManifest::TIER_4);
        $userInstaller->install(KitManifest::TIER_4);
        $roleInstaller->install(KitManifest::TIER_4);

        $saveUserAction = $files->get($tmp.'/app/Actions/Admin/SaveUserAction.php');
        $storeRoleReq = $files->get($tmp.'/app/Http/Requests/Admin/StoreRoleRequest.php');
        $adminRoutes = $files->get($tmp.'/routes/admin.php');
        $adminMenu = $files->get($tmp.'/config/admin-menu.php');
        $permsConfig = $files->get($tmp.'/config/permissions.php');

        expect($saveUserAction)->toContain('syncGlobalRoles(')
            ->and($storeRoleReq)->toContain("'role_group_id'")
            ->and(substr_count($adminRoutes, '[kit-module:users]'))->toBe(1)
            ->and(substr_count($adminRoutes, '[kit-module:roles]'))->toBe(1)
            ->and(substr_count($adminMenu, "'key' => 'users'"))->toBe(1)
            ->and(substr_count($adminMenu, "'key' => 'roles'"))->toBe(1)
            ->and(substr_count($permsConfig, "'users' =>"))->toBe(1)
            ->and(substr_count($permsConfig, "'roles' =>"))->toBe(1);

        assertAllPhpFilesValidSyntax($files, $tmp);
    } finally {
        $files->deleteDirectory($tmp);
    }
});
