<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Filesystem\Filesystem;

final class AccountModuleInstaller
{
    public function __construct(
        private readonly Filesystem $files,
        private readonly StubPublisher $publisher,
        private readonly RouteInjector $routeInjector,
        private readonly ?string $basePath = null,
    ) {}

    public function install(bool $overwrite = true): void
    {
        $base = $this->basePath ?? base_path();

        $this->publisher->publishDirectory('modules/account/Http', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http', [], $overwrite);
        $this->publisher->publishDirectory('modules/account/views', $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views', [], $overwrite);

        $webRoutesPath = $base.DIRECTORY_SEPARATOR.'routes'.DIRECTORY_SEPARATOR.'web.php';
        if ($this->files->exists($webRoutesPath)) {
            $routes = <<<'PHP'
Route::middleware(['web', 'auth', 'active'])->prefix('account')->name('account.')->controller(\App\Http\Controllers\Account\AccountController::class)->group(function (): void {
    Route::get('/', 'index')->name('dashboard');
    Route::put('/profile', 'updateProfile')->name('profile.update');
    Route::put('/password', 'updatePassword')->name('password.update');
});
PHP;
            $this->routeInjector->injectIntoRouteFile('routes/web.php', 'customer-account', $routes);
        }
    }
}
