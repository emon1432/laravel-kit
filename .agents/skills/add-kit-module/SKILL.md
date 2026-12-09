---
name: add-kit-module
description: Step-by-step guide to creating and registering a new installable module in emon1432/laravel-kit (stubs, installer, menu/permission/route injection, and tests).
---

# Adding a New Module to `emon1432/laravel-kit`

Follow this procedure whenever adding a new optional or core module (e.g., `contact-us`, `activity-log`, `media-manager`, `cms-pages`).

## Step 1: Create Stubs (`stubs/modules/<module-slug>/`)
Organize stubs to mirror a Laravel application:
- `migrations/` — Timestamp-prefixed or numbered migration `.stub` files.
- `Models/` — Eloquent models (`declare(strict_types=1);`, `$fillable`, casts, relationships).
- `Http/Controllers/Admin/` — Skinny controllers using FormRequests, Actions, and `notify()->success(...)`.
- `Http/Requests/Admin/` — Dedicated validation classes.
- `Actions/` — Single-purpose business logic classes (wrap multi-table writes in `DB::transaction`).
- `views/admin/pages/<module-slug>/` — Vuexy Bootstrap 5 Blade views (`index`, `create`, `edit`, `show`).
- `routes/admin.php.stub` — Route definitions for the module (with conditional permission middleware support for Tier 1 vs Tier 2–4).

## Step 2: Create the Module Installer (`src/Installers/<Studly>ModuleInstaller.php`)
- Accept `KitManifest` (or config array with `tier`, `admin_prefix`, etc.).
- Use `StubPublisher` to publish all stub files with placeholder replacements.
- Use `MenuInjector` to register sidebar items in `config/admin-menu.php` (idempotently).
- If `tier !== 'tier-1'`, use `PermissionInjector` to register module permissions in `config/permissions.php` (idempotently).
- Use `RouteInjector` to append module routes to `routes/admin.php` (and `routes/web.php` if the module has public routes).
- Record the module in `config/kit.php` via `KitManifest`.

## Step 3: Register in CLI Commands
- Register the module in `InstallCommand` (optional multiselect) and `AddModuleCommand` (`php artisan kit:add <module-slug>`).

## Step 4: Verify with Tests
- Add a Pest/Testbench feature test under `tests/Feature/Modules/<Studly>ModuleTest.php` verifying:
  - Installation in `tier-1` (no permission middleware/config errors).
  - Installation in `tier-2`/`tier-4` (permissions, menu, and routes registered).
  - Idempotency (running the installer twice does not duplicate routes or menu entries).
