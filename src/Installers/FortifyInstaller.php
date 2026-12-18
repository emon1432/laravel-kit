<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\KitBlueprint;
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

    public function install(KitBlueprint|string $blueprintOrTier, ?string $adminPrefix = null, bool $overwrite = true): void
    {
        $blueprint = KitBlueprint::resolve($blueprintOrTier);
        if ($adminPrefix !== null && trim($adminPrefix, '/') !== '') {
            $blueprint = $blueprint->withOverrides(['admin_prefix' => $adminPrefix]);
        }

        $base = $this->basePath ?? base_path();
        $resolvedPrefix = $blueprint->adminPrefix();
        $hasPublicRegistration = $blueprint->hasPublicRegistration();
        $usesUserType = $blueprint->usesUserTypeColumn();
        $usesRoleGroups = $blueprint->usesRoleGroups();
        $authFeatures = $blueprint->authFeatures;

        // 1. Users table enhancement migration
        $userTypeColumn = $usesUserType
            ? "if (! Schema::hasColumn('users', 'user_type')) {\n                \$table->string('user_type', 20)->default('customer')->index()->after('status');\n            }"
            : '// No user_type column required for this blueprint.';

        $this->publisher->publish(
            'auth/migrations/2026_01_01_000010_add_kit_columns_to_users_table.php.stub',
            $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'migrations'.DIRECTORY_SEPARATOR.'2026_01_01_000010_add_kit_columns_to_users_table.php',
            ['USER_TYPE_COLUMN' => $userTypeColumn],
            $overwrite,
        );

        // 2. Capability-aware User model
        [$traitImport, $traitUse, $fillableExtra] = match (true) {
            ! $blueprint->hasRbac() => [
                '',
                '',
                '',
            ],
            $blueprint->rbacMode() === KitBlueprint::RBAC_MULTI_GROUP => [
                'use App\Traits\HasGroupRoles;',
                'use HasGroupRoles;',
                '',
            ],
            $blueprint->isScoped() => [
                'use App\Traits\HasScopedRoles;',
                'use HasScopedRoles;',
                '',
            ],
            default => [
                'use App\Traits\HasRoles;',
                'use HasRoles;',
                $usesUserType ? "'user_type'," : '',
            ],
        };

        $hasApi = $blueprint->hasApiChannel();
        $hasEmailVerification = (bool) ($authFeatures['email_verification'] ?? false);
        $hasTwoFactor = (bool) ($authFeatures['two_factor'] ?? false);

        $this->publisher->publish(
            'auth/Models/User.php.stub',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Models'.DIRECTORY_SEPARATOR.'User.php',
            [
                'USER_TRAIT_IMPORT' => $traitImport,
                'USER_TRAIT_USE' => $traitUse,
                'USER_FILLABLE_EXTRA' => $fillableExtra,
                'USER_SANCTUM_IMPORT' => $hasApi ? 'use Laravel\Sanctum\HasApiTokens;' : '',
                'USER_SANCTUM_USE' => $hasApi ? 'use HasApiTokens;' : '',
                'USER_VERIFY_EMAIL_IMPORT' => $hasEmailVerification ? 'use Illuminate\Contracts\Auth\MustVerifyEmail;' : '',
                'USER_IMPLEMENTS' => $hasEmailVerification ? ' implements MustVerifyEmail' : '',
                'USER_TWO_FACTOR_IMPORT' => $hasTwoFactor ? 'use Laravel\Fortify\TwoFactorAuthenticatable;' : '',
                'USER_TWO_FACTOR_USE' => $hasTwoFactor ? 'use TwoFactorAuthenticatable;' : '',
            ],
            $overwrite,
        );

        // 3. Fortify config
        $loginField = (string) ($authFeatures['login_field'] ?? 'email');
        $usernameField = $loginField === 'phone' ? 'phone' : 'email';
        $authLayout = (string) ($authFeatures['auth_layout'] ?? 'basic');

        $this->publisher->publish(
            'auth/config/fortify.php.stub',
            $base.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'fortify.php',
            [
                'ADMIN_PREFIX' => $resolvedPrefix,
                'FORTIFY_USERNAME_FIELD' => $usernameField,
                'FORTIFY_AUTH_LAYOUT' => $authLayout,
                'FORTIFY_REGISTRATION_FEATURE' => $hasPublicRegistration ? 'Features::registration(),' : '// Public registration disabled for this blueprint.',
                'FORTIFY_EMAIL_VERIFICATION_FEATURE' => $hasEmailVerification ? 'Features::emailVerification(),' : '// Email verification disabled.',
                'FORTIFY_TWO_FACTOR_FEATURE' => $hasTwoFactor ? "Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true])," : '// Two-factor authentication disabled.',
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
            $extraAttrs = $usesUserType
                ? "'user_type' => 'customer',"
                : '// No extra attributes.';

            $defaultGroup = $blueprint->defaultRegistrationRoleGroup();
            $postCreate = match (true) {
                $defaultGroup === null => '// No default role assignment needed.',
                $blueprint->isScoped() => "\$user->assignRole('{$defaultGroup}', null, '{$defaultGroup}');",
                default => "\$user->assignRole('{$defaultGroup}', '{$defaultGroup}');",
            };

            $this->publisher->publish(
                'auth/Actions/Fortify/CreateNewUser.php.stub',
                $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Actions'.DIRECTORY_SEPARATOR.'Fortify'.DIRECTORY_SEPARATOR.'CreateNewUser.php',
                [
                    'NEW_USER_INITIAL_STATUS' => $blueprint->requiresRegistrationApproval() ? 'pending' : 'active',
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

        $userLookup = match ($loginField) {
            'phone' => <<<'PHP'
$identifier = trim((string) $request->input(Fortify::username()));
            $user = User::query()
                ->where('phone', $identifier)
                ->first();
PHP,
            'both' => <<<'PHP'
$identifier = trim((string) $request->input(Fortify::username()));
            $user = User::query()
                ->where('email', Str::lower($identifier))
                ->orWhere('phone', $identifier)
                ->first();
PHP,
            default => <<<'PHP'
$user = User::query()
                ->where('email', Str::lower((string) $request->input('email')))
                ->first();
PHP,
        };

        $this->publisher->publish(
            'auth/Providers/FortifyServiceProvider.php.stub',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Providers'.DIRECTORY_SEPARATOR.'FortifyServiceProvider.php',
            [
                'FORTIFY_CREATE_NEW_USER' => $createNewUserBinding,
                'FORTIFY_USER_LOOKUP' => $userLookup,
            ],
            $overwrite,
        );

        $this->publisher->publish(
            'auth/Http/Responses/LoginResponse.php.stub',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Responses'.DIRECTORY_SEPARATOR.'LoginResponse.php',
            ['LOGIN_REDIRECT_LOGIC' => $this->loginRedirectLogic($blueprint, $resolvedPrefix)],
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

        if ($usesUserType) {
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

        $adminMiddleware = match (true) {
            $usesUserType => ['web', 'auth', 'active', 'admin'],
            $usesRoleGroups => ['web', 'auth', 'active', 'role.group:admin'],
            default => ['web', 'auth', 'active'],
        };

        $this->routeInjector->registerMiddlewareAliases($middlewareAliases);
        $this->routeInjector->registerRouteFileInBootstrap('routes/admin.php', $resolvedPrefix, 'admin.', $adminMiddleware);
        $this->providerInjector->register('App\Providers\FortifyServiceProvider::class');
    }

    private function loginRedirectLogic(KitBlueprint $blueprint, string $adminPrefix): string
    {
        if ($blueprint->usesUserTypeColumn()) {
            return <<<PHP
if ((\$user->user_type ?? 'customer') === 'admin') {
            return redirect()->intended('/{$adminPrefix}/dashboard');
        }

        return redirect()->intended('/');
PHP;
        }

        if ($blueprint->usesRoleGroups()) {
            return <<<'PHP'
$portalPrefix = method_exists($user, 'primaryPortalPrefix')
            ? $user->primaryPortalPrefix()
            : null;

        if ($portalPrefix !== null && $portalPrefix !== '') {
            return redirect()->intended('/'.trim($portalPrefix, '/').'/dashboard');
        }

        return redirect()->intended('/');
PHP;
        }

        return "return redirect()->intended('/{$adminPrefix}/dashboard');";
    }

    public function files(): Filesystem
    {
        return $this->files;
    }
}
