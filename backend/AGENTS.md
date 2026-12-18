# OJT Duty Hours Tracker

Monorepo-style split: an API-only Laravel application in `backend/` and a standalone Vue 3 SPA in
`frontend/`, talking over HTTP. See the root `AGENTS.md` (and `../AGENTS.md` from here) for layout,
commands, and conventions.

This Laravel app does not serve HTML pages. Blade is used only for the DomPDF report template
(`resources/views/reports/attendance_pdf.blade.php`). The API lives under `/api/*` in
`routes/web.php` so it keeps session + CSRF middleware.

## Laravel Boost guidelines

`CLAUDE.md` in this directory contains the Laravel Boost coding guidelines and is auto-loaded for
agents. The old Boost bootstrap instructions that used to live here were stale (they described the
pre-split root application); they were intentionally replaced. If Boost is re-installed and
regenerates this file, point it back at `CLAUDE.md`.

Key local overrides to the generic Boost guidelines:

- Frontend lives in `../frontend` (own `package.json`, `vite.config.js`, `src/`). There is no
  `package.json` or Vite config in `backend/`; do not run `npm` here.
- Tests are PHPUnit classes (not Pest): `php artisan test` and `vendor/bin/pint` from `backend/`.
- No business calculations in the frontend; the server is authoritative for all minutes.
