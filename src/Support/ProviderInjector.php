<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Support;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;

final class ProviderInjector
{
    public function __construct(
        private readonly Filesystem $files,
        private readonly ?string $basePath = null,
    ) {}

    /**
     * Idempotently register a service provider in Laravel 12/13 bootstrap/providers.php.
     */
    public function register(string $providerClassReference): bool
    {
        $base = $this->basePath ?? base_path();
        $path = $base.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'providers.php';

        if (! $this->files->exists($path)) {
            throw new RuntimeException("bootstrap/providers.php not found at {$path}.");
        }

        $contents = $this->files->get($path);

        if (str_contains($contents, $providerClassReference)) {
            return false;
        }

        $pos = strrpos($contents, '];');
        if ($pos === false) {
            throw new RuntimeException("Unable to locate closing '];' in {$path}.");
        }

        $entry = "    {$providerClassReference},\n";
        $updated = substr($contents, 0, $pos).$entry.substr($contents, $pos);

        $this->files->put($path, $updated);

        return true;
    }
}
