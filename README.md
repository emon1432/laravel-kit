# emon1432/laravel-kit

Interactive `--dev` Laravel scaffolding package for **Vuexy Admin Panel**, **4-Tier Authentication & Custom Generic RBAC/Scoping**, and **reusable CRUD modules**.

## Features
- **Pure `--dev` Scaffolding:** Generated projects have zero runtime dependency on `emon1432/laravel-kit`.
- **4 Progressive Auth & RBAC Tiers:**
  - `tier-1`: Simple Website + Admin Panel (no registration, no RBAC tables).
  - `tier-2`: Website + Customer + RBAC Admin (`roles`, `role_user`, `config/permissions.php`).
  - `tier-3`: Internal Management App + RBAC (no public website, login-first).
  - `tier-4`: Multi-Group + Polymorphic Scoped Sub-Roles (`role_groups`, `roles`, `role_user`, `BelongsToScope`).
- **Vuexy Admin Mastering:** Pure Blade + Bootstrap 5 + Vanilla JS/jQuery + `appslabke/lara-izitoast`.
- **Reusable Modules:** Profile, Users CRUD, Roles CRUD, System Settings, Contact Us, Activity Log.

## Installation (Local Path or GitHub)

```bash
composer require emon1432/laravel-kit --dev
php artisan kit:install
```

## Commands
- `php artisan kit:install` — Interactive full project setup wizard.
- `php artisan kit:add [module]` — Add optional modules on-demand (`settings`, `contact-us`, `activity-log`).
- `php artisan kit:portal <name>` — Scaffold a new Tier 4 portal (e.g. `seller`, `logistic`).
