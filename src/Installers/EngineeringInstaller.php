<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\ProviderInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Filesystem\Filesystem;

final class EngineeringInstaller
{
    public function __construct(
        private readonly Filesystem $files,
        private readonly StubPublisher $publisher,
        private readonly ProviderInjector $providerInjector,
        private readonly ?string $basePath = null,
    ) {}

    public function install(KitBlueprint $blueprint, bool $overwrite = true): void
    {
        $base = $this->basePath ?? base_path();

        // 1. Better Laravel Defaults Provider
        $this->publisher->publish(
            'engineering/Providers/KitAppServiceProvider.php.stub',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Providers'.DIRECTORY_SEPARATOR.'KitAppServiceProvider.php',
            [],
            $overwrite,
        );
        $this->providerInjector->register('App\Providers\KitAppServiceProvider::class');

        // 2. PHP 8.3 Backed Enums
        $this->publisher->publishDirectory(
            'engineering/Enums',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Enums',
            [],
            $overwrite,
        );

        // 3. Default Pint configuration (both Standard & Strict)
        $this->publisher->publish(
            'quality/pint.json.stub',
            $base.DIRECTORY_SEPARATOR.'pint.json',
            [],
            false,
        );

        // 4. Target-app AI & Developer Guide (AGENTS.md)
        $this->publisher->publish(
            'engineering/AGENTS.md.stub',
            $base.DIRECTORY_SEPARATOR.'AGENTS.md',
            [
                'PRESET' => $blueprint->preset(),
                'RBAC_MODE' => $blueprint->rbacMode(),
                'REGISTRATION_MODE' => $blueprint->registrationMode(),
                'CHANNELS' => implode(', ', $blueprint->channels()),
                'ADMIN_PREFIX' => $blueprint->adminPrefix(),
                'PORTALS' => implode(', ', $blueprint->portals()),
                'QUALITY_PROFILE' => $blueprint->qualityProfile(),
                'INSTALLED_MODULES' => $blueprint->modules !== [] ? implode(', ', $blueprint->modules) : 'core only',
            ],
            $overwrite,
        );

        // 5. Generated Pest Feature Tests
        $registerAssertion = $blueprint->hasPublicRegistration()
            ? "\$this->get('/register')->assertOk();"
            : "\$this->get('/register')->assertNotFound();";

        $testsDir = $base.DIRECTORY_SEPARATOR.'tests'.DIRECTORY_SEPARATOR.'Feature'.DIRECTORY_SEPARATOR.'Kit';
        $this->publisher->publish(
            'tests/Feature/Kit/AuthTest.php.stub',
            $testsDir.DIRECTORY_SEPARATOR.'AuthTest.php',
            ['TEST_REGISTER_ASSERTION' => $registerAssertion],
            $overwrite,
        );

        $this->publisher->publish(
            'tests/Feature/Kit/UserManagementTest.php.stub',
            $testsDir.DIRECTORY_SEPARATOR.'UserManagementTest.php',
            [],
            $overwrite,
        );

        if ($blueprint->hasRbac()) {
            $this->publisher->publish(
                'tests/Feature/Kit/RbacTest.php.stub',
                $testsDir.DIRECTORY_SEPARATOR.'RbacTest.php',
                [],
                $overwrite,
            );
        }

        if ($blueprint->hasApiChannel()) {
            $this->publisher->publish(
                'tests/Feature/Kit/ApiAuthTest.php.stub',
                $testsDir.DIRECTORY_SEPARATOR.'ApiAuthTest.php',
                [],
                $overwrite,
            );
        }

        // 6. Strict Quality & CI Pack (Larastan + Rector + GitHub Actions CI + Composer scripts)
        if ($blueprint->isStrictQuality()) {
            $this->publisher->publish(
                'quality/phpstan.neon.stub',
                $base.DIRECTORY_SEPARATOR.'phpstan.neon',
                [],
                $overwrite,
            );

            $this->publisher->publish(
                'quality/rector.php.stub',
                $base.DIRECTORY_SEPARATOR.'rector.php',
                [],
                $overwrite,
            );

            $this->publisher->publish(
                'quality/github/workflows/ci.yml.stub',
                $base.DIRECTORY_SEPARATOR.'.github'.DIRECTORY_SEPARATOR.'workflows'.DIRECTORY_SEPARATOR.'ci.yml',
                [],
                $overwrite,
            );

            $this->injectComposerQualityScripts($base);
        }
    }

    private function injectComposerQualityScripts(string $base): void
    {
        $composerPath = $base.DIRECTORY_SEPARATOR.'composer.json';
        if (! $this->files->exists($composerPath)) {
            return;
        }

        $decoded = json_decode($this->files->get($composerPath), true);
        if (! is_array($decoded)) {
            return;
        }

        $scripts = is_array($decoded['scripts'] ?? null) ? $decoded['scripts'] : [];
        $desired = [
            'lint' => 'vendor/bin/pint',
            'test:lint' => 'vendor/bin/pint --test',
            'test:types' => 'vendor/bin/phpstan analyse --memory-limit=1G',
        ];

        $changed = false;
        foreach ($desired as $key => $command) {
            if (! array_key_exists($key, $scripts)) {
                $scripts[$key] = $command;
                $changed = true;
            }
        }

        if (! $changed) {
            return;
        }

        $decoded['scripts'] = $scripts;
        $json = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (is_string($json)) {
            $this->files->put($composerPath, $json."\n");
        }
    }
}
