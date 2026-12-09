<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Support;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;

final class MenuInjector
{
    public const MARKER = '// [laravel-kit:menu-items]';

    public function __construct(
        private readonly Filesystem $files,
        private readonly ?string $basePath = null,
    ) {}

    public function path(): string
    {
        $base = $this->basePath ?? base_path();

        return $base.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'admin-menu.php';
    }

    /**
     * Idempotently inject a menu item snippet into config/admin-menu.php.
     */
    public function inject(string $uniqueKey, string $phpArraySnippet): bool
    {
        $path = $this->path();

        if (! $this->files->exists($path)) {
            throw new RuntimeException("Admin menu config not found at {$path}.");
        }

        $contents = $this->files->get($path);

        if (str_contains($contents, "'key' => '{$uniqueKey}'") || str_contains($contents, '"key" => "'.$uniqueKey.'"')) {
            return false;
        }

        if (! str_contains($contents, self::MARKER)) {
            throw new RuntimeException('Missing menu injection marker '.self::MARKER." in {$path}.");
        }

        $insertion = rtrim($phpArraySnippet)."\n\n    ".self::MARKER;
        $updated = str_replace(self::MARKER, $insertion, $contents);

        $this->files->put($path, $updated);

        return true;
    }
}
