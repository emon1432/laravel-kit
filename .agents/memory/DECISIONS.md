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
