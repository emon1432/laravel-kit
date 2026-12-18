<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Support;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;

final class KitManifest
{
    public const TIER_1 = KitBlueprint::PRESET_TIER_1;

    public const TIER_2 = KitBlueprint::PRESET_TIER_2;

    public const TIER_3 = KitBlueprint::PRESET_TIER_3;

    public const TIER_4 = KitBlueprint::PRESET_TIER_4;

    public const TIER_5 = KitBlueprint::PRESET_TIER_5;

    public const TIER_6 = KitBlueprint::PRESET_TIER_6;

    public const TIER_CUSTOM = KitBlueprint::PRESET_CUSTOM;

    public const VALID_TIERS = KitBlueprint::VALID_PRESETS;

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
     *     preset: string,
     *     admin_prefix: string,
     *     portals: list<string>,
     *     modules: list<string>,
     *     capabilities: array<string, mixed>,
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

        $blueprint = KitBlueprint::fromManifestArray($data);
        $normalized = $blueprint->toManifestArray();

        return [
            'tier' => $normalized['tier'],
            'preset' => $normalized['preset'],
            'admin_prefix' => $normalized['admin_prefix'],
            'portals' => $normalized['portals'],
            'modules' => $normalized['modules'],
            'capabilities' => $normalized['capabilities'],
            'installed_at' => (string) ($data['installed_at'] ?? ''),
        ];
    }

    public function blueprint(): KitBlueprint
    {
        return KitBlueprint::fromManifestArray($this->read());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function write(array $data): void
    {
        $tier = (string) ($data['preset'] ?? $data['tier'] ?? '');

        if (! in_array($tier, self::VALID_TIERS, true)) {
            throw new RuntimeException("Unsupported kit tier: {$tier}");
        }

        $blueprint = KitBlueprint::fromManifestArray($data);
        $this->writeBlueprint($blueprint, (string) ($data['installed_at'] ?? date('c')));
    }

    public function writeBlueprint(KitBlueprint $blueprint, ?string $installedAt = null): void
    {
        $payload = array_merge(
            $blueprint->toManifestArray(),
            ['installed_at' => $installedAt !== null && $installedAt !== '' ? $installedAt : date('c')],
        );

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
        return $this->blueprint()->hasRbac();
    }

    public function hasRoleGroups(): bool
    {
        return $this->blueprint()->usesRoleGroups();
    }

    public function isScoped(): bool
    {
        return $this->blueprint()->isScoped();
    }

    public function hasPublicRegistration(): bool
    {
        return $this->blueprint()->hasPublicRegistration();
    }

    public function hasApiChannel(): bool
    {
        return $this->blueprint()->hasApiChannel();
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
