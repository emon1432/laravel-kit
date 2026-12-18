<?php

declare(strict_types=1);

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\KitManifest;
use Illuminate\Filesystem\Filesystem;

function makePhase5Sandbox(bool $withComposerJson = false): string
{
    $files = new Filesystem;
    $base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laravel-kit-p5-eng-'.uniqid('', true);
    $files->makeDirectory($base.DIRECTORY_SEPARATOR.'bootstrap', 0755, true);
    $files->makeDirectory($base.DIRECTORY_SEPARATOR.'routes', 0755, true);

    $files->put($base.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php', <<<'PHP'
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
PHP);

    $files->put($base.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'providers.php', <<<'PHP'
<?php

return [
    App\Providers\AppServiceProvider::class,
];
PHP);

    $files->put($base.DIRECTORY_SEPARATOR.'routes'.DIRECTORY_SEPARATOR.'web.php', "<?php\n\nuse Illuminate\Support\Facades\Route;\n");

    if ($withComposerJson) {
        $files->put($base.DIRECTORY_SEPARATOR.'composer.json', json_encode([
            'name' => 'acme/sample-app',
            'scripts' => [
                'test' => 'vendor/bin/pest',
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }

    return $base;
}

it('publishes Better Defaults, PHP 8.3 Enums, pint.json, AGENTS.md, and Pest tests in standard profile', function (): void {
    $files = new Filesystem;
    $base = makePhase5Sandbox();

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_2,
            '--prefix' => 'admin',
            '--modules' => 'settings',
            '--admin-name' => 'Standard Admin',
            '--admin-email' => 'standard@example.com',
            '--admin-password' => 'secret123',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        expect($base.'/app/Providers/KitAppServiceProvider.php')->toBeFile()
            ->and($base.'/app/Enums/UserStatus.php')->toBeFile()
            ->and($base.'/app/Enums/ContactStatus.php')->toBeFile()
            ->and($base.'/app/Enums/InvitationStatus.php')->toBeFile()
            ->and($base.'/app/Enums/RegistrationMode.php')->toBeFile()
            ->and($base.'/pint.json')->toBeFile()
            ->and($base.'/AGENTS.md')->toBeFile()
            ->and($base.'/tests/Feature/Kit/AuthTest.php')->toBeFile()
            ->and($base.'/tests/Feature/Kit/UserManagementTest.php')->toBeFile()
            ->and($base.'/tests/Feature/Kit/RbacTest.php')->toBeFile()
            ->and($base.'/tests/Feature/Kit/ApiAuthTest.php')->not->toBeFile()
            ->and($base.'/phpstan.neon')->not->toBeFile()
            ->and($base.'/rector.php')->not->toBeFile()
            ->and($base.'/.github/workflows/ci.yml')->not->toBeFile();

        $providers = $files->get($base.'/bootstrap/providers.php');
        $kitProvider = $files->get($base.'/app/Providers/KitAppServiceProvider.php');
        $agentsMd = $files->get($base.'/AGENTS.md');
        $authTest = $files->get($base.'/tests/Feature/Kit/AuthTest.php');

        expect($providers)->toContain('App\Providers\KitAppServiceProvider::class');
        expect($kitProvider)
            ->toContain('Model::shouldBeStrict(')
            ->toContain('Date::use(CarbonImmutable::class)')
            ->toContain('DB::prohibitDestructiveCommands(');
        expect($agentsMd)
            ->toContain('**Preset:** `tier-2`')
            ->toContain('**Quality Profile:** `standard`');
        expect($authTest)->toContain("\$this->get('/register')->assertOk()");

        foreach ($files->allFiles($base) as $file) {
            if ($file->getExtension() === 'php') {
                $output = [];
                $code = 0;
                exec('php -l '.escapeshellarg($file->getPathname()).' 2>&1', $output, $code);
                expect($code)->toBe(0, 'Syntax error in '.$file->getPathname().': '.implode("\n", $output));
            }
        }
    } finally {
        $files->deleteDirectory($base);
    }
});

it('publishes full Quality and CI pack plus ApiAuthTest when strict quality profile is selected', function (): void {
    $files = new Filesystem;
    $base = makePhase5Sandbox(true);

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_6,
            '--quality' => KitBlueprint::QUALITY_STRICT,
            '--prefix' => 'admin',
            '--modules' => 'settings',
            '--admin-name' => 'Strict Admin',
            '--admin-email' => 'strict@example.com',
            '--admin-password' => 'secret123',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        expect($base.'/phpstan.neon')->toBeFile()
            ->and($base.'/rector.php')->toBeFile()
            ->and($base.'/.github/workflows/ci.yml')->toBeFile()
            ->and($base.'/tests/Feature/Kit/ApiAuthTest.php')->toBeFile();

        $composer = json_decode($files->get($base.'/composer.json'), true);
        expect($composer['scripts'])
            ->toHaveKey('test', 'vendor/bin/pest')
            ->toHaveKey('lint', 'vendor/bin/pint')
            ->toHaveKey('test:lint', 'vendor/bin/pint --test')
            ->toHaveKey('test:types', 'vendor/bin/phpstan analyse --memory-limit=1G');

        $agentsMd = $files->get($base.'/AGENTS.md');
        expect($agentsMd)
            ->toContain('**Preset:** `tier-6`')
            ->toContain('**Quality Profile:** `strict`');

        foreach ($files->allFiles($base) as $file) {
            if ($file->getExtension() === 'php') {
                $output = [];
                $code = 0;
                exec('php -l '.escapeshellarg($file->getPathname()).' 2>&1', $output, $code);
                expect($code)->toBe(0, 'Syntax error in '.$file->getPathname().': '.implode("\n", $output));
            }
        }
    } finally {
        $files->deleteDirectory($base);
    }
});

it('adds Strict Quality and CI pack to an existing Standard app via kit:add quality', function (): void {
    $files = new Filesystem;
    $base = makePhase5Sandbox(true);

    try {
        $this->artisan('kit:install', [
            '--tier' => KitManifest::TIER_3,
            '--prefix' => 'admin',
            '--modules' => '',
            '--skip-composer' => true,
            '--skip-migrate' => true,
            '--no-interaction' => true,
            '--path' => $base,
        ])->assertExitCode(0);

        $manifest = new KitManifest($files, $base);
        expect($manifest->blueprint()->isStrictQuality())->toBeFalse()
            ->and($base.'/phpstan.neon')->not->toBeFile();

        $this->artisan('kit:add', [
            'module' => 'quality',
            '--path' => $base,
        ])->assertExitCode(0);

        expect($manifest->blueprint()->isStrictQuality())->toBeTrue()
            ->and($base.'/phpstan.neon')->toBeFile()
            ->and($base.'/rector.php')->toBeFile()
            ->and($base.'/.github/workflows/ci.yml')->toBeFile()
            ->and($files->get($base.'/tests/Feature/Kit/AuthTest.php'))->toContain("\$this->get('/register')->assertNotFound()");
    } finally {
        $files->deleteDirectory($base);
    }
});
