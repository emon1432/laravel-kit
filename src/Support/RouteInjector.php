<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Support;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;

final class RouteInjector
{
    public const ROUTE_MARKER = '// [laravel-kit:module-routes]';

    public function __construct(
        private readonly Filesystem $files,
        private readonly ?string $basePath = null,
    ) {}

    /**
     * Idempotently inject a module route snippet into a target route file (e.g., routes/admin.php).
     */
    public function injectIntoRouteFile(string $relativeRouteFile, string $uniqueMarker, string $routeSnippet): bool
    {
        $path = $this->resolvePath($relativeRouteFile);

        if (! $this->files->exists($path)) {
            throw new RuntimeException("Route file not found: {$path}");
        }

        $contents = $this->files->get($path);
        $tag = "// [kit-module:{$uniqueMarker}]";

        if (str_contains($contents, $tag)) {
            return false;
        }

        $block = "{$tag}\n".trim($routeSnippet)."\n";

        if (str_contains($contents, self::ROUTE_MARKER)) {
            $updated = str_replace(
                self::ROUTE_MARKER,
                $block."\n".self::ROUTE_MARKER,
                $contents,
            );
        } else {
            $updated = rtrim($contents)."\n\n".$block;
        }

        $this->files->put($path, $updated);

        return true;
    }

    /**
     * Idempotently register middleware aliases inside Laravel 12/13 bootstrap/app.php.
     *
     * @param  array<string, string>  $aliases  e.g. ['permission' => '\App\Http\Middleware\EnsurePermission::class']
     */
    public function registerMiddlewareAliases(array $aliases): bool
    {
        $path = $this->resolvePath('bootstrap/app.php');

        if (! $this->files->exists($path)) {
            throw new RuntimeException("bootstrap/app.php not found at {$path}.");
        }

        $contents = $this->files->get($path);
        $missing = [];

        foreach ($aliases as $alias => $classReference) {
            if (! str_contains($contents, "'{$alias}'") && ! str_contains($contents, '"'.$alias.'"')) {
                $missing[$alias] = $classReference;
            }
        }

        if ($missing === []) {
            return false;
        }

        $lines = [];
        foreach ($missing as $alias => $classReference) {
            $lines[] = "            '{$alias}' => {$classReference},";
        }
        $aliasBody = implode("\n", $lines);

        // Case 1: $middleware->alias([ ... ]) already exists — append inside the same array so Laravel never overwrites earlier aliases.
        if (preg_match('/\$middleware->alias\s*\(\s*\[/', $contents, $aliasMatches, PREG_OFFSET_CAPTURE) === 1) {
            $insertPos = $aliasMatches[0][1] + strlen($aliasMatches[0][0]);
            $updated = substr($contents, 0, $insertPos)."\n{$aliasBody}".substr($contents, $insertPos);
            $this->files->put($path, $updated);

            return true;
        }

        // Case 2: No $middleware->alias(...) yet — insert inside withMiddleware closure.
        $pattern = '/->withMiddleware\s*\(\s*function\s*\(\s*Middleware\s+\$middleware\s*\)\s*(?::\s*void\s*)?\{/';

        if (preg_match($pattern, $contents, $matches, PREG_OFFSET_CAPTURE) !== 1) {
            throw new RuntimeException('Could not locate ->withMiddleware(function (Middleware $middleware) { in bootstrap/app.php.');
        }

        $insertPos = $matches[0][1] + strlen($matches[0][0]);
        $snippet = "\n        \$middleware->alias([\n{$aliasBody}\n        ]);";

        $updated = substr($contents, 0, $insertPos).$snippet.substr($contents, $insertPos);
        $this->files->put($path, $updated);

        return true;
    }

    /**
     * Idempotently add a `then:` route registration closure to bootstrap/app.php `withRouting(...)`.
     *
     * @param  list<string>  $middleware
     */
    public function registerRouteFileInBootstrap(string $routeFileRelativePath, string $prefix, string $namePrefix, array $middleware = ['web']): bool
    {
        $path = $this->resolvePath('bootstrap/app.php');

        if (! $this->files->exists($path)) {
            throw new RuntimeException("bootstrap/app.php not found at {$path}.");
        }

        $contents = $this->files->get($path);

        if (str_contains($contents, "base_path('{$routeFileRelativePath}')")) {
            return false;
        }

        $middlewareList = implode(', ', array_map(
            static fn (string $m): string => "'".addslashes($m)."'",
            $middleware,
        ));

        $registrationLine = "            \\Illuminate\\Support\\Facades\\Route::middleware([{$middlewareList}])->prefix('{$prefix}')->name('{$namePrefix}')->group(base_path('{$routeFileRelativePath}'));";

        // Case 1: `then:` already exists inside withRouting — append inside it.
        if (preg_match('/then\s*:\s*function\s*\(\s*\)\s*(?::\s*void\s*)?\{/', $contents, $matches, PREG_OFFSET_CAPTURE) === 1) {
            $insertPos = $matches[0][1] + strlen($matches[0][0]);
            $updated = substr($contents, 0, $insertPos)."\n{$registrationLine}".substr($contents, $insertPos);
            $this->files->put($path, $updated);

            return true;
        }

        // Case 2: No `then:` yet — add `then:` before the closing `)` of withRouting(...).
        $routingPattern = '/->withRouting\s*\((.*?)\)/s';
        if (preg_match($routingPattern, $contents, $matches, PREG_OFFSET_CAPTURE) !== 1) {
            throw new RuntimeException('Could not locate ->withRouting(...) in bootstrap/app.php.');
        }

        $fullMatch = $matches[0][0];
        $inner = rtrim($matches[1][0]);
        $comma = str_ends_with($inner, ',') ? '' : ',';
        $replacement = "->withRouting({$inner}{$comma}\n        then: function (): void {\n{$registrationLine}\n        },\n    )";

        $updated = substr($contents, 0, $matches[0][1])
            .$replacement
            .substr($contents, $matches[0][1] + strlen($fullMatch));

        $this->files->put($path, $updated);

        return true;
    }

    private function resolvePath(string $relativePath): string
    {
        $base = $this->basePath ?? base_path();

        return $base.DIRECTORY_SEPARATOR.ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath), DIRECTORY_SEPARATOR);
    }
}
