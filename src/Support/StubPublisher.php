<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Support;

use Emon1432\LaravelKit\LaravelKitServiceProvider;
use Illuminate\Filesystem\Filesystem;
use RuntimeException;

final class StubPublisher
{
    public function __construct(
        private readonly Filesystem $files,
    ) {}

    /**
     * Render a stub file and write it to the target path.
     *
     * @param  array<string, string>  $replacements
     */
    public function publish(
        string $stubRelativePath,
        string $targetPath,
        array $replacements = [],
        bool $overwrite = false,
        bool $strictPlaceholders = true,
    ): bool {
        if (! $overwrite && $this->files->exists($targetPath)) {
            return false;
        }

        $stubPath = $this->resolveStubPath($stubRelativePath);

        if (! $this->files->exists($stubPath)) {
            throw new RuntimeException("Stub file not found: {$stubPath}");
        }

        $contents = $this->render($this->files->get($stubPath), $replacements, $strictPlaceholders, $stubRelativePath);

        $this->files->ensureDirectoryExists(dirname($targetPath));
        $this->files->put($targetPath, $contents);

        return true;
    }

    /**
     * Publish an entire stub directory recursively, stripping `.stub` extensions.
     *
     * @param  array<string, string>  $replacements
     * @return list<string> Published target file paths
     */
    public function publishDirectory(
        string $stubRelativeDir,
        string $targetDir,
        array $replacements = [],
        bool $overwrite = false,
        bool $strictPlaceholders = true,
    ): array {
        $sourceDir = $this->resolveStubPath($stubRelativeDir);

        if (! $this->files->isDirectory($sourceDir)) {
            throw new RuntimeException("Stub directory not found: {$sourceDir}");
        }

        $published = [];

        foreach ($this->files->allFiles($sourceDir) as $file) {
            $relative = $file->getRelativePathname();
            $targetRelative = str_ends_with($relative, '.stub')
                ? substr($relative, 0, -5)
                : $relative;

            $targetPath = rtrim($targetDir, '/\\').DIRECTORY_SEPARATOR.$targetRelative;
            $stubRelPath = rtrim($stubRelativeDir, '/\\').'/'.str_replace('\\', '/', $relative);

            if ($this->publish($stubRelPath, $targetPath, $replacements, $overwrite, $strictPlaceholders)) {
                $published[] = $targetPath;
            }
        }

        return $published;
    }

    /**
     * Copy a static asset directory (e.g., Vuexy assets) without token replacement.
     */
    public function copyDirectory(string $packageRelativeDir, string $targetDir, bool $overwrite = false): void
    {
        $sourceDir = LaravelKitServiceProvider::packagePath($packageRelativeDir);

        if (! $this->files->isDirectory($sourceDir)) {
            throw new RuntimeException("Asset directory not found: {$sourceDir}");
        }

        $this->files->ensureDirectoryExists($targetDir);

        foreach ($this->files->allFiles($sourceDir) as $file) {
            $targetPath = rtrim($targetDir, '/\\').DIRECTORY_SEPARATOR.$file->getRelativePathname();

            if (! $overwrite && $this->files->exists($targetPath)) {
                continue;
            }

            $this->files->ensureDirectoryExists(dirname($targetPath));
            $this->files->copy($file->getPathname(), $targetPath);
        }
    }

    /**
     * @param  array<string, string>  $replacements
     */
    public function render(
        string $template,
        array $replacements = [],
        bool $strictPlaceholders = true,
        string $context = 'template',
    ): string {
        $rendered = $template;

        foreach ($replacements as $key => $value) {
            $token = str_starts_with($key, '{{') ? $key : '{{'.$key.'}}';
            $rendered = str_replace($token, $value, $rendered);
        }

        if ($strictPlaceholders && preg_match('/\{\{[A-Z0-9_]+\}\}/', $rendered, $matches) === 1) {
            throw new RuntimeException("Unreplaced placeholder {$matches[0]} found in {$context}.");
        }

        return $rendered;
    }

    private function resolveStubPath(string $stubRelativePath): string
    {
        $normalized = ltrim($stubRelativePath, '/\\');

        if (! str_starts_with($normalized, 'stubs/') && ! str_starts_with($normalized, 'stubs\\')) {
            $normalized = 'stubs/'.$normalized;
        }

        return LaravelKitServiceProvider::packagePath($normalized);
    }
}
