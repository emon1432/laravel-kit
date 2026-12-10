<?php

declare(strict_types=1);

use Emon1432\LaravelKit\Support\ComposerHelper;
use Emon1432\LaravelKit\Support\KitManifest;
use Emon1432\LaravelKit\Support\MenuInjector;
use Emon1432\LaravelKit\Support\PermissionInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Filesystem\Filesystem;

beforeEach(function (): void {
    $this->files = new Filesystem;
    $this->tmpDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laravel-kit-test-'.uniqid('', true);
    $this->files->makeDirectory($this->tmpDir, 0755, true);
});

afterEach(function (): void {
    if (isset($this->tmpDir) && $this->files->isDirectory($this->tmpDir)) {
        $this->files->deleteDirectory($this->tmpDir);
    }
});

it('writes and reads kit manifest accurately across tiers', function (): void {
    $manifest = new KitManifest($this->files, $this->tmpDir);

    expect($manifest->exists())->toBeFalse();

    $manifest->write([
        'tier' => KitManifest::TIER_4,
        'admin_prefix' => '/admin/',
        'portals' => ['admin', 'seller'],
        'modules' => ['users', 'roles'],
    ]);

    expect($manifest->exists())->toBeTrue()
        ->and($manifest->tier())->toBe('tier-4')
        ->and($manifest->hasRbac())->toBeTrue()
        ->and($manifest->isScoped())->toBeTrue()
        ->and($manifest->adminPrefix())->toBe('admin')
        ->and($manifest->hasModule('users'))->toBeTrue()
        ->and($manifest->hasModule('settings'))->toBeFalse();

    $manifest->addModule('settings');
    $manifest->addPortal('logistic');

    expect($manifest->hasModule('settings'))->toBeTrue()
        ->and($manifest->read()['portals'])->toContain('logistic');
});

it('renders placeholders strictly and throws on unreplaced tokens', function (): void {
    $publisher = new StubPublisher($this->files);

    $rendered = $publisher->render('Hello {{NAME}} from {{APP}}', [
        'NAME' => 'Emon',
        'APP' => 'LaravelKit',
    ]);

    expect($rendered)->toBe('Hello Emon from LaravelKit');

    expect(fn () => $publisher->render('Missing {{UNREPLACED_TOKEN}}', []))
        ->toThrow(RuntimeException::class, 'Unreplaced placeholder {{UNREPLACED_TOKEN}}');
});

it('injects admin menu items idempotently', function (): void {
    $configDir = $this->tmpDir.DIRECTORY_SEPARATOR.'config';
    $this->files->makeDirectory($configDir, 0755, true);
    $this->files->put(
        $configDir.DIRECTORY_SEPARATOR.'admin-menu.php',
        "<?php\n\nreturn [\n    ".MenuInjector::MARKER."\n];\n"
    );

    $injector = new MenuInjector($this->files, $this->tmpDir);

    $snippet = "[\n        'key' => 'settings',\n        'title' => 'Settings',\n    ],";

    expect($injector->inject('settings', $snippet))->toBeTrue();
    expect($injector->inject('settings', $snippet))->toBeFalse();

    $contents = $this->files->get($injector->path());
    expect(substr_count($contents, "'key' => 'settings'"))->toBe(1);
});

it('injects permissions idempotently', function (): void {
    $configDir = $this->tmpDir.DIRECTORY_SEPARATOR.'config';
    $this->files->makeDirectory($configDir, 0755, true);
    $this->files->put(
        $configDir.DIRECTORY_SEPARATOR.'permissions.php',
        "<?php\n\nreturn [\n    ".PermissionInjector::MARKER."\n];\n"
    );

    $injector = new PermissionInjector($this->files, $this->tmpDir);

    expect($injector->inject('contacts', ['view', 'reply', 'delete']))->toBeTrue();
    expect($injector->inject('contacts', ['view', 'reply', 'delete']))->toBeFalse();

    $contents = $this->files->get($injector->path());
    expect($contents)->toContain("'contacts' => ['view', 'reply', 'delete'],");
});

it('injects routes and middleware aliases idempotently into bootstrap/app.php', function (): void {
    $bootstrapDir = $this->tmpDir.DIRECTORY_SEPARATOR.'bootstrap';
    $routesDir = $this->tmpDir.DIRECTORY_SEPARATOR.'routes';
    $this->files->makeDirectory($bootstrapDir, 0755, true);
    $this->files->makeDirectory($routesDir, 0755, true);

    $bootstrapStub = <<<'PHP'
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
PHP;

    $this->files->put($bootstrapDir.DIRECTORY_SEPARATOR.'app.php', $bootstrapStub);
    $this->files->put(
        $routesDir.DIRECTORY_SEPARATOR.'admin.php',
        "<?php\n\n".RouteInjector::ROUTE_MARKER."\n"
    );

    $injector = new RouteInjector($this->files, $this->tmpDir);

    expect($injector->registerRouteFileInBootstrap('routes/admin.php', 'admin', 'admin.', ['web', 'auth']))->toBeTrue();
    expect($injector->registerRouteFileInBootstrap('routes/admin.php', 'admin', 'admin.', ['web', 'auth']))->toBeFalse();

    expect($injector->registerMiddlewareAliases([
        'active' => '\App\Http\Middleware\EnsureUserIsActive::class',
    ]))->toBeTrue();
    expect($injector->registerMiddlewareAliases([
        'permission' => '\App\Http\Middleware\EnsurePermission::class',
    ]))->toBeTrue();
    expect($injector->registerMiddlewareAliases([
        'permission' => '\App\Http\Middleware\EnsurePermission::class',
    ]))->toBeFalse();

    expect($injector->injectIntoRouteFile('routes/admin.php', 'settings', "Route::get('settings', fn () => 'ok');"))->toBeTrue();
    expect($injector->injectIntoRouteFile('routes/admin.php', 'settings', "Route::get('settings', fn () => 'ok');"))->toBeFalse();

    $bootstrap = $this->files->get($bootstrapDir.DIRECTORY_SEPARATOR.'app.php');
    expect($bootstrap)
        ->toContain("base_path('routes/admin.php')")
        ->toContain("'active' => \\App\\Http\\Middleware\\EnsureUserIsActive::class")
        ->toContain("'permission' => \\App\\Http\\Middleware\\EnsurePermission::class")
        ->and(substr_count($bootstrap, '$middleware->alias('))->toBe(1);
});

it('detects installed composer packages accurately', function (): void {
    $this->files->put(
        $this->tmpDir.DIRECTORY_SEPARATOR.'composer.json',
        json_encode([
            'require' => ['laravel/fortify' => '^1.37'],
            'require-dev' => ['pestphp/pest' => '^3.0'],
        ], JSON_THROW_ON_ERROR)
    );

    $helper = new ComposerHelper($this->files, $this->tmpDir);

    expect($helper->hasPackage('laravel/fortify'))->toBeTrue()
        ->and($helper->hasPackage('pestphp/pest'))->toBeTrue()
        ->and($helper->hasPackage('appslabke/lara-izitoast'))->toBeFalse();
});
