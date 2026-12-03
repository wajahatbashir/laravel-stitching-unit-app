# Testing and verification

## Commands
```
php8.3 artisan test                         # everything: 225 tests, ~5-7 min (run in the background, it exceeds the 2 min tool limit)
php8.3 artisan test --filter='ProductionTest|HelpTest'   # a subset
npm run build                                # after any markup / CSS / JS change
php8.3 -l path/to/file.php                   # syntax check
```
Tests use MySQL `lumiere_test` (forced by `phpunit.xml`); never point them at `lumiere`. After a test run the test DB is **empty** (users included): re-seed before a browser check.

## What to run when
- Money / ledger / reports (`Finance`, `ReportController`): `FinanceAuditTest` (hand-calculated month; balance-sheet difference must be 0) + the feature's own test.
- Anything touching orders / invoices / production: `ProductionTest`, `InvoiceOrderPickerTest`, `OrderPriceLinesTest`, `OrderNumberTest`, `SmokeTest` (every page).
- New table: `DataResetTest` (must be classified WIPE or KEEP). New Help entry: `HelpTest`.
- Before any commit: the **full suite**.

## Writing tests
- Hand-calculate expected money in a comment. Use fresh data; **do not assume an empty table** and do not rely on auto-increment ids (challan numbers are `max(id)+1`).
- Page JSON is HTML-escaped in assertions: `assertSee('"key":"v"', false)` or assert on `->viewData(...)`.
- `PeriodLock::flush()` in `setUp` when a test closes a month. No DDL (create/drop table) inside a rolled-back test — it commits the transaction and leaks rows. The few tests that rebuild the DB (`BackupTest`, `OffsiteBackupTest`, `DataResetTest`) call `wipeBusinessTables()` in `tearDown`.
- `Excel::fake()` + `matchByRegex()` for export assertions; PDFs: render the Blade view and assert on the HTML, plus one request that returns `application/pdf`.

## Browser verification (UI changes) — on the test DB, never on `lumiere`
1. `npm run build`.
2. Test data: see the recipe in `database-safety.md` (`export DB_DATABASE=lumiere_test`, guard check, `db:seed`, set a throwaway password for `owner@example.com`, create the sample rows).
3. Start a **single-process** server from `public/` in the background:
   `cd public && DB_DATABASE=lumiere_test SESSION_DRIVER=file nohup php8.3 -S 127.0.0.1:8099 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php > /tmp/serve.log 2>&1 &` then `curl` `/login` for 200. (Run it as your own user; `storage/app/private/tmp` is owned by `www-data`.)
4. Drive it with the Chrome DevTools MCP: log in by filling the form through `evaluate_script`; set `localStorage.theme = 'dark'` to check dark mode; resize to 390 px for the phone view; take screenshots; read results with `evaluate_script`.
5. Clean up: stop the server with `pkill -f "[p]hp8.3 -S 127.0.0.1:8099"` (**keep the brackets**, otherwise the command kills its own shell), `unset DB_DATABASE`, delete temp files.
6. Say in the report that the check was on a throw-away copy, not the owner's data.

## Known pitfalls
- A test run empties `lumiere_test` → the browser session is logged out; re-seed.
- A selector like "button containing 'Deliver'" also matches the sidebar menu; scope selectors to the element you mean.
- Tailwind classes only exist after `npm run build`; a hard refresh (Ctrl+Shift+R) is needed in the owner's browser.
- Tesseract / OCR: reading from a path the web user cannot write returns empty text silently.
