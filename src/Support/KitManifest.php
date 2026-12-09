<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Support;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;

final class KitManifest
{
    public const TIER_1 = 'tier-1';

    public const TIER_2 = 'tier-2';

    public const TIER_3 = 'tier-3';

    public const TIER_4 = 'tier-4';

    public const VALID_TIERS = [
        self::TIER_1,
        self::TIER_2,
        self::TIER_3,
        self::TIER_4,
    ];

    public function __construct(
        private readonly Filesystem $files,
        private readonly ?string $basePath = null,
    ) {}

    public function path(): string
    {
        $base = $this->basePath ?? base_path();

        return $base.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'kit.php';
    }

    public function exists(): bool
    {
        return $this->files->exists($this->path());
    }

    /**
     * @return array{
     *     tier: string,
     *     admin_prefix: string,
     *     portals: list<string>,
     *     modules: list<string>,
     *     installed_at: string
     * }
     */
    public function read(): array
    {
        if (! $this->exists()) {
            throw new RuntimeException('Laravel Kit manifest (config/kit.php) not found. Run `php artisan kit:install` first.');
        }

        /** @var mixed $data */
        $data = require $this->path();

        if (! is_array($data)) {
            throw new RuntimeException('Invalid config/kit.php manifest format.');
        }

        return [
            'tier' => (string) ($data['tier'] ?? self::TIER_1),
            'admin_prefix' => (string) ($data['admin_prefix'] ?? 'admin'),
            'portals' => array_values(array_map('strval', (array) ($data['portals'] ?? ['admin']))),
            'modules' => array_values(array_map('strval', (array) ($data['modules'] ?? []))),
            'installed_at' => (string) ($data['installed_at'] ?? ''),
        ];
    }

    /**
     * @param  array{
     *     tier: string,
     *     admin_prefix?: string,
     *     portals?: list<string>,
     *     modules?: list<string>,
     *     installed_at?: string
     * }  $data
     */
    public function write(array $data): void
    {
        $tier = $data['tier'];

        if (! in_array($tier, self::VALID_TIERS, true)) {
            throw new RuntimeException("Unsupported kit tier: {$tier}");
        }

        $payload = [
            'tier' => $tier,
            'admin_prefix' => trim((string) ($data['admin_prefix'] ?? 'admin'), '/'),
            'portals' => array_values(array_unique(array_map('strval', $data['portals'] ?? ['admin']))),
            'modules' => array_values(array_unique(array_map('strval', $data['modules'] ?? []))),
            'installed_at' => (string) ($data['installed_at'] ?? date('c')),
        ];

        $this->files->ensureDirectoryExists(dirname($this->path()));

        $exported = var_export($payload, true);
        $content = <<<PHP
<?php

declare(strict_types=1);

return {$exported};

PHP;

        $this->files->put($this->path(), $content);
    }

    public function tier(): string
    {
        return $this->read()['tier'];
    }

    public function hasRbac(): bool
    {
        return $this->tier() !== self::TIER_1;
    }

    public function isScoped(): bool
    {
        return $this->tier() === self::TIER_4;
    }

    public function adminPrefix(): string
    {
        return $this->read()['admin_prefix'];
    }

    public function hasModule(string $module): bool
    {
        return in_array($module, $this->read()['modules'], true);
    }

    public function addModule(string $module): void
    {
        $data = $this->read();
        if (! in_array($module, $data['modules'], true)) {
            $data['modules'][] = $module;
            $this->write($data);
        }
    }

    public function addPortal(string $portal): void
    {
        $data = $this->read();
        if (! in_array($portal, $data['portals'], true)) {
            $data['portals'][] = $portal;
            $this->write($data);
        }
    }
}
