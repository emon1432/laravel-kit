# `emon1432/laravel-kit` — Architecture & Implementation Blueprint

> **Package:** `emon1432/laravel-kit`
> **Version:** `v2.0` *(Capability-Driven Core)*
> **Repository:** `https://github.com/emon1432/laravel-kit`
> **Mode:** Pure Scaffolding (`--dev` Composer Package — zero runtime lock-in in generated apps)
> **Target Stack:** PHP 8.3+, Laravel 12/13+, Laravel Fortify, Laravel Sanctum (optional API), Blade + Vuexy (Bootstrap 5 + Vanilla JS/jQuery), `appslabke/lara-izitoast`

---

## 0. v2.0 Architecture Summary (Capability-Driven Evolution)

v2.0 evolves the original 4 hardcoded tiers into an immutable **`KitBlueprint` Capability Matrix** stored in `config/kit.php` (`KitManifest`), while maintaining 100% backward compatibility with v1.0 manifests:

- **6 Curated Presets + `custom` Mode:**
  - `tier-1`: Simple Website + Admin Panel (`rbac: none`, `registration: disabled`)
  - `tier-2`: Website + Customer + RBAC Admin (`rbac: standard`, `registration: open`, `user_type`)
  - `tier-3`: Internal App + RBAC (`rbac: standard`, `registration: disabled`)
  - `tier-4`: Multi-Portal / Multi-Group (`rbac: multi-group` via `HasGroupRoles`, per-portal `config/{portal}-menu.php`, no polymorphic scoping)
  - `tier-5`: Multi-Tenant / Scoped SaaS (`rbac: scoped` via `HasScopedRoles`, `BelongsToScope`, `ScopeContext` Workspace Switcher, `ResolveActiveScope`)
  - `tier-6`: API-First + Admin Panel (`channels: ['web', 'api']`, Sanctum `/api/v1/auth/*` + RBAC-mapped token abilities)
- **Auth Hardening & User Lifecycle Ops:** Login via `email` / `phone` / `both`, `basic` or `cover` auth layout, `open` / `approval` (`status: pending`) / `invite-only` / `disabled` registration, optional Email Verification & 2FA, User Suspension (revokes active DB sessions & Sanctum tokens), and User Impersonation (persistent banner + `ActivityLog` audit).
- **Productivity Generators & Modules:** `kit:make-crud`, `kit:upgrade`, `invitations`, `media`, `account` (`/account`), Global Announcement Banner, and `MassPrunable` + `kit:activity-purge`.
- **Enterprise Engineering Standards (`EngineeringInstaller`):** `KitAppServiceProvider` (`Model::shouldBeStrict`, `Date::use(CarbonImmutable::class)`, `DB::prohibitDestructiveCommands`), PHP 8.3 Backed Enums (`App\Enums\*`), Generated Pest Tests (`tests/Feature/Kit/*`), `Standard` vs `Strict` Quality/CI Pack (`pint.json`, `phpstan.neon`, `rector.php`, `.github/workflows/ci.yml`), and target-app `AGENTS.md`.

---

## 1. Core Vision & Workflow

নতুন যেকোনো Laravel প্রজেক্ট শুরু করার পর শুধু একবার প্যাকেজটি ইনস্টল করে ইন্টারঅ্যাক্টিভ কমান্ড চালালেই প্রজেক্টের ধরন অনুযায়ী Vuexy Admin Panel, Authentication, RBAC/Scoping, এবং প্রয়োজনীয় কমন মডিউল রেডি হয়ে যাবে।

### দৈনন্দিন ব্যবহারের ফ্লো (Developer Workflow)
```bash
# ১. নতুন ফ্রেশ Laravel প্রজেক্ট তৈরি
laravel new my-project
cd my-project

# ২. লোকাল পাথ অথবা GitHub থেকে প্যাকেজ যুক্ত করা (--dev)
composer require emon1432/laravel-kit --dev

# ৩. ইন্টারঅ্যাক্টিভ সেটআপ উইজার্ড রান করা
php artisan kit:install

# ৪. (ভবিষ্যতে যেকোনো সময়) আলাদা মডিউল অ্যাড করা
php artisan kit:add contact-us
php artisan kit:add activity-log

# ৫. (টিয়ার ৪ প্রজেক্টে) নতুন পোর্টাল জেনারেট করা
php artisan kit:portal seller
```

> **কেন `--dev` Pure Scaffolding?**
> সব ফাইল (মডেল, কন্ট্রোলার, মাইগ্রেশন, ব্লেড ভিউ, Vuexy অ্যাসেট) সরাসরি ক্লায়েন্টের প্রজেক্টে জেনারেট হবে। ফলে প্রোডাকশনে প্রাইভেট প্যাকেজের কোনো ডিপেন্ডেন্সি থাকবে না এবং যেকোনো কোড নিজের মতো কাস্টমাইজ করা যাবে।

---

## 2. Package Directory Structure

```text
laravel-kit/
├── composer.json
├── README.md
├── docs/
│   └── ARCHITECTURE.md
├── assets/
│   └── vuexy/                      # Curated clean Vuexy assets (copied to public/admin/)
│       ├── css/
│       ├── img/
│       ├── js/
│       ├── svg/
│       └── vendor/
├── src/
│   ├── LaravelKitServiceProvider.php
│   ├── Console/
│   │   └── Commands/
│   │       ├── InstallCommand.php       # php artisan kit:install
│   │       ├── AddModuleCommand.php     # php artisan kit:add [module]
│   │       └── MakePortalCommand.php    # php artisan kit:portal <name>
│   ├── Installers/
│   │   ├── VuexyInstaller.php
│   │   ├── FortifyInstaller.php
│   │   ├── RbacInstaller.php
│   │   ├── ProfileModuleInstaller.php
│   │   ├── UserModuleInstaller.php
│   │   ├── RoleModuleInstaller.php
│   │   ├── SettingsModuleInstaller.php
│   │   ├── ContactModuleInstaller.php
│   │   └── ActivityLogModuleInstaller.php
│   └── Support/
│       ├── ComposerHelper.php           # Auto-require fortify & lara-izitoast
│       ├── KitManifest.php              # Reads/writes config/kit.php (stores active tier & modules)
│       ├── StubPublisher.php            # Renders {{PLACEHOLDERS}} & publishes files safely
│       ├── RouteInjector.php            # Wires bootstrap/app.php & routes/*.php cleanly
│       ├── MenuInjector.php             # Adds menu items to config/admin-menu.php
│       └── PermissionInjector.php       # Adds module permissions to config/permissions.php
├── stubs/
│   ├── config/
│   │   ├── kit.php.stub
│   │   ├── admin-menu.php.stub
│   │   └── permissions.php.stub
│   ├── vuexy/
│   │   ├── layouts/
│   │   │   ├── app.blade.php.stub
│   │   │   └── includes/
│   │   │       ├── head.blade.php.stub
│   │   │       ├── navbar.blade.php.stub
│   │   │       ├── sidebar.blade.php.stub
│   │   │       ├── footer.blade.php.stub
│   │   │       └── scripts.blade.php.stub
│   │   ├── auth/
│   │   │   ├── layout.blade.php.stub
│   │   │   ├── login.blade.php.stub
│   │   │   ├── forgot-password.blade.php.stub
│   │   │   └── reset-password.blade.php.stub
│   │   └── pages/
│   │       └── dashboard.blade.php.stub
│   ├── auth/
│   │   ├── tier-1/                      # Simple Admin (no public register, no RBAC)
│   │   ├── tier-2/                      # Website + Customer + RBAC Admin
│   │   ├── tier-3/                      # Internal App + RBAC (no public website)
│   │   └── tier-4/                      # Multi-Group + Scoped Sub-Roles
│   ├── rbac/
│   │   ├── standard/                    # Tier 2 & 3 (roles, role_user, HasRoles, EnsurePermission)
│   │   └── scoped/                      # Tier 4 (role_groups, roles, role_user, BelongsToScope, Middlewares)
│   ├── modules/
│   │   ├── profile/
│   │   ├── users/
│   │   ├── roles/
│   │   ├── settings/
│   │   ├── contact-us/
│   │   └── activity-log/
│   └── portal/                          # Dynamic portal stub for kit:portal <name>
└── tests/
    └── Feature/
```

---

## 3. Interactive CLI Flow (`Laravel Prompts`)

### A. `php artisan kit:install`
কমান্ডটি রান করলে ধাপে ধাপে নিচের প্রশ্নগুলো করবে:

1. **Select Application Tier:**
   - `tier-1`: **Simple Website + Admin Panel** *(No registration, no roles — e.g. Company Website)*
   - `tier-2`: **Website + Customer + RBAC Admin** *(Customer registers on web, Admin has Roles/Permissions — e.g. E-commerce)*
   - `tier-3`: **Internal Management App (No Public Website)** *(Login only, Admin creates users with Roles — e.g. HR, School, POS)*
   - `tier-4`: **Multi-Group / Scoped Multi-Portal System** *(Role Groups + Sub-Roles + Data Scoping — e.g. Multi-vendor, SaaS)*
2. **If `tier-4` selected — Initial Role Groups / Portals:**
   - Default checked: `admin`, `customer`
   - Optional quick-add / custom input: `seller`, `logistic`, অথবা কাস্টম নাম।
3. **Admin URL Prefix:**
   - Default: `admin` (অর্থাৎ `/admin/dashboard`, `/admin/login`)।
4. **Select Optional Modules:**
   - `[x] System Settings` *(Key-Value + Cache + `setting()` helper)*
   - `[x] Contact Us` *(Default checked for Tier 1, 2, 4; unchecked for Tier 3)*
   - `[ ] Activity Log` *(Audit trail with `LogsActivity` trait)*
5. **Default Super Admin Account (for Seeder):**
   - Name (default: `Super Admin`)
   - Email (default: `admin@example.com`)
   - Password (default: `password`)
6. **Execution Pipeline:**
   - Check & install `laravel/fortify` এবং `appslabke/lara-izitoast` (যদি না থাকে) + publish `lara-izitoast` assets।
   - Copy Vuexy assets → `public/admin/` এবং Mastered Blade layouts → `resources/views/admin/`।
   - Publish selected Tier Auth + RBAC migrations, models, traits, middlewares, seeders।
   - Publish Core Modules (`Profile`, `Users`, এবং টিয়ার ২/৩/৪ হলে `Roles`)।
   - Publish Selected Optional Modules (`Settings`, `Contact Us`, `Activity Log`)।
   - Wire `bootstrap/app.php` (routes & middleware aliases), `AppServiceProvider.php` (`Gate::before`), `config/kit.php`, `config/admin-menu.php`, `config/permissions.php`।
   - Ask: *"Run `php artisan migrate --seed` now?"* (Yes/No)।

### B. `php artisan kit:add [module]`
- `config/kit.php` পড়ে অটোমেটিক জেনে নেয় প্রজেক্টটি কোন টিয়ারে আছে (`tier-1` নাকি `tier-2/3/4`)।
- সিলেক্ট করা মডিউলের ফাইল পাবলিশ করে, `config/admin-menu.php`-এ মেনু আইটেম যোগ করে, `routes/admin.php`-এ রাউট যুক্ত করে, এবং টিয়ার ২/৩/৪ হলে `config/permissions.php`-এ পারমিশন যুক্ত করে।

### C. `php artisan kit:portal <name>` *(Tier 4)*
- উদাহরণ: `php artisan kit:portal seller`
- জেনারেট করে: `routes/seller.php`, `App\Http\Controllers\Seller\DashboardController`, `resources/views/seller/layouts/` (Vuexy-ভিত্তিক), `role_groups` সিডার এন্ট্রি, এবং `bootstrap/app.php`-এ রাউট রেজিস্ট্রেশন।

---

## 4. Custom Generic RBAC & Database Architecture

### Progressive Schema Design

#### Tier 1: Simple Admin
- কোনো RBAC টেবিল নেই।
- `users` টেবিলে অতিরিক্ত কলাম: `phone`, `avatar`, `status` (`active`/`inactive`), `softDeletes`।
- Fortify-এর `Features::registration()` বন্ধ থাকবে।

#### Tier 2 & Tier 3: Standard RBAC
- `users`: `user_type` (`admin` / `customer` — টিয়ার ২-এ; টিয়ার ৩-এ সবাই সিস্টেম ইউজার), `phone`, `avatar`, `status`, `softDeletes`।
- `roles`: `id`, `name`, `slug` (unique), `permissions` (`json`), `is_system` (`boolean`), `status`, `timestamps`, `softDeletes`।
- `role_user`: `id`, `user_id`, `role_id`, `timestamps` (unique: `user_id`, `role_id`)।

#### Tier 4: Multi-Group + Polymorphic Scoped RBAC
1. **`role_groups`**
   - `id`, `name`, `slug` (unique), `portal_prefix` (nullable), `has_sub_roles` (`boolean`, default `true`), `status`, `timestamps`, `softDeletes`
   - *উদাহরণ:* `customer` (`has_sub_roles: false`), `admin` (`portal_prefix: admin`), `seller` (`portal_prefix: seller`), `logistic` (`portal_prefix: logistic`)।
2. **`roles`**
   - `id`, `role_group_id` (FK), `name`, `slug`, `permissions` (`json`), `scope_type` (`string`, nullable), `scope_id` (`unsignedBigInteger`, nullable), `is_system` (`boolean`), `status`, `timestamps`, `softDeletes`
   - *গ্লোবাল রোল:* `scope_type = null, scope_id = null` (যেমন Admin-এর `Support Agent`, Seller-এর ডিফল্ট `Store Owner`)।
   - *স্কোপড সাব-রোল:* `scope_type = App\Models\Store, scope_id = 12` (যেমন ১২ নং স্টোরের নিজস্ব `Content Creator`)।
3. **`role_user`**
   - `id`, `user_id` (FK), `role_id` (FK), `scope_type` (`string`, nullable), `scope_id` (`unsignedBigInteger`, nullable), `timestamps`
   - Unique index: `['user_id', 'role_id', 'scope_type', 'scope_id']`।

### Runtime Authorization & Performance
- **Config-Driven Permissions (`config/permissions.php`):**
  ```php
  return [
      'users'    => ['view', 'create', 'edit', 'delete'],
      'roles'    => ['view', 'create', 'edit', 'delete'],
      'settings' => ['view', 'edit'],
      'contacts' => ['view', 'reply', 'delete'],
  ];
  ```
- **Laravel Native `Gate::before()` Integration:**
  - `Super Admin` বাইপাস এবং `$user->hasPermission($ability, $scope)` চেক।
  - ফলে Blade-এ `@can('users.create')` এবং Controller-এ `$this->authorize('users.edit')` সরাসরি কাজ করবে।
- **Caching:**
  - ইউজারের রোল ও পারমিশন ক্যাশ (`kit.user.{id}.permissions`) থাকবে; Role বা `role_user` আপডেট হলে অটোমেটিক ফ্লাশ হবে।
- **Middleware Aliases:**
  - `permission:users.view` (`EnsurePermission`)
  - `role.group:admin` (`EnsureRoleGroup` — Tier 4)
  - `scope.access` (`EnsureScopeAccess` — Tier 4)
  - `redirect.role` (`RedirectByRole`)
- **Tier 4 Data Isolation Trait (`BelongsToScope`):**
  - যেকোনো টেন্যান্ট মডেলে (যেমন `Product`, `Order`) `use BelongsToScope;` যুক্ত করলে `Product::forScope($store)->get()` দিয়ে নিশ্চিত হবে এক Seller কখনো অন্য Seller-এর ডাটা দেখতে পাবে না।

---

## 5. MVP Modules & Code Quality Standards

প্রতিটি জেনারেটেড মডিউল নিচের স্ট্যান্ডার্ড মেনে তৈরি হবে:
- `declare(strict_types=1);` এবং PSR-12
- Skinny Controllers + Dedicated `FormRequest` validation + `Action`/`Service` classes
- `$fillable` whitelisting, Eager Loading (`with(...)`), `DB::transaction(...)`
- `lara-izitoast` (`notify()->success(...)` / `notify()->error(...)`) + Vuexy SweetAlert2 delete confirmation
- Zero silent failures (সব exception লগ ও হ্যান্ডেল করা থাকবে)

### MVP Module Checklist (v1.0)
| # | Module | Tiers | Key Features |
| :- | :--- | :--- | :--- |
| 1 | **Vuexy Admin Core** | All | Mastered layouts (`app`, `head`, `navbar`, `sidebar`, `footer`, `scripts`), Auth views, Dashboard, `config/admin-menu.php`, `lara-izitoast` |
| 2 | **Auth & RBAC** | Selected Tier | Fortify setup, Tier 1/2/3/4 migrations, models, traits, middlewares, Super Admin seeder |
| 3 | **Profile & Security** | All | Update profile info, avatar upload, change password |
| 4 | **User Management** | All | Search/filter list, Create, Edit, Status toggle, Soft delete, Role assignment (Tier 2/3/4) |
| 5 | **Role & Permission** | Tier 2, 3, 4 | Grouped checkbox UI, System role protection, RoleGroup & Scope support (Tier 4) |
| 6 | **System Settings** | Optional | Key-Value `settings` table, cached `setting($key, $default)` helper, tabbed Vuexy UI (General, Contact, SEO) |
| 7 | **Contact Us** | Optional | Public form + rate-limited submission, Admin inquiry list, unread badge, detail view, status (`new`/`read`/`replied`) |
| 8 | **Activity Log** | Optional | `activity_logs` table, `LogsActivity` trait, Admin filterable log viewer |

---

## 6. Phased Implementation Roadmap

1. **Phase 1 — Package Foundation:** `composer.json`, `LaravelKitServiceProvider`, Support classes (`StubPublisher`, `KitManifest`, `RouteInjector`, `MenuInjector`, `PermissionInjector`, `ComposerHelper`), Git remote setup (`emon1432/laravel-kit`)।
2. **Phase 2 — Vuexy Asset Curation & Layout Stubs:** Vuexy প্রয়োজনীয় অ্যাসেট `assets/vuexy/`-এ গুছিয়ে নেওয়া + Mastered Blade stubs (`app`, `includes`, `auth`, `dashboard`) + `lara-izitoast` ইন্টিগ্রেশন।
3. **Phase 3 — Auth & 4-Tier RBAC Engine:** `FortifyInstaller` + `RbacInstaller` (Tier 1, 2, 3, 4 stubs, migrations, models, traits, middlewares, seeders)।
4. **Phase 4 — Core CRUD Modules:** `Profile`, `Users`, `Roles` মডিউলের Controller, FormRequest, Action, Blade views এবং Installer।
5. **Phase 5 — Optional Modules & Extra Commands:** `Settings`, `Contact Us`, `Activity Log` মডিউল + `kit:install`, `kit:add`, `kit:portal` কমান্ড সম্পূর্ণ করা।
6. **Phase 6 — End-to-End Testing & Verification:** ফ্রেশ Laravel 13 অ্যাপে প্রতিটি টিয়ার (Tier 1–4) ও `kit:add` টেস্ট করে ভেরিফাই করা এবং গিটে পুশ করা।
