<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\MenuInjector;
use Emon1432\LaravelKit\Support\PermissionInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;

final class TrashModuleInstaller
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
        $base = $this->basePath ?? base_path();
        $hasRbac = KitBlueprint::resolve($blueprintOrTier)->hasRbac();

        $this->publisher->publishDirectory('modules/trash/Http', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http', [], $overwrite);
        $this->publisher->publishDirectory('modules/trash/views', $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views', [], $overwrite);

        if ($hasRbac) {
            $this->permissionInjector->inject('trash', ['view', 'restore', 'delete']);
        }

        $permissionLine = $hasRbac ? "\n        'permission' => 'trash.view'," : '';
        $menuSnippet = <<<PHP
    [
        'key' => 'trash',
        'title' => 'Trash',
        'section' => 'System',
        'order' => 55,
        'icon' => 'ti tabler-trash',
        'route' => 'admin.trash.index',
        'active_pattern' => 'admin.trash.*',{$permissionLine}
    ],
PHP;
        $this->menuInjector->inject('trash', $menuSnippet);

        $routes = $hasRbac
            ? <<<'PHP'
Route::prefix('trash')->name('trash.')->controller(\App\Http\Controllers\Admin\TrashController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('permission:trash.view')->name('index');
    Route::post('/{table}/{id}/restore', 'restore')->middleware('permission:trash.restore')->name('restore');
    Route::delete('/{table}/{id}', 'destroy')->middleware('permission:trash.delete')->name('destroy');
});
PHP
            : <<<'PHP'
Route::prefix('trash')->name('trash.')->controller(\App\Http\Controllers\Admin\TrashController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('/{table}/{id}/restore', 'restore')->name('restore');
    Route::delete('/{table}/{id}', 'destroy')->name('destroy');
});
PHP;

        $this->routeInjector->injectIntoRouteFile('routes/admin.php', 'trash', $routes);
    }
}
