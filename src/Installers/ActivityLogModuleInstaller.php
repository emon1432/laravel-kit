<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\MenuInjector;
use Emon1432\LaravelKit\Support\PermissionInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;

final class ActivityLogModuleInstaller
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

        $this->publisher->publishDirectory('modules/activity-log/migrations', $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'migrations', [], $overwrite);
        $this->publisher->publishDirectory('modules/activity-log/Models', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Models', [], $overwrite);
        $this->publisher->publishDirectory('modules/activity-log/Traits', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Traits', [], $overwrite);
        $this->publisher->publishDirectory('modules/activity-log/Console', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Console', [], $overwrite);
        $this->publisher->publishDirectory('modules/activity-log/Http', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http', [], $overwrite);
        $this->publisher->publishDirectory('modules/activity-log/views', $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views', [], $overwrite);

        if ($hasRbac) {
            $this->permissionInjector->inject('activity-logs', ['view', 'delete']);
        }

        $permissionLine = $hasRbac ? "\n        'permission' => 'activity-logs.view'," : '';
        $menuSnippet = <<<PHP
    [
        'key' => 'activity-logs',
        'title' => 'Activity Logs',
        'section' => 'System',
        'order' => 50,
        'icon' => 'ti tabler-activity',
        'route' => 'admin.activity-logs.index',
        'active_pattern' => 'admin.activity-logs.*',{$permissionLine}
    ],
PHP;
        $this->menuInjector->inject('activity-logs', $menuSnippet);

        $routes = $hasRbac
            ? <<<'PHP'
Route::prefix('activity-logs')->name('activity-logs.')->controller(\App\Http\Controllers\Admin\ActivityLogController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('permission:activity-logs.view')->name('index');
    Route::get('/{activityLog}', 'show')->middleware('permission:activity-logs.view')->name('show');
    Route::delete('/{activityLog}', 'destroy')->middleware('permission:activity-logs.delete')->name('destroy');
});
PHP
            : <<<'PHP'
Route::prefix('activity-logs')->name('activity-logs.')->controller(\App\Http\Controllers\Admin\ActivityLogController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('/{activityLog}', 'show')->name('show');
    Route::delete('/{activityLog}', 'destroy')->name('destroy');
});
PHP;

        $this->routeInjector->injectIntoRouteFile('routes/admin.php', 'activity-logs', $routes);
    }
}
