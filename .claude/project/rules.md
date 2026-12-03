# Working rules (follow these every session)

1. **The local `lumiere` database is the owner's real production data.** Take a backup before anything that writes to it; never run destructive commands against it (full list in `database-safety.md`; a hook enforces the worst of them). Tests and browser checks use `lumiere_test` only.
2. **Use `php8.3`** for every artisan / php command.
3. **Be honest in reports:** say what changed, what was tested (and how), and what was NOT verified. If tests fail, say so with the failure. Do not claim a UI change works unless it was looked at in a browser (or say it was not).
4. **Plain English** answers for the owner; one short summary, no jargon dumps, no repeating what the diff already shows.
5. **Commit and push only when the owner asks.** When asked: commit in themed commits (not one blob), run the full test suite first, push to `main`. End commit messages with the attribution line given in the session's system reminder.
6. **Every change updates the docs** (definition of done in `workflow.md`): `PROJECT_NOTES.md`, in-app Help (`config/help.php`) when users see a difference, Urdu strings, the written guides when user/admin behaviour changes.
7. **Never invent business data.** Deliveries, payments, rates, dates, names come from the owner. If a data fix is requested: backup → inspect read-only → smallest change through the model (so the audit log records it) → verify → report. Do not "tidy up" other records.
8. **Finance and accounting choices are the owner's decisions.** Make a sensible default, state it clearly, and record it in `decisions.md` / `PROJECT_NOTES.md` so it can be changed. Anything that touches `Finance`, reports or the ledger must keep `FinanceAuditTest` green and the balance-sheet difference at 0.
9. **Security:** never read or print `.env` or secrets; never put secrets in the repo, docs or commit messages; every new action checks permissions; every upload is validated (see `security.md`).
10. **Keep changes small and in the existing style** (CrudController, helpers, Blade + Alpine). No new dependencies, frameworks or build steps without asking. Do not refactor unrelated code.
11. **Front-end:** run `npm run build` after markup/CSS/JS changes (`public/build` is gitignored); check dark mode and the phone width for UI work.
12. **Tests:** every behaviour change gets a test (hand-calculated figures for money). Tests must not assume an empty table; do not add DDL (create/drop table) inside a test that uses a rolled-back transaction.
13. **Ask only when the answer changes what you do** and cannot be found in the code, notes or these docs (for example an accounting treatment or a destructive step). Otherwise pick the sensible default and say so.
14. **Do not run long-lived servers or leave test servers running;** clean up temp files, test servers and anything created for a browser check.
