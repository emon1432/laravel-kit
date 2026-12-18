<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\MenuInjector;
use Emon1432\LaravelKit\Support\PermissionInjector;
use Emon1432\LaravelKit\Support\ProviderInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;

final class SettingsModuleInstaller
{
    public function __construct(
        private readonly StubPublisher $publisher,
        private readonly RouteInjector $routeInjector,
        private readonly MenuInjector $menuInjector,
        private readonly PermissionInjector $permissionInjector,
        private readonly ProviderInjector $providerInjector,
        private readonly ?string $basePath = null,
    ) {}

    public function install(KitBlueprint|string $blueprintOrTier, bool $overwrite = true): void
    {
        $base = $this->basePath ?? base_path();
        $hasRbac = KitBlueprint::resolve($blueprintOrTier)->hasRbac();

        $this->publisher->publishDirectory('modules/settings/migrations', $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'migrations', [], $overwrite);
        $this->publisher->publishDirectory('modules/settings/Models', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Models', [], $overwrite);
        $this->publisher->publishDirectory('modules/settings/Support', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Support', [], $overwrite);
        $this->publisher->publishDirectory('modules/settings/Providers', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Providers', [], $overwrite);
        $this->publisher->publishDirectory('modules/settings/Http', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http', [], $overwrite);
        $this->publisher->publishDirectory('modules/settings/Actions', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Actions', [], $overwrite);
        $this->publisher->publishDirectory('modules/settings/views', $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views', [], $overwrite);

        $this->providerInjector->register('App\Providers\SettingsServiceProvider::class');

        if ($hasRbac) {
            $this->permissionInjector->inject('settings', ['view', 'edit']);
        }

        $permissionLine = $hasRbac ? "\n        'permission' => 'settings.view'," : '';
        $menuSnippet = <<<PHP
    [
        'key' => 'settings',
        'title' => 'Settings',
        'section' => 'System',
        'order' => 60,
        'icon' => 'ti tabler-settings',
        'route' => 'admin.settings.edit',
        'active_pattern' => 'admin.settings.*',{$permissionLine}
    ],
PHP;
        $this->menuInjector->inject('settings', $menuSnippet);

        $routes = $hasRbac
            ? <<<'PHP'
Route::prefix('settings')->name('settings.')->controller(\App\Http\Controllers\Admin\SettingController::class)->group(function (): void {
    Route::get('/', 'edit')->middleware('permission:settings.view')->name('edit');
    Route::put('/', 'update')->middleware('permission:settings.edit')->name('update');
});
PHP
            : <<<'PHP'
Route::prefix('settings')->name('settings.')->controller(\App\Http\Controllers\Admin\SettingController::class)->group(function (): void {
    Route::get('/', 'edit')->name('edit');
    Route::put('/', 'update')->name('update');
});
PHP;

        $this->routeInjector->injectIntoRouteFile('routes/admin.php', 'settings', $routes);
    }
}
