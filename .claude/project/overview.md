# Lumiere Premium — what this project is

**Business:** Lumiere Premium is a ladies' garment **stitching unit** in Lahore. Brands/customers send bulk orders (collections); the unit cuts, stitches, finishes, packs and delivers them, pays workers (piece-rate or salary), buys materials and bills the customers. This app runs the whole business: orders, production, deliveries, invoices, expenses, labour, capital, reports.

**Owner / user:** the business owner (not a developer) works with Claude in the VS Code extension on Windows + WSL. Explain in plain English, say what changed and what was NOT verified, and keep answers short. Other users: admins and workers (a worker may log in to see only their own ledger).

## Stack and environment
- Laravel 12 · **PHP 8.3 — always run `php8.3`** (the WSL default `php` is 7.4!) · MySQL 8 · Blade + Tailwind 4 + Alpine 3 · Vite · dompdf · maatwebsite/excel · spatie/laravel-permission · local Tesseract OCR.
- Runs in **WSL**: `cd /var/www/html/local.lumiere-app.com`. nginx vhost + php8.3-fpm → **https://local.lumiere-app.com** (mkcert certificate; `/etc/hosts` entry in WSL and the Windows hosts file).
- **Databases:** `lumiere` = the owner's REAL production data (see `database-safety.md`). `lumiere_test` = disposable, used by the automated tests and by browser checks.
- Repo: GitHub `wajahatbashir/laravel-stitching-unit-app`, branch `main`. Frontend build output (`public/build`) is gitignored → `npm run build` after any markup/CSS/JS change.
- Languages: English + Urdu (`lang/ur.json`, RTL via logical Tailwind classes). Currency base PKR (multi-currency with a rate snapshot). Time zone `Asia/Karachi`.
- Scheduler (cron `* * * * * php8.3 artisan schedule:run`): nightly backup 02:00, daily due-order / vendor-bill alerts.

## Where things are
- `PROJECT_NOTES.md` — the living changelog and decision log (every round, newest at the bottom of the changelog). **Read the last entries first.**
- `config/help.php` — in-app Help (`/help`), one entry per module, filtered by permission.
- `docs/USER_GUIDE.md`, `docs/ADMIN_GUIDE.md`, `docs/DEVELOPER.md`, `README.md` — written guides.
- `app/Support/Finance.php` — ALL money maths. `app/Http/Controllers/CrudController.php` — the generic list/form engine.
- `tests/` — `php8.3 artisan test` (225 tests, ~5–7 min).
