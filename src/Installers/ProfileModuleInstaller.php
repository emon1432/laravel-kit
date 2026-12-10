<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;

final class ProfileModuleInstaller
{
    public function __construct(
        private readonly StubPublisher $publisher,
        private readonly RouteInjector $routeInjector,
        private readonly ?string $basePath = null,
    ) {}

    public function install(bool $overwrite = true): void
    {
        $base = $this->basePath ?? base_path();

        $this->publisher->publishDirectory(
            'modules/profile/Http',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http',
            [],
            $overwrite,
        );

        $this->publisher->publishDirectory(
            'modules/profile/views',
            $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views',
            [],
            $overwrite,
        );

        $routes = <<<'PHP'
Route::controller(\App\Http\Controllers\Admin\ProfileController::class)
    ->prefix('profile')
    ->name('profile.')
    ->group(function (): void {
        Route::get('/', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::put('/password', 'updatePassword')->name('password');
    });
PHP;

        $this->routeInjector->injectIntoRouteFile('routes/admin.php', 'profile', $routes);
    }
}
