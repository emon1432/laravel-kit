<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Support;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;

final class PermissionInjector
{
    public const MARKER = '// [laravel-kit:permissions]';

    public function __construct(
        private readonly Filesystem $files,
        private readonly ?string $basePath = null,
    ) {}

    public function path(): string
    {
        $base = $this->basePath ?? base_path();

        return $base.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'permissions.php';
    }

    /**
     * Idempotently inject a permission module group into config/permissions.php.
     *
     * @param  list<string>  $actions
     */
    public function inject(string $group, array $actions): bool
    {
        $path = $this->path();

        if (! $this->files->exists($path)) {
            throw new RuntimeException("Permissions config not found at {$path}.");
        }

        $contents = $this->files->get($path);

        if (preg_match("/['\"]".preg_quote($group, '/')."['\"]\s*=>/", $contents) === 1) {
            return false;
        }

        if (! str_contains($contents, self::MARKER)) {
            throw new RuntimeException('Missing permission injection marker '.self::MARKER." in {$path}.");
        }

        $actionList = implode(', ', array_map(
            static fn (string $action): string => "'".addslashes($action)."'",
            $actions,
        ));

        $entry = "'{$group}' => [{$actionList}],\n    ".self::MARKER;
        $updated = str_replace(self::MARKER, $entry, $contents);

        $this->files->put($path, $updated);

        return true;
    }
}
