# `emon1432/laravel-kit`

Interactive `--dev` Laravel scaffolding package (PHP 8.3+, Laravel 12/13+) for **Vuexy Admin Panel**, **4-Tier Authentication & Custom Generic RBAC/Scoping**, and **reusable CRUD modules**.

> **Pure `--dev` Scaffolding:** All generated controllers, models, migrations, Blade views, and Vuexy assets live directly inside your Laravel application with **zero runtime dependency** on `emon1432/laravel-kit`.

---

## Architecture Tiers

| Tier | Best For | Auth & RBAC Included |
| :--- | :--- | :--- |
| **`tier-1`** | Simple Website + Admin Panel | Fortify login (no public registration), zero RBAC tables/middleware |
| **`tier-2`** | E-commerce / Website + Customer + Admin | Public customer registration, `EnsureUserIsAdmin`, Standard 2-table RBAC (`roles`, `role_user`) |
| **`tier-3`** | Internal Management App (HR, POS, School) | Login-only (no public registration), Standard 2-table RBAC |
| **`tier-4`** | Multi-Vendor / Multi-Portal SaaS | `role_groups`, polymorphic scoped `roles` & `role_user`, `BelongsToScope`, dynamic portals (`kit:portal`) |

---

## Installation

### Option 1: From GitHub Repository (Recommended for Teams / Multiple Machines)
Add the VCS repository to your target Laravel project's `composer.json`:

```bash
composer config repositories.laravel-kit vcs https://github.com/emon1432/laravel-kit.git
composer require emon1432/laravel-kit:dev-main --dev
```

### Option 2: From Local Path (Instant Local Development)
```bash
composer config repositories.laravel-kit path "D:/emonideas/projects/laravel-boilerplate"
composer require emon1432/laravel-kit:@dev --dev
```

---

## Commands

### 1. Full Interactive Setup (`kit:install`)
```bash
php artisan kit:install
```
Non-interactive example:
```bash
php artisan kit:install \
  --tier=tier-4 \
  --prefix=admin \
  --portals=admin,customer,seller \
  --modules=settings,contact-us,activity-log \
  --admin-name="Super Admin" \
  --admin-email="admin@example.com" \
  --admin-password="password" \
  --no-interaction
```

Post-install steps in your Laravel app:
```bash
php artisan vendor:publish --provider="LaraIzitoast\LaraIzitoastServiceProvider" --force
php artisan storage:link
php artisan migrate
php artisan db:seed --class=Database\\Seeders\\KitDatabaseSeeder
```

### 2. Add Optional Modules On-Demand (`kit:add`)
Automatically detects your project's installed tier from `config/kit.php`:
```bash
php artisan kit:add settings
php artisan kit:add contact-us
php artisan kit:add activity-log
```

### 3. Scaffold a New Tier 4 Portal (`kit:portal`)
```bash
php artisan kit:portal logistic
```
Generates `routes/logistic.php`, `App\Http\Controllers\Logistic\DashboardController`, `resources/views/logistic/pages/dashboard.blade.php`, and wires `bootstrap/app.php` with `role.group:logistic`.

### 4. Live Sync Stubs & Assets During Development (`kit:sync`)
Re-syncs package `stubs/` and `assets/vuexy/` into an initialized Laravel app (reads `config/kit.php` automatically):
```bash
php artisan kit:sync                        # One-shot full stub sync
php artisan kit:sync --views-only           # Fastest sync for Blade/UI tweaks
php artisan kit:sync --watch --symlink-assets # Live auto-sync on save + symlinked Vuexy assets
```

---

## Included Modules (v1.0)
- **Vuexy Admin Core:** Mastered Bootstrap 5 layouts (`app`, `head`, `sidebar`, `navbar`, `footer`, `scripts`), Auth views, `config/admin-menu.php`, `appslabke/lara-izitoast`, SweetAlert2 delete confirmation.
- **Profile & Security:** Profile details, avatar upload, password update.
- **Users CRUD:** Search/filter, status toggle, soft delete, tier-aware `user_type` & role assignment.
- **Roles & Permissions CRUD (Tier 2–4):** Config-driven `config/permissions.php`, grouped permission checkbox matrix, system role protection, `Gate::before()` + caching.
- **System Settings (`settings`):** Key-Value `settings` table, cached `setting('site_name', 'Default')` helper, tabbed Vuexy UI.
- **Contact Us (`contact-us`):** Rate-limited public submission (`POST /contact`) + Admin inquiry inbox.
- **Activity Log (`activity-log`):** `activity_logs` table, `LogsActivity` model trait, Admin audit trail viewer.

---

## Local Sandbox & Instant UI Preview (Zero Git Push)

Develop and preview UI/stub changes locally without pushing to Git or creating new projects:

```bash
composer sandbox:init                 # One-time setup: creates ../laravel-kit-sandbox (symlinked + SQLite)
composer sandbox:dev                  # Starts http://127.0.0.1:8000 + live stub watcher together
bash scripts/sandbox.sh reset tier-2  # Reset sandbox & reinstall any tier (tier-1..tier-4) in ~2s
composer sandbox:sync                 # One-shot sync into sandbox
```

- **Login URL:** `http://127.0.0.1:8000/admin/login` (`admin@example.com` / `password`)
- Static assets (`public/admin`) are symlinked directly to `assets/vuexy/` for instant CSS/JS edits.

---

## Package Development & Testing

```bash
composer test    # Run Pest + Orchestra Testbench suite
composer format  # Format code with Laravel Pint
```
