# Architecture and conventions

## Patterns
- **CrudController** drives ~25 modules: a controller declares `fields()`, `columns()`, `filters()` and hooks (`prepare`, `saved`, `beforeDelete`, `formData`, `exportTotals`). Routes come from one `$resources` array in `routes/web.php`. Extra form UI: `resources/views/<route>/_extra.blade.php`, `_top.blade.php`; custom field types: `view`, `checks`, `file`, `files`.
- **Permissions** `module.action` listed once in `App\Support\Perms`; Super Admin bypasses; users without `data.all` see only rows they created (`Tracked` + `$ownScoped`). Every action calls `authorizeAction`.
- **Money:** all maths in `Support\Finance` (cash/bank, P&L, balance sheet, receivables, payables). `amount × exchange_rate → base_amount` (PKR). Identity: the balance sheet's "earnings retained" ties to the all-time P&L (`balanceSheet()['recon']['difference']` must be 0).
- **Numbers:** orders `CODE-0001` per customer (`customers.order_code`, `Order::nextNumber($customerId)`); invoices, challans, vouchers have their own sequences.
- **Links:** an invoice can bill several orders (`invoice_orders`; `invoices.order_id` only when exactly one); an expense can be split over orders (`expense_orders`; `order_id` null when 2+); an order has price lines (`order_items`; `orders.qty/amount` = sums, `rate` = average); a category can have several types (`expense_categories.types`).
- **Offline:** service worker + IndexedDB outbox; every submit has a `uuid` so replays are ignored; creates are accepted offline, edits/deletes are online only.
- **Month close** (`PeriodLock` + `LocksPeriod`) freezes records of closed months; admins can override with a written reason (audit-logged).
- **Audit:** create/update/delete of tracked models → `audit_logs`.
- **Dropdowns:** order pickers use `order_opts()` / `order_label()` (number · customer · brand · collection).
- **Dark mode** remaps Tailwind palette variables in `resources/css/app.css`: a new colour family used in Blade must have its shades mapped there.

## Adding a module
Migration + model (`Tracked`, `$hasUuid` if offline-capable) → controller → `$resources` entry → `Perms::MODULES` + re-seed → menu entry in `App\Support\Menu::groups()` → Help entry in `config/help.php` (+ Urdu) → add the new table to `DataReset::WIPE` or `KEEP` (a test fails otherwise) → tests.

Details and history: `PROJECT_NOTES.md`, `docs/DEVELOPER.md`.
