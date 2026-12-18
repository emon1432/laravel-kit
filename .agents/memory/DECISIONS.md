# Architectural Decision Records (DECISIONS)

## ADR-001: Distribution Model — Option B (Reusable `--dev` Composer Package)
- **Date:** 2026-12-09
- **Status:** Accepted & Locked
- **Decision:** Build `emon1432/laravel-kit` (`https://github.com/emon1432/laravel-kit`) as a standalone `--dev` Laravel Composer package (`type: "library"`).
- **Rationale:** Additive generation produces zero dead code, works across future Laravel versions (`laravel new`), supports on-demand module additions (`kit:add`), and leaves client projects 100% independent in production without private package access.

## ADR-002: Package Tech Stack — PHP 8.3+ & Laravel Ecosystem
- **Date:** 2026-12-09
- **Status:** Accepted & Locked
- **Decision:** Build the package in pure PHP 8.3+ using Illuminate components (`support`, `console`, `filesystem`), `laravel/prompts`, and `orchestra/testbench` + `pestphp/pest`.
- **Rationale:** Runs natively as Artisan commands (`kit:install`, `kit:add`, `kit:portal`) inside any Laravel app with no external Node/Python/Go runtime required.

## ADR-003: Authentication & Custom Generic RBAC
- **Date:** 2026-12-09
- **Status:** Accepted & Locked
- **Decision:** Use `laravel/fortify` for authentication and build a **Custom Generic RBAC** system (instead of `spatie/laravel-permission`) with 4 progressive tiers:
  - Tier 1: No RBAC tables (simple admin only).
  - Tier 2 & 3: `roles` + `role_user` + `config/permissions.php` + `Gate::before()` + caching.
  - Tier 4: `role_groups` + `roles` + polymorphic scoped `role_user` (`scope_type`, `scope_id`) + `BelongsToScope` trait.
- **Rationale:** `spatie/laravel-permission` lacks native `role_groups` and polymorphic multi-entity scoping (`Store`, `Warehouse`, `Branch`). Custom Generic RBAC covers all 4 tiers cleanly with 0–3 tables while preserving standard Laravel `@can()` ergonomics.

## ADR-004: Admin UI Stack & Toast Notifications
- **Date:** 2026-12-09
- **Status:** Accepted & Locked
- **Decision:** Use pure Blade + Vuexy (Bootstrap 5 + Vanilla JS/jQuery) with `appslabke/lara-izitoast` for toast notifications and Vuexy SweetAlert2 for delete confirmations.
- **Rationale:** Matches the curated Vuexy HTML Admin Template workflow and proven Laravel 13 setup without Livewire/Flux overhead.

## ADR-005: Local Sandbox & `kit:sync` Live Preview Workflow
- **Date:** 2026-12-18
- **Status:** Accepted
- **Decision:** Keep the package repo free of any embedded Laravel app (Rule #2), and provide an external sibling sandbox (`../laravel-kit-sandbox`) managed by `scripts/sandbox.sh` + Composer scripts (`sandbox:init`, `sandbox:reset`, `sandbox:dev`) combined with a pure-PHP `php artisan kit:sync` command supporting `--watch`, `--views-only`, and `--symlink-assets`.
- **Rationale:** Eliminates the slow "push to Git -> create fresh Laravel app -> install" feedback loop while preserving zero runtime dependencies and pure PHP 8.3+ tooling (no Node/chokidar required). Full tier resets take ~2 seconds via a clean Git base snapshot in the sandbox, and stub/UI edits sync in milliseconds.

## ADR-006: `jogajog-qr` Vuexy UI, Reusable Blade Components, DataTable & AJAX Form Engine
- **Date:** 2026-12-18
- **Status:** Accepted
- **Decision:** Adopt the `jogajog-qr` Vuexy admin UI architecture across `laravel-kit` stubs while keeping everything 100% tier-aware (Tier 1–4) and free of project-specific helper dependencies:
  - Curated Vuexy core assets (`core.css`, `demo.css`, `config.js`, `main.js`, `img/customizer/`, `flag-icons.css`) plus `@algolia`, `@form-validation`, `bs-stepper`, `tagify`, `bootstrap-select`, `typeahead-js`, `bloodhound`, `cleave-zen`, `moment`, and `iziToast` (total ~9.0 MB).
  - Unified frontend engine in `scripts.blade.php.stub`: `.common-datatable` (server-side DataTables with export dropdown & responsive modal), `.common-form` (`@form-validation` + AJAX `FormData` submission + inline 422 errors + `iziToast`), SweetAlert2 AJAX record actions (`.delete-record`, `.restore-record`, `.permanently-delete-record`, `.ajax-record-action`, plus `.js-delete-form`), `initSelect2()`, `Tagify`, `initAdminTooltips()`, password toggle, and `initAdminGlobalSearch()` (`[CTRL + K]`).
  - Backend `App\Support\Datatable\ServerSideDatatable`, `GlobalSearchController`, `DashboardController::clearCache()`, and 7 reusable Blade components (`Actions`, `StatusBadge`, `UserInfo`, `FormActionButton`, `ContactInfo`, `TotalUsers`, `PermissionsViewModal`).
- **Rationale:** Gives every scaffolded application the polished Vuexy look-and-feel, server-side DataTables, and smooth AJAX form UX out of the box across all 4 RBAC tiers without coupling to any single downstream app's helpers or database schema.

## ADR-007: v2.0 Capability-Driven `KitBlueprint` & 6-Tier Presets
- **Date:** 2026-12-18
- **Status:** Accepted
- **Decision:** Evolve the rigid 4-tier string architecture into an immutable `KitBlueprint` capability matrix (`rbac`, `registration`, `channels`, `auth_features`, `portals`, `scoping`, `quality_profile`) with 6 named presets (`tier-1`..`tier-6`) plus `custom` mode, stored in `config/kit.php` under `capabilities` while preserving 100% backward compatibility with v1.0 manifests and CLI flags.
- **Rationale:** Decouples orthogonal architectural decisions (e.g., allows Tier 5 Scoped Multi-Branch ERP with `registration: disabled` and no `customer` portal, separates Tier 4 Multi-Portal without scoping from Tier 5 Scoped SaaS, and enables Sanctum API channels on any tier) without duplicating installer logic. Also lays the foundation for v2.0 Phases 2–6 (Portal upgrades, Scope Switcher, Invitations, Sanctum API, Impersonation/Suspension, `kit:make-crud`, Better Defaults, Generated Pest Tests, and Quality/CI Pack).

## ADR-008: Phase 2 — `multi-group` vs `scoped` RBAC Split, Portal Menus, `ScopeContext` & Invitations
- **Date:** 2026-12-18
- **Status:** Accepted
- **Decision:**
  - Split role-group RBAC into two distinct engines: `stubs/rbac/multi-group/` (`HasGroupRoles`, `role_groups`, `roles`, `role_user` without polymorphic scope columns) for Tier 4 Multi-Portal apps, and `stubs/rbac/scoped/` (`HasScopedRoles`, `BelongsToScope`, `EnsureScopeAccess`, `ScopeContext`, `ResolveActiveScope`, `ScopeSwitchController`) for Tier 5 Scoped SaaS apps.
  - Upgraded `PortalInstaller` and Vuexy `sidebar`/`navbar` layout stubs to support per-portal menu configs (`config/{portal}-menu.php`) and portal brand titles via Blade `@section` overrides.
  - Added an optional `invitations` module (`Invitation`, `UserInvitationNotification`, `CreateInvitationAction`, `AcceptInvitationAction`, `InvitationController`, `InvitationAcceptController`) supporting standard, multi-group, and scoped role assignments.
- **Rationale:** Keeps Multi-Portal apps (Hospital, School, Job Portal) free of polymorphic tenant-scoping complexity while giving Scoped SaaS / Multi-Branch apps a complete session/prefix workspace switcher and team invitation workflow out of the box.

## ADR-009: Phase 3 — Sanctum API Layer, Auth Hardening & User Lifecycle Operations
- **Date:** 2026-12-18
- **Status:** Accepted
- **Decision:**
  - Added `ApiAuthInstaller` and `stubs/api/` (`ApiResponse`, `ApiLoginRequest`, `ApiRegisterRequest`, `Api\V1\AuthController`, `routes/api.php` mounted at `/api/v1`) supporting Sanctum token issuance mapped from RBAC permissions, registration mode enforcement (`disabled`, `open`, `approval`, `invite-only`), and JSON-aware `EnsureUserIsActive` 403 responses.
  - Hardened Fortify stubs (`User`, `fortify.php`, `FortifyServiceProvider`, `CreateNewUser`) to support `login_field` (`email`, `phone`, `both`), optional Email Verification (`MustVerifyEmail`), optional Two-Factor Auth (`TwoFactorAuthenticatable`), `auth_layout` (`basic`, `cover`), and approval-pending signups (`status: pending`).
  - Added User Lifecycle Operations (`SuspendUserAction` revoking active DB sessions & Sanctum tokens with `suspended_at` + `suspension_reason`, `ImpersonationController` with activity audit logging + global Vuexy impersonation banner and 1-click exit).
- **Rationale:** Completes Tier 6 (`API-First + Admin`) and equips every preset with production-grade security, account lifecycle controls, and cross-channel authentication without adding runtime package dependencies.

## ADR-010: Phase 4 — `kit:make-crud`, Media Library, Customer `/account`, Announcement Bar, Activity Purge & `kit:upgrade`
- **Date:** 2026-12-18
- **Status:** Accepted
- **Decision:**
  - Added `CrudGenerator` + `kit:make-crud <Model>` generating Migration, Model (optional `SoftDeletes` & `BelongsToScope`), Store/Update FormRequests, `final readonly SaveAction`, `ServerSideDatatable` Controller, Vuexy `index`/`form` Blade views, routes, menu, permissions, and a Pest Feature Test.
  - Added `media` module (`MediaModuleInstaller`, `Media`, `UploadMediaAction`, `MediaController`) and `account` module (`AccountModuleInstaller`, `AccountController`, `/account` self-service UI).
  - Added `MassPrunable` + `kit:activity-purge` command to `activity-log` and a settings-driven Global Announcement Banner in `app.blade.php.stub`.
  - Added `kit:upgrade` command enabling safe progression from simpler presets/capabilities to RBAC, Portals, or Sanctum API.
- **Rationale:** Eliminates repetitive CRUD/media/account boilerplate while keeping 100% pure `--dev` code ownership and offering a clean upgrade path as client applications grow.

## ADR-011: Phase 5 — Enterprise Engineering Standards (`Standard` vs `Strict` Quality Profile)
- **Date:** 2026-12-18
- **Status:** Accepted
- **Decision:**
  - Added `EngineeringInstaller` publishing `KitAppServiceProvider` (`Model::shouldBeStrict`, `Date::use(CarbonImmutable::class)`, `DB::prohibitDestructiveCommands`), PHP 8.3 Backed Enums (`UserStatus`, `ContactStatus`, `InvitationStatus`, `RegistrationMode`), `pint.json`, capability-aware `AGENTS.md`, and Pest Feature Tests (`tests/Feature/Kit/AuthTest.php`, `UserManagementTest.php`, plus conditional `RbacTest.php` and `ApiAuthTest.php`) for every installed project.
  - Balanced quality tooling into two profiles: `standard` (Better Defaults + Pint + Generated Tests + `AGENTS.md`) by default, and `strict` (`--quality=strict` or `php artisan kit:add quality`) adding `phpstan.neon`, `rector.php`, `.github/workflows/ci.yml`, and Composer quality scripts (`lint`, `test:lint`, `test:types`).
- **Rationale:** Gives every scaffolded app production-safe Laravel defaults and verified baseline tests out of the box while letting teams opt into strict PHPStan/Rector/CI enforcement without slowing down rapid MVP delivery.

## ADR-012: Phase 6 — Package PHPStan Level 8, GitHub Actions CI & v2.0 Completion
- **Date:** 2026-12-18
- **Status:** Accepted
- **Decision:**
  - Added `phpstan/phpstan` (`--dev`), `phpstan.neon` (`level: 8` on `src/`), and `.github/workflows/ci.yml` (PHP 8.3 & 8.4 matrix running `composer validate --strict`, `composer lint`, `composer analyse`, and `composer test`).
  - Updated `scripts/sandbox.sh` to default to `tier-5`, require `laravel/sanctum` during `init`, and include v2.0 modules (`invitations`, `media`).
  - Updated `README.md` and `docs/ARCHITECTURE.md` to document the complete v2.0 Capability Matrix, 6 presets + `custom` mode, all CLI commands (`kit:install`, `kit:add`, `kit:portal`, `kit:make-crud`, `kit:upgrade`, `kit:sync`), and engineering standards.
- **Rationale:** Locks in strict type safety across the package itself and ensures every release is automatically verified across supported PHP versions.
