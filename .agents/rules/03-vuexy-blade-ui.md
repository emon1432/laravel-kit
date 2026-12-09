---
description: UI conventions for Vuexy Admin Template mastering, Blade layouts, sidebar menu config, and notifications.
---

# Vuexy & Blade UI Rules

## 1. Asset & Layout Structure
- Curated Vuexy assets live in `assets/vuexy/` and publish to `public/admin/` in target apps.
- Never copy bloated demo pages or unused documentation files from the raw Vuexy archive.
- Admin Blade layout hierarchy in target apps:
  - `resources/views/admin/layouts/app.blade.php`
  - `resources/views/admin/layouts/includes/head.blade.php`
  - `resources/views/admin/layouts/includes/navbar.blade.php`
  - `resources/views/admin/layouts/includes/sidebar.blade.php`
  - `resources/views/admin/layouts/includes/footer.blade.php`
  - `resources/views/admin/layouts/includes/scripts.blade.php`
  - `resources/views/admin/auth/` (`layout`, `login`, `forgot-password`, `reset-password`)
  - `resources/views/admin/pages/` (dashboard & module views)

## 2. Config-Driven Sidebar Menu
- Render the admin sidebar dynamically from `config/admin-menu.php`.
- Each menu item defines `title`, `icon`, `route`, `active_pattern`, optional `permission` (checked via `@can` when RBAC is enabled; ignored in Tier 1), and optional `children`.
- Keep menu markup strictly compatible with Vuexy vertical-menu Bootstrap 5 classes (`menu-item`, `menu-link`, `menu-sub`, `active`, `open`).

## 3. Notifications & Forms
- Toast notifications: wire `appslabke/lara-izitoast` (`iziToast.css` in `head.blade.php`, `iziToast.js` + `@include('vendor.lara-izitoast.toast')` in `scripts.blade.php`).
- Destructive actions (delete): use SweetAlert2 confirmation modal with a clean delegated JS handler + `@csrf` + `@method('DELETE')`.
- Strictly escape output with `{{ }}`; never use unpurified `{!! !!}`.
