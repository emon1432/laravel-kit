<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Support;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;
use Symfony\Component\Process\Process;

final class ComposerHelper
{
    public function __construct(
        private readonly Filesystem $files,
        private readonly ?string $basePath = null,
    ) {}

    public function hasPackage(string $package): bool
    {
        $composerPath = $this->composerJsonPath();

        if (! $this->files->exists($composerPath)) {
            return false;
        }

        /** @var mixed $decoded */
        $decoded = json_decode($this->files->get($composerPath), true);

        if (! is_array($decoded)) {
            throw new RuntimeException("Unable to parse {$composerPath}.");
        }

        $require = (array) ($decoded['require'] ?? []);
        $requireDev = (array) ($decoded['require-dev'] ?? []);

        return array_key_exists($package, $require) || array_key_exists($package, $requireDev);
    }

    /**
     * Install missing packages via Composer.
     *
     * @param  list<string>  $packages
     */
    public function requirePackages(array $packages, bool $dev = false): void
    {
        $missing = array_values(array_filter(
            $packages,
            fn (string $package): bool => ! $this->hasPackage($package),
        ));

        if ($missing === []) {
            return;
        }

        $command = array_merge(
            ['composer', 'require', '--no-interaction'],
            $dev ? ['--dev'] : [],
            $missing,
        );

        $process = new Process($command, $this->basePath ?? base_path());
        $process->setTimeout(300);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException(
                'Failed to install Composer packages ('.implode(', ', $missing).'): '.$process->getErrorOutput()
            );
        }
    }

    private function composerJsonPath(): string
    {
        $base = $this->basePath ?? base_path();

        return $base.DIRECTORY_SEPARATOR.'composer.json';
    }
}
