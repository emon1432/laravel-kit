<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\MenuInjector;
use Emon1432\LaravelKit\Support\PermissionInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Filesystem\Filesystem;

final class ContactModuleInstaller
{
    public function __construct(
        private readonly Filesystem $files,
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

        $this->publisher->publishDirectory('modules/contact-us/migrations', $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'migrations', [], $overwrite);
        $this->publisher->publishDirectory('modules/contact-us/Models', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Models', [], $overwrite);
        $this->publisher->publishDirectory('modules/contact-us/Http', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http', [], $overwrite);
        $this->publisher->publishDirectory('modules/contact-us/views', $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views', [], $overwrite);

        if ($hasRbac) {
            $this->permissionInjector->inject('contacts', ['view', 'reply', 'delete']);
        }

        $permissionLine = $hasRbac ? "\n        'permission' => 'contacts.view'," : '';
        $menuSnippet = <<<PHP
    [
        'key' => 'contacts',
        'title' => 'Contact Inquiries',
        'section' => 'Communication',
        'order' => 40,
        'icon' => 'ti tabler-mail',
        'route' => 'admin.contacts.index',
        'active_pattern' => 'admin.contacts.*',{$permissionLine}
    ],
PHP;
        $this->menuInjector->inject('contacts', $menuSnippet);

        $adminRoutes = $hasRbac
            ? <<<'PHP'
Route::prefix('contacts')->name('contacts.')->controller(\App\Http\Controllers\Admin\ContactMessageController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('permission:contacts.view')->name('index');
    Route::get('/{contact}', 'show')->middleware('permission:contacts.view')->name('show');
    Route::patch('/{contact}/status', 'updateStatus')->middleware('permission:contacts.reply')->name('status');
    Route::delete('/{contact}', 'destroy')->middleware('permission:contacts.delete')->name('destroy');
});
PHP
            : <<<'PHP'
Route::prefix('contacts')->name('contacts.')->controller(\App\Http\Controllers\Admin\ContactMessageController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('/{contact}', 'show')->name('show');
    Route::patch('/{contact}/status', 'updateStatus')->name('status');
    Route::delete('/{contact}', 'destroy')->name('destroy');
});
PHP;

        $this->routeInjector->injectIntoRouteFile('routes/admin.php', 'contact-us', $adminRoutes);

        $webRoutesPath = $base.DIRECTORY_SEPARATOR.'routes'.DIRECTORY_SEPARATOR.'web.php';
        if ($this->files->exists($webRoutesPath)) {
            $publicRoute = "Route::post('/contact', [\\App\\Http\\Controllers\\ContactController::class, 'store'])->middleware('throttle:5,1')->name('contact.store');";
            $this->routeInjector->injectIntoRouteFile('routes/web.php', 'contact-us-public', $publicRoute);
        }
    }
}
