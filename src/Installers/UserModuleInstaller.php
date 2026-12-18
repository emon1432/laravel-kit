<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\MenuInjector;
use Emon1432\LaravelKit\Support\PermissionInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;

final class UserModuleInstaller
{
    public function __construct(
        private readonly StubPublisher $publisher,
        private readonly RouteInjector $routeInjector,
        private readonly MenuInjector $menuInjector,
        private readonly PermissionInjector $permissionInjector,
        private readonly ?string $basePath = null,
    ) {}

    public function install(KitBlueprint|string $blueprintOrTier, bool $overwrite = true): void
    {
        $blueprint = KitBlueprint::resolve($blueprintOrTier);
        $base = $this->basePath ?? base_path();
        $hasRbac = $blueprint->hasRbac();
        $usesUserType = $blueprint->usesUserTypeColumn();
        $usesRoleGroups = $blueprint->usesRoleGroups();

        $userTypeRules = $usesUserType
            ? "'user_type' => ['required', Rule::in(['admin', 'customer'])],"
            : '// No user_type field in this blueprint.';

        $roleRules = $hasRbac
            ? "'role_ids' => ['nullable', 'array'],\n            'role_ids.*' => ['integer', 'exists:roles,id'],"
            : '// No role assignment when RBAC is disabled.';

        $roleSyncLogic = match (true) {
            $usesRoleGroups => "if (array_key_exists('role_ids', \$validated)) {\n                \$user->syncGlobalRoles(array_map('intval', (array) \$validated['role_ids']));\n            }",
            $hasRbac => "if (array_key_exists('role_ids', \$validated)) {\n                \$user->syncRoles(array_map('intval', (array) \$validated['role_ids']));\n            }",
            default => '// No role syncing when RBAC is disabled.',
        };

        $replacements = [
            'USER_TYPE_RULES' => $userTypeRules,
            'ROLE_RULES' => $roleRules,
            'ROLE_SYNC_LOGIC' => $roleSyncLogic,
            'ROLE_MODEL_IMPORT' => $hasRbac ? 'use App\Models\Role;' : '',
            'USER_EAGER_LOAD' => $hasRbac ? "->with('roles')" : '',
            'ROLES_VIEW_DATA' => $hasRbac
                ? "'roles' => Role::query()->where('status', 'active')->orderBy('name')->get(),"
                : "'roles' => collect(),",
            'USER_LOAD_ROLES' => $hasRbac ? "\$user->load('roles');" : '// No roles relation in Tier 1.',
        ];

        $this->publisher->publishDirectory(
            'modules/users/Http',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http',
            $replacements,
            $overwrite,
        );

        $this->publisher->publishDirectory(
            'modules/users/Actions',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Actions',
            $replacements,
            $overwrite,
        );

        $this->publisher->publishDirectory(
            'modules/users/views',
            $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views',
            [],
            $overwrite,
        );

        if ($hasRbac) {
            $this->permissionInjector->inject('users', ['view', 'create', 'edit', 'delete']);
        }

        $permissionLine = $hasRbac ? "\n        'permission' => 'users.view'," : '';
        $menuSnippet = <<<PHP
    [
        'key' => 'users',
        'title' => 'Users',
        'section' => 'User Management',
        'order' => 20,
        'icon' => 'ti tabler-users-group',
        'route' => 'admin.users.index',
        'active_pattern' => 'admin.users.*',{$permissionLine}
    ],
PHP;
        $this->menuInjector->inject('users', $menuSnippet);

        $routes = $hasRbac
            ? <<<'PHP'
Route::prefix('users')->name('users.')->controller(\App\Http\Controllers\Admin\UserController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('permission:users.view')->name('index');
    Route::get('/create', 'create')->middleware('permission:users.create')->name('create');
    Route::post('/', 'store')->middleware('permission:users.create')->name('store');
    Route::get('/{user}/edit', 'edit')->middleware('permission:users.edit')->name('edit');
    Route::put('/{user}', 'update')->middleware('permission:users.edit')->name('update');
    Route::patch('/{user}/toggle-status', 'toggleStatus')->middleware('permission:users.edit')->name('toggle-status');
    Route::patch('/{user}/suspend', 'suspend')->middleware('permission:users.edit')->name('suspend');
    Route::patch('/{user}/unsuspend', 'unsuspend')->middleware('permission:users.edit')->name('unsuspend');
    Route::post('/{user}/impersonate', [\App\Http\Controllers\Admin\ImpersonationController::class, 'start'])->middleware('permission:users.edit')->name('impersonate');
    Route::delete('/{user}', 'destroy')->middleware('permission:users.delete')->name('destroy');
});
PHP
            : <<<'PHP'
Route::prefix('users')->name('users.')->controller(\App\Http\Controllers\Admin\UserController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/{user}/edit', 'edit')->name('edit');
    Route::put('/{user}', 'update')->name('update');
    Route::patch('/{user}/toggle-status', 'toggleStatus')->name('toggle-status');
    Route::patch('/{user}/suspend', 'suspend')->name('suspend');
    Route::patch('/{user}/unsuspend', 'unsuspend')->name('unsuspend');
    Route::post('/{user}/impersonate', [\App\Http\Controllers\Admin\ImpersonationController::class, 'start'])->name('impersonate');
    Route::delete('/{user}', 'destroy')->name('destroy');
});
PHP;

        $this->routeInjector->injectIntoRouteFile('routes/admin.php', 'users', $routes);

        $webRoutesPath = $base.DIRECTORY_SEPARATOR.'routes'.DIRECTORY_SEPARATOR.'web.php';
        if (is_file($webRoutesPath)) {
            $leaveRoute = "Route::post('/impersonate/leave', [\\App\\Http\\Controllers\\Admin\\ImpersonationController::class, 'leave'])->middleware(['web', 'auth'])->name('impersonate.leave');";
            $this->routeInjector->injectIntoRouteFile('routes/web.php', 'impersonation-leave', $leaveRoute);
        }
    }
}
