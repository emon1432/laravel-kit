<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Support;

use Illuminate\Support\Str;
use InvalidArgumentException;

final readonly class KitBlueprint
{
    public const PRESET_TIER_1 = 'tier-1';

    public const PRESET_TIER_2 = 'tier-2';

    public const PRESET_TIER_3 = 'tier-3';

    public const PRESET_TIER_4 = 'tier-4';

    public const PRESET_TIER_5 = 'tier-5';

    public const PRESET_TIER_6 = 'tier-6';

    public const PRESET_CUSTOM = 'custom';

    public const VALID_PRESETS = [
        self::PRESET_TIER_1,
        self::PRESET_TIER_2,
        self::PRESET_TIER_3,
        self::PRESET_TIER_4,
        self::PRESET_TIER_5,
        self::PRESET_TIER_6,
        self::PRESET_CUSTOM,
    ];

    public const RBAC_NONE = 'none';

    public const RBAC_STANDARD = 'standard';

    public const RBAC_MULTI_GROUP = 'multi-group';

    public const RBAC_SCOPED = 'scoped';

    public const VALID_RBAC_MODES = [
        self::RBAC_NONE,
        self::RBAC_STANDARD,
        self::RBAC_MULTI_GROUP,
        self::RBAC_SCOPED,
    ];

    public const REG_DISABLED = 'disabled';

    public const REG_OPEN = 'open';

    public const REG_APPROVAL = 'approval';

    public const REG_INVITE_ONLY = 'invite-only';

    public const VALID_REGISTRATION_MODES = [
        self::REG_DISABLED,
        self::REG_OPEN,
        self::REG_APPROVAL,
        self::REG_INVITE_ONLY,
    ];

    public const CHANNEL_WEB = 'web';

    public const CHANNEL_API = 'api';

    public const VALID_CHANNELS = [
        self::CHANNEL_WEB,
        self::CHANNEL_API,
    ];

    public const QUALITY_STANDARD = 'standard';

    public const QUALITY_STRICT = 'strict';

    public const VALID_QUALITY_PROFILES = [
        self::QUALITY_STANDARD,
        self::QUALITY_STRICT,
    ];

    public const SCOPING_RESOLVER_SESSION = 'session';

    public const SCOPING_RESOLVER_PREFIX = 'prefix';

    public const SCOPING_RESOLVER_SUBDOMAIN = 'subdomain';

    public const VALID_SCOPING_RESOLVERS = [
        self::SCOPING_RESOLVER_SESSION,
        self::SCOPING_RESOLVER_PREFIX,
        self::SCOPING_RESOLVER_SUBDOMAIN,
    ];

    /**
     * @param  list<string>  $channels
     * @param  list<string>  $portals
     * @param  list<string>  $modules
     * @param  array{
     *     login_field: string,
     *     email_verification: bool,
     *     two_factor: bool,
     *     separate_admin_login: bool,
     *     auth_layout: string
     * }  $authFeatures
     * @param  array{
     *     resolver: string,
     *     switcher: bool,
     *     invitations: bool
     * }  $scoping
     */
    public function __construct(
        public string $preset,
        public string $rbac,
        public string $registration,
        public array $channels,
        public string $adminPrefix,
        public array $portals,
        public array $authFeatures,
        public array $scoping,
        public string $qualityProfile = self::QUALITY_STANDARD,
        public array $modules = [],
        public ?bool $userTypeColumn = null,
    ) {
        if (! in_array($preset, self::VALID_PRESETS, true)) {
            throw new InvalidArgumentException("Unsupported kit preset [{$preset}].");
        }

        if (! in_array($rbac, self::VALID_RBAC_MODES, true)) {
            throw new InvalidArgumentException("Unsupported RBAC mode [{$rbac}].");
        }

        if (! in_array($registration, self::VALID_REGISTRATION_MODES, true)) {
            throw new InvalidArgumentException("Unsupported registration mode [{$registration}].");
        }

        if (! in_array($qualityProfile, self::VALID_QUALITY_PROFILES, true)) {
            throw new InvalidArgumentException("Unsupported quality profile [{$qualityProfile}].");
        }
    }

    /**
     * Build a blueprint from a named preset with optional capability overrides.
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function fromPreset(string $preset, array $overrides = []): self
    {
        if (! in_array($preset, self::VALID_PRESETS, true)) {
            throw new InvalidArgumentException("Unsupported kit preset [{$preset}]. Allowed: ".implode(', ', self::VALID_PRESETS));
        }

        $defaults = match ($preset) {
            self::PRESET_TIER_1 => [
                'rbac' => self::RBAC_NONE,
                'registration' => self::REG_DISABLED,
                'channels' => [self::CHANNEL_WEB],
                'portals' => ['admin'],
                'scoping' => ['resolver' => self::SCOPING_RESOLVER_SESSION, 'switcher' => false, 'invitations' => false],
                'user_type_column' => false,
            ],
            self::PRESET_TIER_2 => [
                'rbac' => self::RBAC_STANDARD,
                'registration' => self::REG_OPEN,
                'channels' => [self::CHANNEL_WEB],
                'portals' => ['admin'],
                'scoping' => ['resolver' => self::SCOPING_RESOLVER_SESSION, 'switcher' => false, 'invitations' => false],
                'user_type_column' => true,
            ],
            self::PRESET_TIER_3 => [
                'rbac' => self::RBAC_STANDARD,
                'registration' => self::REG_DISABLED,
                'channels' => [self::CHANNEL_WEB],
                'portals' => ['admin'],
                'scoping' => ['resolver' => self::SCOPING_RESOLVER_SESSION, 'switcher' => false, 'invitations' => false],
                'user_type_column' => false,
            ],
            self::PRESET_TIER_4 => [
                'rbac' => self::RBAC_MULTI_GROUP,
                'registration' => self::REG_OPEN,
                'channels' => [self::CHANNEL_WEB],
                'portals' => ['admin', 'customer', 'seller'],
                'scoping' => ['resolver' => self::SCOPING_RESOLVER_SESSION, 'switcher' => false, 'invitations' => false],
                'user_type_column' => false,
            ],
            self::PRESET_TIER_5 => [
                'rbac' => self::RBAC_SCOPED,
                'registration' => self::REG_OPEN,
                'channels' => [self::CHANNEL_WEB],
                'portals' => ['admin', 'customer', 'seller'],
                'scoping' => ['resolver' => self::SCOPING_RESOLVER_SESSION, 'switcher' => true, 'invitations' => true],
                'user_type_column' => false,
            ],
            self::PRESET_TIER_6 => [
                'rbac' => self::RBAC_STANDARD,
                'registration' => self::REG_OPEN,
                'channels' => [self::CHANNEL_WEB, self::CHANNEL_API],
                'portals' => ['admin'],
                'scoping' => ['resolver' => self::SCOPING_RESOLVER_SESSION, 'switcher' => false, 'invitations' => false],
                'user_type_column' => true,
            ],
            self::PRESET_CUSTOM => [
                'rbac' => self::RBAC_STANDARD,
                'registration' => self::REG_DISABLED,
                'channels' => [self::CHANNEL_WEB],
                'portals' => ['admin'],
                'scoping' => ['resolver' => self::SCOPING_RESOLVER_SESSION, 'switcher' => false, 'invitations' => false],
                'user_type_column' => null,
            ],
        };

        $base = new self(
            preset: $preset,
            rbac: $defaults['rbac'],
            registration: $defaults['registration'],
            channels: $defaults['channels'],
            adminPrefix: 'admin',
            portals: $defaults['portals'],
            authFeatures: self::defaultAuthFeatures(),
            scoping: $defaults['scoping'],
            qualityProfile: self::QUALITY_STANDARD,
            modules: [],
            userTypeColumn: $defaults['user_type_column'],
        );

        return $overrides === [] ? $base : $base->withOverrides($overrides);
    }

    /**
     * Hydrate a blueprint from a config/kit.php manifest array (supports both v1.0 and v2.0 formats).
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromManifestArray(array $data): self
    {
        $preset = (string) ($data['preset'] ?? $data['tier'] ?? self::PRESET_TIER_1);
        if (! in_array($preset, self::VALID_PRESETS, true)) {
            $preset = self::PRESET_TIER_1;
        }

        $capabilities = is_array($data['capabilities'] ?? null) ? $data['capabilities'] : [];

        // Backward compatibility: legacy v1.0 manifests stored tier-4 without a capabilities block
        // to mean Polymorphic Scoped RBAC.
        $isLegacyTier4 = $preset === self::PRESET_TIER_4 && $capabilities === [];

        $overrides = [
            'admin_prefix' => (string) ($data['admin_prefix'] ?? 'admin'),
            'portals' => is_array($data['portals'] ?? null) ? $data['portals'] : null,
            'modules' => is_array($data['modules'] ?? null) ? $data['modules'] : [],
        ];

        if ($isLegacyTier4) {
            $overrides['rbac'] = self::RBAC_SCOPED;
        }

        foreach (['rbac', 'registration', 'channels', 'auth_features', 'scoping', 'quality_profile', 'user_type_column'] as $key) {
            if (array_key_exists($key, $capabilities)) {
                $overrides[$key] = $capabilities[$key];
            }
        }

        return self::fromPreset($preset, array_filter($overrides, static fn (mixed $value): bool => $value !== null));
    }

    public static function resolve(self|string $blueprintOrPreset): self
    {
        return $blueprintOrPreset instanceof self
            ? $blueprintOrPreset
            : self::fromPreset($blueprintOrPreset);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function withOverrides(array $overrides): self
    {
        $rbac = array_key_exists('rbac', $overrides) ? (string) $overrides['rbac'] : $this->rbac;
        $registration = array_key_exists('registration', $overrides) ? (string) $overrides['registration'] : $this->registration;
        $adminPrefix = array_key_exists('admin_prefix', $overrides)
            ? trim((string) $overrides['admin_prefix'], '/')
            : $this->adminPrefix;
        $adminPrefix = $adminPrefix === '' ? 'admin' : $adminPrefix;

        $channels = array_key_exists('channels', $overrides)
            ? self::normalizeChannels((array) $overrides['channels'])
            : $this->channels;

        $portals = array_key_exists('portals', $overrides)
            ? self::normalizePortals((array) $overrides['portals'], $rbac)
            : self::normalizePortals($this->portals, $rbac);

        $authFeatures = array_key_exists('auth_features', $overrides) && is_array($overrides['auth_features'])
            ? self::normalizeAuthFeatures(array_merge($this->authFeatures, $overrides['auth_features']))
            : $this->authFeatures;

        $scoping = array_key_exists('scoping', $overrides) && is_array($overrides['scoping'])
            ? self::normalizeScoping(array_merge($this->scoping, $overrides['scoping']), $rbac)
            : self::normalizeScoping($this->scoping, $rbac);

        $qualityProfile = array_key_exists('quality_profile', $overrides)
            ? (string) $overrides['quality_profile']
            : $this->qualityProfile;

        $modules = array_key_exists('modules', $overrides)
            ? array_values(array_unique(array_map('strval', (array) $overrides['modules'])))
            : $this->modules;

        $userTypeColumn = array_key_exists('user_type_column', $overrides)
            ? ($overrides['user_type_column'] === null ? null : (bool) $overrides['user_type_column'])
            : $this->userTypeColumn;

        $preset = array_key_exists('preset', $overrides) ? (string) $overrides['preset'] : $this->preset;

        return new self(
            preset: $preset,
            rbac: $rbac,
            registration: $registration,
            channels: $channels,
            adminPrefix: $adminPrefix,
            portals: $portals,
            authFeatures: $authFeatures,
            scoping: $scoping,
            qualityProfile: $qualityProfile,
            modules: $modules,
            userTypeColumn: $userTypeColumn,
        );
    }

    public function preset(): string
    {
        return $this->preset;
    }

    public function tier(): string
    {
        return $this->preset;
    }

    public function rbacMode(): string
    {
        return $this->rbac;
    }

    public function hasRbac(): bool
    {
        return $this->rbac !== self::RBAC_NONE;
    }

    public function usesStandardRbac(): bool
    {
        return $this->rbac === self::RBAC_STANDARD;
    }

    public function usesRoleGroups(): bool
    {
        return in_array($this->rbac, [self::RBAC_MULTI_GROUP, self::RBAC_SCOPED], true);
    }

    public function isScoped(): bool
    {
        return $this->rbac === self::RBAC_SCOPED;
    }

    public function registrationMode(): string
    {
        return $this->registration;
    }

    public function hasPublicRegistration(): bool
    {
        return in_array($this->registration, [self::REG_OPEN, self::REG_APPROVAL], true);
    }

    public function requiresRegistrationApproval(): bool
    {
        return $this->registration === self::REG_APPROVAL;
    }

    public function isInviteOnly(): bool
    {
        return $this->registration === self::REG_INVITE_ONLY;
    }

    public function usesUserTypeColumn(): bool
    {
        if ($this->userTypeColumn !== null) {
            return $this->userTypeColumn && $this->usesStandardRbac();
        }

        return $this->usesStandardRbac() && $this->hasPublicRegistration();
    }

    /**
     * @return list<string>
     */
    public function channels(): array
    {
        return $this->channels;
    }

    public function hasWebChannel(): bool
    {
        return in_array(self::CHANNEL_WEB, $this->channels, true);
    }

    public function hasApiChannel(): bool
    {
        return in_array(self::CHANNEL_API, $this->channels, true);
    }

    public function adminPrefix(): string
    {
        return $this->adminPrefix;
    }

    /**
     * @return list<string>
     */
    public function portals(): array
    {
        return $this->portals;
    }

    /**
     * Extra non-admin, non-customer portals that should be scaffolded via PortalInstaller.
     *
     * @return list<string>
     */
    public function scaffoldablePortals(): array
    {
        if (! $this->usesRoleGroups()) {
            return [];
        }

        return array_values(array_filter(
            $this->portals,
            static fn (string $slug): bool => ! in_array($slug, ['admin', 'customer'], true),
        ));
    }

    public function defaultRegistrationRoleGroup(): ?string
    {
        if (! $this->usesRoleGroups()) {
            return null;
        }

        return in_array('customer', $this->portals, true) ? 'customer' : null;
    }

    public function qualityProfile(): string
    {
        return $this->qualityProfile;
    }

    public function isStrictQuality(): bool
    {
        return $this->qualityProfile === self::QUALITY_STRICT;
    }

    /**
     * @return array{
     *     tier: string,
     *     preset: string,
     *     admin_prefix: string,
     *     portals: list<string>,
     *     modules: list<string>,
     *     capabilities: array{
     *         rbac: string,
     *         registration: string,
     *         channels: list<string>,
     *         user_type_column: bool,
     *         auth_features: array{
     *             login_field: string,
     *             email_verification: bool,
     *             two_factor: bool,
     *             separate_admin_login: bool,
     *             auth_layout: string
     *         },
     *         scoping: array{
     *             resolver: string,
     *             switcher: bool,
     *             invitations: bool
     *         },
     *         quality_profile: string
     *     }
     * }
     */
    public function toManifestArray(): array
    {
        return [
            'tier' => $this->preset,
            'preset' => $this->preset,
            'admin_prefix' => $this->adminPrefix,
            'portals' => $this->portals,
            'modules' => $this->modules,
            'capabilities' => [
                'rbac' => $this->rbac,
                'registration' => $this->registration,
                'channels' => $this->channels,
                'user_type_column' => $this->usesUserTypeColumn(),
                'auth_features' => $this->authFeatures,
                'scoping' => $this->scoping,
                'quality_profile' => $this->qualityProfile,
            ],
        ];
    }

    /**
     * @return array{
     *     login_field: string,
     *     email_verification: bool,
     *     two_factor: bool,
     *     separate_admin_login: bool,
     *     auth_layout: string
     * }
     */
    private static function defaultAuthFeatures(): array
    {
        return [
            'login_field' => 'email',
            'email_verification' => false,
            'two_factor' => false,
            'separate_admin_login' => false,
            'auth_layout' => 'basic',
        ];
    }

    /**
     * @param  array<mixed>  $channels
     * @return list<string>
     */
    private static function normalizeChannels(array $channels): array
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn (mixed $item): string => strtolower(trim((string) $item)), $channels),
            static fn (string $item): bool => in_array($item, self::VALID_CHANNELS, true),
        )));

        return $normalized === [] ? [self::CHANNEL_WEB] : $normalized;
    }

    /**
     * @param  array<mixed>  $portals
     * @return list<string>
     */
    private static function normalizePortals(array $portals, string $rbac): array
    {
        if (! in_array($rbac, [self::RBAC_MULTI_GROUP, self::RBAC_SCOPED], true)) {
            return ['admin'];
        }

        $parsed = array_values(array_filter(array_map(
            static fn (mixed $item): string => Str::slug(trim((string) $item)),
            $portals,
        )));

        return array_values(array_unique(array_merge(['admin'], $parsed)));
    }

    /**
     * @param  array<string, mixed>  $features
     * @return array{
     *     login_field: string,
     *     email_verification: bool,
     *     two_factor: bool,
     *     separate_admin_login: bool,
     *     auth_layout: string
     * }
     */
    private static function normalizeAuthFeatures(array $features): array
    {
        $loginField = in_array((string) ($features['login_field'] ?? 'email'), ['email', 'phone', 'both'], true)
            ? (string) $features['login_field']
            : 'email';

        $authLayout = in_array((string) ($features['auth_layout'] ?? 'basic'), ['basic', 'cover'], true)
            ? (string) $features['auth_layout']
            : 'basic';

        return [
            'login_field' => $loginField,
            'email_verification' => (bool) ($features['email_verification'] ?? false),
            'two_factor' => (bool) ($features['two_factor'] ?? false),
            'separate_admin_login' => (bool) ($features['separate_admin_login'] ?? false),
            'auth_layout' => $authLayout,
        ];
    }

    /**
     * @param  array<string, mixed>  $scoping
     * @return array{
     *     resolver: string,
     *     switcher: bool,
     *     invitations: bool
     * }
     */
    private static function normalizeScoping(array $scoping, string $rbac): array
    {
        if ($rbac !== self::RBAC_SCOPED) {
            return [
                'resolver' => self::SCOPING_RESOLVER_SESSION,
                'switcher' => false,
                'invitations' => (bool) ($scoping['invitations'] ?? false),
            ];
        }

        $resolver = (string) ($scoping['resolver'] ?? self::SCOPING_RESOLVER_SESSION);
        if (! in_array($resolver, self::VALID_SCOPING_RESOLVERS, true)) {
            $resolver = self::SCOPING_RESOLVER_SESSION;
        }

        return [
            'resolver' => $resolver,
            'switcher' => (bool) ($scoping['switcher'] ?? true),
            'invitations' => (bool) ($scoping['invitations'] ?? true),
        ];
    }
}
