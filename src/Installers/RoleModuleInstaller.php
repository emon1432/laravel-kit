<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\KitManifest;
use Emon1432\LaravelKit\Support\MenuInjector;
use Emon1432\LaravelKit\Support\PermissionInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;

final class RoleModuleInstaller
{
    public function __construct(
        private readonly StubPublisher $publisher,
        private readonly RouteInjector $routeInjector,
        private readonly MenuInjector $menuInjector,
        private readonly PermissionInjector $permissionInjector,
        private readonly ?string $basePath = null,
    ) {}

    public function install(string $tier, bool $overwrite = true): void
    {
        if ($tier === KitManifest::TIER_1) {
            return;
        }

        $base = $this->basePath ?? base_path();
        $isTierFour = $tier === KitManifest::TIER_4;

        $replacements = [
            'ROLE_GROUP_RULES' => $isTierFour
                ? "'role_group_id' => ['required', 'integer', 'exists:role_groups,id'],"
                : '// Standard RBAC does not scope roles by group.',
            'ROLE_GROUP_MODEL_IMPORT' => $isTierFour ? 'use App\Models\RoleGroup;' : '',
            'ROLE_EAGER_LOAD' => $isTierFour ? "->with('group')" : '',
            'ROLE_GROUP_FILTER' => $isTierFour
                ? "->when(! empty(\$roleGroupId), static fn (\$query) => \$query->where('role_group_id', (int) \$roleGroupId))"
                : '',
            'ROLE_GROUPS_VIEW_DATA' => $isTierFour
                ? "'roleGroups' => RoleGroup::query()->where('status', 'active')->orderBy('name')->get(),"
                : "'roleGroups' => collect(),",
        ];

        $this->publisher->publishDirectory(
            'modules/roles/Http',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http',
            $replacements,
            $overwrite,
        );

        $this->publisher->publishDirectory(
            'modules/roles/Actions',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Actions',
            $replacements,
            $overwrite,
        );

        $this->publisher->publishDirectory(
            'modules/roles/views',
            $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views',
            [],
            $overwrite,
        );

        $this->permissionInjector->inject('roles', ['view', 'create', 'edit', 'delete']);

        $menuSnippet = <<<'PHP'
    [
        'key' => 'roles',
        'title' => 'Roles & Permissions',
        'section' => 'User Management',
        'order' => 30,
        'icon' => 'ti tabler-shield-lock',
        'route' => 'admin.roles.index',
        'active_pattern' => 'admin.roles.*',
        'permission' => 'roles.view',
    ],
PHP;
        $this->menuInjector->inject('roles', $menuSnippet);

        $routes = <<<'PHP'
Route::prefix('roles')->name('roles.')->controller(\App\Http\Controllers\Admin\RoleController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('permission:roles.view')->name('index');
    Route::get('/create', 'create')->middleware('permission:roles.create')->name('create');
    Route::post('/', 'store')->middleware('permission:roles.create')->name('store');
    Route::get('/{role}/edit', 'edit')->middleware('permission:roles.edit')->name('edit');
    Route::put('/{role}', 'update')->middleware('permission:roles.edit')->name('update');
    Route::delete('/{role}', 'destroy')->middleware('permission:roles.delete')->name('destroy');
});
PHP;

        $this->routeInjector->injectIntoRouteFile('routes/admin.php', 'roles', $routes);
    }
}
