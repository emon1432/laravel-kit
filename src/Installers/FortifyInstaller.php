<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\KitManifest;
use Emon1432\LaravelKit\Support\ProviderInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Filesystem\Filesystem;

final class FortifyInstaller
{
    public function __construct(
        private readonly Filesystem $files,
        private readonly StubPublisher $publisher,
        private readonly RouteInjector $routeInjector,
        private readonly ProviderInjector $providerInjector,
        private readonly ?string $basePath = null,
    ) {}

    public function install(string $tier, string $adminPrefix = 'admin', bool $overwrite = true): void
    {
        $base = $this->basePath ?? base_path();
        $adminPrefix = trim($adminPrefix, '/');
        $hasPublicRegistration = in_array($tier, [KitManifest::TIER_2, KitManifest::TIER_4], true);

        // 1. Users table enhancement migration
        $userTypeColumn = $tier === KitManifest::TIER_2
            ? "if (! Schema::hasColumn('users', 'user_type')) {\n                \$table->string('user_type', 20)->default('customer')->index()->after('status');\n            }"
            : '// No user_type column required for this tier.';

        $this->publisher->publish(
            'auth/migrations/2026_01_01_000010_add_kit_columns_to_users_table.php.stub',
            $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'migrations'.DIRECTORY_SEPARATOR.'2026_01_01_000010_add_kit_columns_to_users_table.php',
            ['USER_TYPE_COLUMN' => $userTypeColumn],
            $overwrite,
        );

        // 2. Tier-aware User model
        [$traitImport, $traitUse, $fillableExtra] = match ($tier) {
            KitManifest::TIER_1 => [
                '',
                '',
                '',
            ],
            KitManifest::TIER_2 => [
                'use App\Traits\HasRoles;',
                'use HasRoles;',
                "'user_type',",
            ],
            KitManifest::TIER_3 => [
                'use App\Traits\HasRoles;',
                'use HasRoles;',
                '',
            ],
            default => [
                'use App\Traits\HasScopedRoles;',
                'use HasScopedRoles;',
                '',
            ],
        };

        $this->publisher->publish(
            'auth/Models/User.php.stub',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Models'.DIRECTORY_SEPARATOR.'User.php',
            [
                'USER_TRAIT_IMPORT' => $traitImport,
                'USER_TRAIT_USE' => $traitUse,
                'USER_FILLABLE_EXTRA' => $fillableExtra,
            ],
            $overwrite,
        );

        // 3. Fortify config
        $this->publisher->publish(
            'auth/config/fortify.php.stub',
            $base.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'fortify.php',
            [
                'ADMIN_PREFIX' => $adminPrefix,
                'FORTIFY_REGISTRATION_FEATURE' => $hasPublicRegistration ? 'Features::registration(),' : '// Public registration disabled for this tier.',
            ],
            $overwrite,
        );

        // 4. ResetUserPassword & CreateNewUser actions
        $this->publisher->publish(
            'auth/Actions/Fortify/ResetUserPassword.php.stub',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Actions'.DIRECTORY_SEPARATOR.'Fortify'.DIRECTORY_SEPARATOR.'ResetUserPassword.php',
            [],
            $overwrite,
        );

        if ($hasPublicRegistration) {
            $extraAttrs = $tier === KitManifest::TIER_2
                ? "'user_type' => 'customer',"
                : '// No extra attributes.';

            $postCreate = $tier === KitManifest::TIER_4
                ? "\$user->assignRole('customer', null, 'customer');"
                : '// No default role assignment needed.';

            $this->publisher->publish(
                'auth/Actions/Fortify/CreateNewUser.php.stub',
                $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Actions'.DIRECTORY_SEPARATOR.'Fortify'.DIRECTORY_SEPARATOR.'CreateNewUser.php',
                [
                    'NEW_USER_EXTRA_ATTRIBUTES' => $extraAttrs,
                    'NEW_USER_POST_CREATE' => $postCreate,
                ],
                $overwrite,
            );
        }

        // 5. FortifyServiceProvider & LoginResponse
        $createNewUserBinding = $hasPublicRegistration
            ? 'Fortify::createUsersUsing(\App\Actions\Fortify\CreateNewUser::class);'
            : '// Public registration disabled.';

        $this->publisher->publish(
            'auth/Providers/FortifyServiceProvider.php.stub',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Providers'.DIRECTORY_SEPARATOR.'FortifyServiceProvider.php',
            ['FORTIFY_CREATE_NEW_USER' => $createNewUserBinding],
            $overwrite,
        );

        $this->publisher->publish(
            'auth/Http/Responses/LoginResponse.php.stub',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Responses'.DIRECTORY_SEPARATOR.'LoginResponse.php',
            ['LOGIN_REDIRECT_LOGIC' => $this->loginRedirectLogic($tier, $adminPrefix)],
            $overwrite,
        );

        // 6. Base Middleware
        $this->publisher->publish(
            'auth/Http/Middleware/EnsureUserIsActive.php.stub',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Middleware'.DIRECTORY_SEPARATOR.'EnsureUserIsActive.php',
            [],
            $overwrite,
        );

        $middlewareAliases = [
            'active' => '\App\Http\Middleware\EnsureUserIsActive::class',
        ];

        if ($tier === KitManifest::TIER_2) {
            $this->publisher->publish(
                'auth/Http/Middleware/EnsureUserIsAdmin.php.stub',
                $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Middleware'.DIRECTORY_SEPARATOR.'EnsureUserIsAdmin.php',
                [],
                $overwrite,
            );
            $middlewareAliases['admin'] = '\App\Http\Middleware\EnsureUserIsAdmin::class';
        }

        // 7. Admin routes file & bootstrap wiring
        $this->publisher->publish(
            'auth/routes/admin.php.stub',
            $base.DIRECTORY_SEPARATOR.'routes'.DIRECTORY_SEPARATOR.'admin.php',
            [],
            false,
        );

        $adminMiddleware = match ($tier) {
            KitManifest::TIER_2 => ['web', 'auth', 'active', 'admin'],
            KitManifest::TIER_4 => ['web', 'auth', 'active', 'role.group:admin'],
            default => ['web', 'auth', 'active'],
        };

        $this->routeInjector->registerMiddlewareAliases($middlewareAliases);
        $this->routeInjector->registerRouteFileInBootstrap('routes/admin.php', $adminPrefix, 'admin.', $adminMiddleware);
        $this->providerInjector->register('App\Providers\FortifyServiceProvider::class');
    }

    private function loginRedirectLogic(string $tier, string $adminPrefix): string
    {
        return match ($tier) {
            KitManifest::TIER_2 => <<<PHP
if ((\$user->user_type ?? 'customer') === 'admin') {
            return redirect()->intended('/{$adminPrefix}/dashboard');
        }

        return redirect()->intended('/');
PHP,
            KitManifest::TIER_4 => <<<'PHP'
$portalPrefix = method_exists($user, 'primaryPortalPrefix')
            ? $user->primaryPortalPrefix()
            : null;

        if ($portalPrefix !== null && $portalPrefix !== '') {
            return redirect()->intended('/'.trim($portalPrefix, '/').'/dashboard');
        }

        return redirect()->intended('/');
PHP,
            default => "return redirect()->intended('/{$adminPrefix}/dashboard');",
        };
    }

    public function files(): Filesystem
    {
        return $this->files;
    }
}
