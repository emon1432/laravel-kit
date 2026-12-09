---
description: Architecture and coding rules for the emon1432/laravel-kit Composer package source code (src/ and tests/).
---

# Package Architecture Rules (`src/` & `tests/`)

## 1. Namespace & Structure
- Root PSR-4 namespace: `Emon1432\LaravelKit\` mapped to `src/`.
- Tests PSR-4 namespace: `Emon1432\LaravelKit\Tests\` mapped to `tests/`.
- Keep `LaravelKitServiceProvider` minimal: only register console commands when `$this->app->runningInConsole()`.

## 2. Single-Responsibility Installers
- Every installable concern has its own dedicated class under `src/Installers/` (e.g., `VuexyInstaller`, `FortifyInstaller`, `RbacInstaller`, `UserModuleInstaller`, `SettingsModuleInstaller`, `ContactModuleInstaller`, `ActivityLogModuleInstaller`).
- Commands (`InstallCommand`, `AddModuleCommand`, `MakePortalCommand`) handle only CLI prompts (`Laravel\Prompts\*`), orchestration, and status output — never raw file manipulation.

## 3. Idempotent & Safe File Operations (`src/Support/`)
- Use `StubPublisher` for all stub-to-target copies with placeholder replacement.
- Use `KitManifest` (`config/kit.php` in target app) to record the installed tier, admin prefix, and active modules so `kit:add` and `kit:portal` behave accurately.
- Route, menu, and permission injectors (`RouteInjector`, `MenuInjector`, `PermissionInjector`) must be **idempotent** — running them twice must never duplicate entries.
- Never silently swallow filesystem or process exceptions; log or surface clear error messages to the console.

## 4. Testing Standards
- Test every installer, injector, and CLI command using `orchestra/testbench` + `pestphp/pest`.
- Verify all 4 tiers (`tier-1`, `tier-2`, `tier-3`, `tier-4`) produce syntactically valid PHP files and register routes/middleware/menus cleanly.
