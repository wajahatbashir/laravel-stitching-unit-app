# Database safety — READ BEFORE TOUCHING DATA

## Environments
| DB | What it is | Rule |
|---|---|---|
| `lumiere` | **Real production data** of the owner (orders, invoices, payments, workers …) | Backup first. Read-only by default. Writes only for a requested change, minimal, through the model. |
| `lumiere_test` | Disposable. `php8.3 artisan test` uses it (forced by `phpunit.xml`). Browser checks use it via `DB_DATABASE=lumiere_test`. | Freely wiped by the tests. |

## Backups
- `php8.3 artisan lumiere:backup` (zip = `database.sql` + uploads + manifest) → `storage/app/backups`. Nightly 02:00 automatic (14 nightly + 6 monthly kept; manual/uploaded never auto-pruned). **Take one before every migration, data fix or feature that adds tables/backfills data**, and say which file in the report.
- Backups page in the app: create / download / upload / restore (Super Admin only, takes a `pre-restore` backup first). Off-site copy is **not configured yet** (`BACKUP_OFFSITE_PATH` / `_SSH`).

## Never run against `lumiere` (a hook blocks these unless `DB_DATABASE=lumiere_test` is set in the same command)
`migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `TRUNCATE`, `DROP`, mass `DELETE`, `Schema::drop*`, `DB::statement/unprepared` writes, `->truncate()`, `->forceDelete()`, `rm -rf` on `storage/app` / uploads, the in-app **Reset test data** and **Restore** features, `git reset --hard` / force-push (code, but irreversible).

## Migrations
- Additive and re-runnable: new tables/columns, nullable or defaulted; guard with `Schema::hasTable/hasColumn` when a test re-runs them. No dropping/renaming columns that hold data.
- Data backfills use the **query builder** (no audit rows / model events) and are idempotent (`insertOrIgnore`).
- Run `php8.3 artisan migrate --pretend` first; then backup; then `migrate --force`; then read-only verify the real data (counts, a few records, balances).
- Every new table must be listed in `DataReset::WIPE` (business data) or `KEEP` (setup data) — `DataResetTest` fails otherwise.

## Real-data fixes (when the owner asks)
1. Backup. 2. Inspect read-only (tinker `find()`, counts). 3. Change the one record via the model (`->save()`), never raw `UPDATE` across many rows. 4. Re-check totals (cash/bank, balance-sheet difference = 0, the affected order/invoice). 5. Report what was changed and what was left alone.

## Safe test-DB recipe (browser checks)
```
export DB_DATABASE=lumiere_test
[ "$(php8.3 artisan tinker --execute='echo DB::getDatabaseName();')" = "lumiere_test" ] || exit 1   # guard
php8.3 artisan db:seed --force        # owner user + roles; then set a known password and create the sample rows you need
```
Details in `testing.md`. After `php8.3 artisan test` the test DB is emptied again — re-seed before the next browser check.

## Other data rules
- Uploaded files live on the `public` disk (`storage/app/public/uploads`), owned by `www-data`: delete files only through web requests (model events), not from the CLI.
- Month-closed periods reject changes unless an admin overrides with a reason; do not bypass `PeriodLock` in code.
- Order numbers, invoice numbers, challan numbers are labels; everything links by id. Renaming labels is safe, deleting rows is not.
