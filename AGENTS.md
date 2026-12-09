# `emon1432/laravel-kit` — Agent Project Guide

This repository is **`emon1432/laravel-kit`**, a standalone `--dev` Laravel Composer scaffolding package (PHP 8.3+, Laravel 12/13+) that interactively scaffolds Vuexy-mastered Admin Panels, 4-Tier Authentication & Custom Generic RBAC/Scoping, and reusable CRUD modules into fresh or existing Laravel applications.

## Key References
- **Full Blueprint:** `docs/ARCHITECTURE.md`
- **Decision Log:** `.agents/memory/DECISIONS.md`
- **Progress Tracker:** `.agents/memory/HANDOVER.md`

## Core Rules (Always Enforce)
1. **Pure `--dev` Scaffolding:** Generated files in the target Laravel app must have **zero runtime dependency** on `emon1432/laravel-kit`.
2. **Standalone Library Repo:** Do NOT install a full Laravel application in this repository. Use Illuminate components, `laravel/prompts`, and `orchestra/testbench` + `pestphp/pest` for testing.
3. **Laravel 13 + PHP 8.3+ Standards:** Use `declare(strict_types=1);`, typed properties/returns, skinny controllers, Form Requests, Actions/Services, `$fillable` whitelisting, `DB::transaction(...)`, and zero silent failures.
4. **UI Stack Lock:** Pure Blade + Vuexy (Bootstrap 5 + Vanilla JS/jQuery) + `appslabke/lara-izitoast`. Do NOT introduce Livewire, Flux, Tailwind, or Inertia into generated admin stubs unless explicitly requested.
5. **Progressive RBAC:** Never generate unnecessary RBAC tables or middleware for Tier 1; keep Tier 2/3 lightweight (2 tables); reserve `role_groups` + polymorphic scoping for Tier 4.
6. **Memory Hygiene:** Whenever an architectural decision is made or a build phase completes, update `.agents/memory/DECISIONS.md` and `.agents/memory/HANDOVER.md`.
