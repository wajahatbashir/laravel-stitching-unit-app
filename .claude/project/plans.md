# Plans and backlog

_State at 2026-12-03: all work committed on `main` (last commit "Docs: notes and Help for production, deliveries, order labels, price lines and multi-order invoices"), 217 tests green._

## Next up (owner's call on priority)
- **Docs catch-up:** `docs/USER_GUIDE.md`, `docs/ADMIN_GUIDE.md` and `docs/DEVELOPER.md` were written early and lag behind (categories with several types, invoice adjustments / several orders, price lines, receipts read by OCR, Columns picker, board changes, delivery auto-fill, `.claude` setup). Bring them up to date (`docs-keeper` agent).
- **Notion:** connect a Notion page and mirror `PROJECT_NOTES.md` entries (needs the page from the owner — see `workflow.md`).
- **Owner data to enter (not Claude's to invent):** link the second order on the invoice that bills two orders (edit it, tick the order); enter the part deliveries that are still missing (board → Deliver); the invoice adjustment for the services a customer provided; real garment rates and currency rates; change the Super Admin password; SMTP settings.

## Backlog
- Per-style / per-size production tracking (e.g. "with lining" pieces through the stages); today production works on the order total.
- Attendance and overtime for salaried staff.
- SMS channel; WhatsApp message templates (needs a provider account).
- Order price lines: show line detail on the challan / production views if wanted.
- Production deployment: checklist in `security.md` (APP_ENV, HTTPS, SMTP, queue worker, private disk for receipts, off-site backup destination, OpConsole decision).
- Urdu PDF shaping (dompdf limit) — only if the owner needs Urdu PDFs.

## Done recently (details in PROJECT_NOTES.md)
Per-customer order numbers · expenses split over orders · multi-type categories · export totals · invoice PDF (paid/balance/logo/notes) + Invoice logo setting · Columns picker · multi-order work entries · production board (Completed/Delivered, Deliver link, delivered/remaining) · production log helper · order labels in dropdowns · delivery list + auto-fill · receipt reading on payments · invoice adjustments · several orders per invoice · order price lines · test-DB hygiene · Money log + dashboard info tooltips + `.claude` project setup.

## How to use this file
Keep it short. When something ships, move it to "Done recently" (one line) and make sure `PROJECT_NOTES.md` has the full entry. When the owner adds a wish, add it to the backlog in their words.
