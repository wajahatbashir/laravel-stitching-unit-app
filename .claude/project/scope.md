# Scope

## In scope (built)
Orders (per-customer numbers, brands, collections, **price lines**) · Customers · Invoices (PDF, advances, **adjustments**, several orders per invoice) · Customer payments (+ receipts read by OCR) · Production (stage logs, board, rejects/rework, deliveries + challan PDF) · Expenses (order / unit / labour / other, receipts + OCR, credit purchases, split across orders) · Vendors + payables · Inventory + stock · Workers (piece-rate work entries, salaries, payments / advances, deductions, ledger, payslips) · Assets · Investors / investments · Cash ⇄ Bank transfers · **Money log** (every movement of bank + cash with running balance) · Reports (Excel/PDF) · Dashboard (+PDF) · Roles & permissions · 2FA · Audit log · Month close · Backups / restore / reset · Offline (PWA) · Notifications · EN/UR · In-app Help.

## Not built / out of scope for now
- SMS channel; WhatsApp needs a provider account (log-only until `WHATSAPP_*` is set).
- Attendance / overtime rules for salaried staff.
- Per-size / per-style production tracking (production and deliveries work on the order total; price lines only change billing).
- Order lines in production (e.g. tracking "with lining" pieces separately).
- Real garment rates and currency rates are placeholders until the owner enters them.
- Production deployment (APP_ENV=production, real SMTP, queue worker, off-site backup destination) — see `plans.md`.

## Hard boundaries
- Never change the owner's real data without being asked; never invent business data (deliveries, payments, dates).
- No public / signed links to PDFs or receipts — every file needs a login.
- Laravel OpConsole was evaluated and postponed until production deployment.
