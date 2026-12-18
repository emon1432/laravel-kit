# `emon1432/laravel-kit`

Interactive `--dev` Laravel scaffolding package (PHP 8.3+, Laravel 12/13+) for **Vuexy Admin Panel**, **6-Tier Capability-Driven Auth/RBAC/Scoping**, **Sanctum API**, **CRUD Generator**, and **Enterprise Engineering Standards**.

> **Pure `--dev` Scaffolding:** All generated controllers, models, migrations, Blade views, Enums, tests, and Vuexy assets live directly inside your Laravel application with **zero runtime dependency** on `emon1432/laravel-kit`.

---

## Architecture Presets & Capability Matrix

Choose one of 6 curated presets or `custom` mode, and optionally override any capability axis (`rbac`, `registration`, `channels`, `auth_features`, `portals`, `scoping`, `quality_profile`):

| Preset | Best For | RBAC Mode | Registration | Channels |
| :--- | :--- | :--- | :--- | :--- |
| **`tier-1`** | Simple Website + Admin Panel | `none` | `disabled` | `web` |
| **`tier-2`** | E-commerce, Booking, LMS | `standard` (`roles`, `role_user`) | `open` | `web` |
| **`tier-3`** | Internal App (HR, POS, News) | `standard` | `disabled` | `web` |
| **`tier-4`** | Multi-Portal (Hospital, School, Job Portal) | `multi-group` (`HasGroupRoles`, no scoping) | `open` | `web` |
| **`tier-5`** | Multi-Vendor / Multi-Branch ERP / Scoped SaaS | `scoped` (`HasScopedRoles`, `BelongsToScope`, `ScopeContext`) | `open` / `disabled` / `invite-only` | `web` *(+ `api`)* |
| **`tier-6`** | Mobile / SPA API-First + Admin Panel | `standard` | `open` | `web` + `api` (Sanctum) |
| **`custom`** | Tailored Architecture | Any | `disabled` / `open` / `approval` / `invite-only` | `web` / `api` |

---

## Installation

### Option 1: From GitHub Repository (Recommended for Teams)
```bash
composer config repositories.laravel-kit vcs https://github.com/emon1432/laravel-kit.git
composer require emon1432/laravel-kit:dev-main --dev
```

### Option 2: From Local Path (Instant Local Development)
```bash
composer config repositories.laravel-kit path "/path/to/laravel-kit"
composer require emon1432/laravel-kit:@dev --dev
```

---

## CLI Commands

### 1. Full Interactive Setup (`kit:install`)
```bash
php artisan kit:install
```
Non-interactive example (Tier 5 Scoped SaaS + Strict Quality Pack):
```bash
php artisan kit:install \
  --tier=tier-5 \
  --rbac=scoped \
  --registration=disabled \
  --channels=web,api \
  --quality=strict \
  --prefix=admin \
  --portals=admin,branch \
  --modules=settings,activity-log,invitations,media \
  --admin-name="Super Admin" \
  --admin-email="admin@example.com" \
  --admin-password="password" \
  --no-interaction
```

Available auth hardening flags: `--login-field=email|phone|both`, `--auth-layout=basic|cover`, `--email-verification`, `--two-factor`.

### 2. Add Modules & Capabilities On-Demand (`kit:add`)
Reads `config/kit.php` (`KitBlueprint`) automatically:
```bash
php artisan kit:add settings       # Key-Value Settings + setting() helper
php artisan kit:add contact-us     # Public form + Admin inquiry inbox
php artisan kit:add activity-log   # Audit trail + MassPrunable + kit:activity-purge
php artisan kit:add trash          # Cross-DB soft-delete restore & force-delete
php artisan kit:add invitations    # Email invite links + scoped/role assignment
php artisan kit:add media          # Media Library upload & DataTable manager
php artisan kit:add account        # Customer /account self-service profile & password
php artisan kit:add api-auth       # Sanctum /api/v1/auth/* endpoints + HasApiTokens
php artisan kit:add quality        # Strict Quality & CI Pack (PHPStan, Rector, CI)
```

### 3. Generate a Full Vuexy CRUD Module (`kit:make-crud`)
```bash
php artisan kit:make-crud Product --fields="name:string,price:decimal,is_active:boolean,status:enum,description:text" --soft-deletes --scoped
```
Generates Migration, Model, Store/Update FormRequests, `final readonly SaveAction`, `ServerSideDatatable` Controller, Vuexy `index`/`form` Blade views, Routes, Menu item, Permissions, and a Pest Feature Test.

### 4. Scaffold a New Role-Group Portal (`kit:portal`) *(Tier 4, Tier 5 & Custom)*
```bash
php artisan kit:portal doctor
```
Generates `routes/doctor.php`, `config/doctor-menu.php`, `App\Http\Controllers\Doctor\DashboardController`, `resources/views/doctor/pages/dashboard.blade.php`, and registers `role.group:doctor` in `bootstrap/app.php`.

### 5. Upgrade Preset or Capabilities (`kit:upgrade`)
```bash
php artisan kit:upgrade --tier=tier-2 --channels=web,api
```

### 6. Live Sync Stubs & Assets (`kit:sync`)
```bash
php artisan kit:sync                          # One-shot full stub sync
php artisan kit:sync --views-only             # Fastest sync for Blade/UI tweaks
php artisan kit:sync --watch --symlink-assets # Live auto-sync on save + symlinked assets
```

---

## Enterprise Engineering Standards (Generated in Target Apps)
- **Better Defaults (`App\Providers\KitAppServiceProvider`):** Enforces `Model::shouldBeStrict(! app()->isProduction())`, `Date::use(CarbonImmutable::class)`, and `DB::prohibitDestructiveCommands(app()->isProduction())`.
- **PHP 8.3 Backed Enums (`App\Enums\`):** `UserStatus`, `ContactStatus`, `InvitationStatus`, `RegistrationMode`.
- **User Lifecycle Operations:** Account Suspension (`suspended_at`, `suspension_reason` + automatic DB session & Sanctum token revocation) and User Impersonation with persistent Vuexy banner & audit log.
- **Generated Pest Feature Tests (`tests/Feature/Kit/`):** `AuthTest`, `UserManagementTest`, plus conditional `RbacTest` and `ApiAuthTest`.
- **Quality Profiles (`standard` vs `strict`):** Default `standard` ships `pint.json` + Better Defaults; `strict` adds `phpstan.neon`, `rector.php`, `.github/workflows/ci.yml`, and `lint` / `test:lint` / `test:types` Composer scripts.
- **Auto-Generated `AGENTS.md`:** Summarizes the target app's active blueprint, RBAC rules, and Vuexy CRUD conventions.

---

## Local Sandbox & Instant UI Preview (Zero Git Push)

```bash
composer sandbox:init                 # One-time setup: creates ../laravel-kit-sandbox (symlinked + SQLite)
composer sandbox:dev                  # Starts http://127.0.0.1:8000 + live stub watcher together
bash scripts/sandbox.sh reset tier-5  # Reset sandbox & reinstall any tier (tier-1..tier-6) in ~2s
composer sandbox:sync                 # One-shot sync into sandbox
```

- **Login URL:** `http://127.0.0.1:8000/admin/login` (`admin@example.com` / `password`)

---

## Package Development & QA

```bash
composer test    # Run Pest + Orchestra Testbench suite
composer analyse # Run PHPStan (Level 8) on src/
composer lint    # Check formatting with Laravel Pint (--test)
composer format  # Fix formatting with Laravel Pint
```
