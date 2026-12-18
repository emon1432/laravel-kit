<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\MenuInjector;
use Emon1432\LaravelKit\Support\PermissionInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;

final class MediaModuleInstaller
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

        $this->publisher->publishDirectory('modules/media/migrations', $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'migrations', [], $overwrite);
        $this->publisher->publishDirectory('modules/media/Models', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Models', [], $overwrite);
        $this->publisher->publishDirectory('modules/media/Actions', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Actions', [], $overwrite);
        $this->publisher->publishDirectory('modules/media/Http', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http', [], $overwrite);
        $this->publisher->publishDirectory('modules/media/views', $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views', [], $overwrite);

        if ($hasRbac) {
            $this->permissionInjector->inject('media', ['view', 'create', 'delete']);
        }

        $permissionLine = $hasRbac ? "\n        'permission' => 'media.view'," : '';
        $menuSnippet = <<<PHP
    [
        'key' => 'media',
        'title' => 'Media Library',
        'section' => 'Content',
        'order' => 35,
        'icon' => 'ti tabler-photo',
        'route' => 'admin.media.index',
        'active_pattern' => 'admin.media.*',{$permissionLine}
    ],
PHP;
        $this->menuInjector->inject('media', $menuSnippet);

        $routes = $hasRbac
            ? <<<'PHP'
Route::prefix('media')->name('media.')->controller(\App\Http\Controllers\Admin\MediaController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('permission:media.view')->name('index');
    Route::post('/', 'store')->middleware('permission:media.create')->name('store');
    Route::delete('/{media}', 'destroy')->middleware('permission:media.delete')->name('destroy');
});
PHP
            : <<<'PHP'
Route::prefix('media')->name('media.')->controller(\App\Http\Controllers\Admin\MediaController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::delete('/{media}', 'destroy')->name('destroy');
});
PHP;

        $this->routeInjector->injectIntoRouteFile('routes/admin.php', 'media', $routes);
    }
}
