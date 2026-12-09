---
description: Conventions for authoring stub files under stubs/ and ensuring clean Laravel 13 + Custom Generic RBAC output.
---

# Stub & Generated Code Conventions (`stubs/`)

## 1. File Naming & Placeholders
- Every template file inside `stubs/` ends with `.stub` (e.g., `UserController.php.stub`, `index.blade.php.stub`).
- Use uppercase double-brace placeholders: `{{ADMIN_PREFIX}}`, `{{ADMIN_NAME_PREFIX}}`, `{{PORTAL_NAME}}`, `{{PORTAL_STUDLY}}`, `{{ADMIN_EMAIL}}`, `{{ADMIN_NAME}}`, `{{ADMIN_PASSWORD}}`.
- Avoid unreplaced placeholders in generated files; `StubPublisher` must fail loudly or validate required tokens.

## 2. Generated PHP / Laravel 13 Code Quality
- Start every generated PHP file with `declare(strict_types=1);`.
- Controllers stay skinny: validate via dedicated `FormRequest` classes (`$request->validated()`), delegate multi-step logic to `app/Actions/` or `app/Services/`, and wrap multi-table mutations in `DB::transaction(...)`.
- Whitelist model attributes with `$fillable`; never use `$guarded = []`.
- Eager-load relationships (`with([...])`) to avoid N+1 queries.
- Use `notify()->success(...)` / `notify()->error(...)` (`appslabke/lara-izitoast`) for flash feedback in admin controllers.

## 3. Custom Generic RBAC Rules (4 Tiers)
- **Tier 1 (`tier-1`):** No `roles` / `role_user` / `role_groups` tables, no `config/permissions.php`, no `permission:` middleware.
- **Tier 2 (`tier-2`) & Tier 3 (`tier-3`):**
  - 2 tables: `roles` (`permissions` JSON, `is_system`) and `role_user`.
  - Config-driven permissions in `config/permissions.php`.
  - Native Laravel `Gate::before()` + cached user permission lookup (`kit.user.{id}.permissions`) flushed on role/assignment changes.
- **Tier 4 (`tier-4`):**
  - 3 tables: `role_groups`, `roles` (`role_group_id`, nullable polymorphic `scope_type`/`scope_id`), and `role_user` (nullable polymorphic `scope_type`/`scope_id`).
  - Include `BelongsToScope` trait for tenant/entity data isolation and middlewares: `EnsureRoleGroup`, `EnsurePermission`, `EnsureScopeAccess`, `RedirectByRole`.
- Always protect system roles (`is_system = true`, e.g., `super-admin`) from deletion or slug mutation.
