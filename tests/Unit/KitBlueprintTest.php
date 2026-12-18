<?php

declare(strict_types=1);

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\KitManifest;
use Illuminate\Filesystem\Filesystem;

it('builds accurate capability defaults for all 6 presets and custom mode', function (): void {
    $t1 = KitBlueprint::fromPreset(KitBlueprint::PRESET_TIER_1);
    expect($t1->hasRbac())->toBeFalse()
        ->and($t1->hasPublicRegistration())->toBeFalse()
        ->and($t1->usesUserTypeColumn())->toBeFalse()
        ->and($t1->hasApiChannel())->toBeFalse();

    $t2 = KitBlueprint::fromPreset(KitBlueprint::PRESET_TIER_2);
    expect($t2->usesStandardRbac())->toBeTrue()
        ->and($t2->hasPublicRegistration())->toBeTrue()
        ->and($t2->usesUserTypeColumn())->toBeTrue()
        ->and($t2->usesRoleGroups())->toBeFalse();

    $t3 = KitBlueprint::fromPreset(KitBlueprint::PRESET_TIER_3);
    expect($t3->usesStandardRbac())->toBeTrue()
        ->and($t3->hasPublicRegistration())->toBeFalse()
        ->and($t3->usesUserTypeColumn())->toBeFalse();

    $t4 = KitBlueprint::fromPreset(KitBlueprint::PRESET_TIER_4);
    expect($t4->rbacMode())->toBe(KitBlueprint::RBAC_MULTI_GROUP)
        ->and($t4->usesRoleGroups())->toBeTrue()
        ->and($t4->isScoped())->toBeFalse()
        ->and($t4->defaultRegistrationRoleGroup())->toBe('customer');

    $t5 = KitBlueprint::fromPreset(KitBlueprint::PRESET_TIER_5);
    expect($t5->rbacMode())->toBe(KitBlueprint::RBAC_SCOPED)
        ->and($t5->usesRoleGroups())->toBeTrue()
        ->and($t5->isScoped())->toBeTrue()
        ->and($t5->scoping['switcher'])->toBeTrue()
        ->and($t5->scoping['invitations'])->toBeTrue();

    $t6 = KitBlueprint::fromPreset(KitBlueprint::PRESET_TIER_6);
    expect($t6->usesStandardRbac())->toBeTrue()
        ->and($t6->hasWebChannel())->toBeTrue()
        ->and($t6->hasApiChannel())->toBeTrue()
        ->and($t6->usesUserTypeColumn())->toBeTrue();

    $custom = KitBlueprint::fromPreset(KitBlueprint::PRESET_CUSTOM, [
        'rbac' => KitBlueprint::RBAC_SCOPED,
        'registration' => KitBlueprint::REG_DISABLED,
        'channels' => ['web', 'api'],
        'portals' => ['admin', 'branch'],
        'quality_profile' => KitBlueprint::QUALITY_STRICT,
    ]);
    expect($custom->isScoped())->toBeTrue()
        ->and($custom->hasPublicRegistration())->toBeFalse()
        ->and($custom->hasApiChannel())->toBeTrue()
        ->and($custom->defaultRegistrationRoleGroup())->toBeNull()
        ->and($custom->scaffoldablePortals())->toBe(['branch'])
        ->and($custom->isStrictQuality())->toBeTrue();
});

it('hydrates legacy v1.0 tier-4 manifest as scoped for backward compatibility', function (): void {
    $legacy = KitBlueprint::fromManifestArray([
        'tier' => 'tier-4',
        'admin_prefix' => 'admin',
        'portals' => ['admin', 'customer', 'seller'],
        'modules' => ['profile', 'users', 'roles'],
    ]);

    expect($legacy->preset())->toBe(KitBlueprint::PRESET_TIER_4)
        ->and($legacy->isScoped())->toBeTrue()
        ->and($legacy->usesRoleGroups())->toBeTrue();
});

it('preserves full capabilities in config/kit.php when adding modules and portals', function (): void {
    $files = new Filesystem;
    $tempBase = sys_get_temp_dir().'/laravel-kit-blueprint-'.uniqid();
    $files->ensureDirectoryExists($tempBase);

    try {
        $manifest = new KitManifest($files, $tempBase);
        $blueprint = KitBlueprint::fromPreset(KitBlueprint::PRESET_TIER_5, [
            'registration' => KitBlueprint::REG_DISABLED,
            'channels' => ['web', 'api'],
            'portals' => ['admin', 'branch'],
            'quality_profile' => KitBlueprint::QUALITY_STRICT,
            'modules' => ['profile', 'users', 'roles'],
        ]);

        $manifest->writeBlueprint($blueprint);
        $manifest->addModule('settings');
        $manifest->addPortal('warehouse');

        $reloaded = $manifest->blueprint();
        expect($reloaded->preset())->toBe(KitBlueprint::PRESET_TIER_5)
            ->and($reloaded->isScoped())->toBeTrue()
            ->and($reloaded->hasPublicRegistration())->toBeFalse()
            ->and($reloaded->hasApiChannel())->toBeTrue()
            ->and($reloaded->isStrictQuality())->toBeTrue()
            ->and($reloaded->portals())->toBe(['admin', 'branch', 'warehouse'])
            ->and($reloaded->modules)->toContain('settings');
    } finally {
        $files->deleteDirectory($tempBase);
    }
});
