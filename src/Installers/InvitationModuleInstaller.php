<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\MenuInjector;
use Emon1432\LaravelKit\Support\PermissionInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Filesystem\Filesystem;

final class InvitationModuleInstaller
{
    public function __construct(
        private readonly Filesystem $files,
        private readonly StubPublisher $publisher,
        private readonly RouteInjector $routeInjector,
        private readonly MenuInjector $menuInjector,
        private readonly PermissionInjector $permissionInjector,
        private readonly ?string $basePath = null,
    ) {}

    public function install(KitBlueprint|string $blueprintOrTier, bool $overwrite = true): void
    {
        $blueprint = KitBlueprint::resolve($blueprintOrTier);
        $base = $this->basePath ?? base_path();
        $hasRbac = $blueprint->hasRbac();
        $isScoped = $blueprint->isScoped();

        $assignRoleLogic = match (true) {
            $isScoped => <<<'PHP'
if ($invitation->role_id !== null && class_exists(\App\Models\Role::class)) {
                $role = \App\Models\Role::query()->find($invitation->role_id);
                if ($role !== null) {
                    $scope = null;
                    if ($invitation->scope_type !== null && $invitation->scope_id !== null) {
                        $scopeClass = \Illuminate\Database\Eloquent\Relations\Relation::getMorphedModel($invitation->scope_type) ?? $invitation->scope_type;
                        if (class_exists($scopeClass)) {
                            $scope = $scopeClass::query()->find($invitation->scope_id);
                        }
                    }
                    $user->assignRole($role, $scope);
                }
            }
PHP,
            $blueprint->usesRoleGroups() => <<<'PHP'
if ($invitation->role_id !== null && class_exists(\App\Models\Role::class)) {
                $role = \App\Models\Role::query()->find($invitation->role_id);
                if ($role !== null) {
                    $user->assignRole($role);
                }
            }
PHP,
            $hasRbac => <<<'PHP'
if ($invitation->role_id !== null && class_exists(\App\Models\Role::class)) {
                $role = \App\Models\Role::query()->find($invitation->role_id);
                if ($role !== null) {
                    $user->syncRoles([$role->id]);
                }
            }
PHP,
            default => '// No RBAC role assignment required.',
        };

        $roleRelation = $hasRbac
            ? "public function role(): BelongsTo\n    {\n        return \$this->belongsTo(Role::class, 'role_id');\n    }"
            : '// RBAC is disabled; role relation omitted.';

        $roleRules = $hasRbac
            ? "'role_id' => ['nullable', 'integer', 'exists:roles,id'],"
            : "'role_id' => ['nullable', 'integer'],";

        $scopeRules = $isScoped
            ? "'scope_type' => ['nullable', 'string', 'max:150'],\n            'scope_id' => ['nullable', 'integer', 'min:1'],"
            : "'scope_type' => ['nullable', 'string', 'max:150'],\n            'scope_id' => ['nullable', 'integer', 'min:1'],";

        $roleCell = $hasRbac
            ? <<<'PHP'
$roleName = $invitation->role?->name ?? __('None');
                $scopeBadge = $invitation->scope_type !== null && $invitation->scope_id !== null
                    ? '<br><small class="text-body-secondary">'.e(class_basename($invitation->scope_type).' #'.$invitation->scope_id).'</small>'
                    : '';
                $roleHtml = '<span class="badge bg-label-primary">'.e($roleName).'</span>'.$scopeBadge;
PHP
            : "\$roleHtml = '<span class=\"badge bg-label-secondary\">'.__('Standard').'</span>';";

        $replacements = [
            'INVITATION_ROLE_RELATION' => $roleRelation,
            'INVITATION_ASSIGN_ROLE' => $assignRoleLogic,
            'INVITATION_ROLE_RULES' => $roleRules,
            'INVITATION_SCOPE_RULES' => $scopeRules,
            'INVITATION_ROLE_IMPORT' => $hasRbac ? 'use App\Models\Role;' : '',
            'INVITATION_ROLES_VIEW_DATA' => $hasRbac
                ? "'roles' => Role::query()->where('status', 'active')->orderBy('name')->get(),"
                : "'roles' => collect(),",
            'INVITATION_WITH_RELATIONS' => $hasRbac ? "['inviter', 'role']" : "['inviter']",
            'INVITATION_ROLE_CELL' => $roleCell,
        ];

        $this->publisher->publishDirectory('modules/invitations/migrations', $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'migrations', $replacements, $overwrite);
        $this->publisher->publishDirectory('modules/invitations/Models', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Models', $replacements, $overwrite);
        $this->publisher->publishDirectory('modules/invitations/Notifications', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Notifications', $replacements, $overwrite);
        $this->publisher->publishDirectory('modules/invitations/Actions', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Actions', $replacements, $overwrite);
        $this->publisher->publishDirectory('modules/invitations/Http', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http', $replacements, $overwrite);
        $this->publisher->publishDirectory('modules/invitations/views', $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views', $replacements, $overwrite);

        if ($hasRbac) {
            $this->permissionInjector->inject('invitations', ['view', 'create', 'delete']);
        }

        $permissionLine = $hasRbac ? "\n        'permission' => 'invitations.view'," : '';
        $menuSnippet = <<<PHP
    [
        'key' => 'invitations',
        'title' => 'Invitations',
        'section' => 'User Management',
        'order' => 25,
        'icon' => 'ti tabler-mail-plus',
        'route' => 'admin.invitations.index',
        'active_pattern' => 'admin.invitations.*',{$permissionLine}
    ],
PHP;
        $this->menuInjector->inject('invitations', $menuSnippet);

        $adminRoutes = $hasRbac
            ? <<<'PHP'
Route::prefix('invitations')->name('invitations.')->controller(\App\Http\Controllers\Admin\InvitationController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('permission:invitations.view')->name('index');
    Route::post('/', 'store')->middleware('permission:invitations.create')->name('store');
    Route::post('/{invitation}/resend', 'resend')->middleware('permission:invitations.create')->name('resend');
    Route::delete('/{invitation}', 'destroy')->middleware('permission:invitations.delete')->name('destroy');
});
PHP
            : <<<'PHP'
Route::prefix('invitations')->name('invitations.')->controller(\App\Http\Controllers\Admin\InvitationController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::post('/{invitation}/resend', 'resend')->name('resend');
    Route::delete('/{invitation}', 'destroy')->name('destroy');
});
PHP;

        $this->routeInjector->injectIntoRouteFile('routes/admin.php', 'invitations', $adminRoutes);

        $webRoutesPath = $base.DIRECTORY_SEPARATOR.'routes'.DIRECTORY_SEPARATOR.'web.php';
        if ($this->files->exists($webRoutesPath)) {
            $publicRoutes = <<<'PHP'
Route::prefix('invitations')->name('invitations.')->controller(\App\Http\Controllers\InvitationAcceptController::class)->group(function (): void {
    Route::get('/{token}', 'show')->name('accept');
    Route::post('/{token}', 'accept')->middleware('throttle:10,1')->name('accept.store');
});
PHP;
            $this->routeInjector->injectIntoRouteFile('routes/web.php', 'invitations-public', $publicRoutes);
        }
    }
}
