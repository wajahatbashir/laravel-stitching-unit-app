# Security measures

## In the app (keep intact; extend when adding features)
- **Auth:** login throttled; passwords hashed; admin **2FA** (TOTP + recovery codes, secret encrypted, challenge throttled; setting `require_2fa_admins`).
- **Authorization:** roles + permissions (`module.action`, `Perms`); Super Admin only for restore, reset and assigning Super Admin; non-`data.all` users see only their own rows; a worker login sees only `/my-ledger`. Every controller action calls `authorizeAction`; new routes sit inside the `auth` + `EnsureTwoFactor` group.
- **CSRF** on every form (the offline queue refreshes the token). **Validation** on every request; escape all output (Blade `{{ }}`); never build SQL from input; LIKE wildcards are escaped in search.
- **Files:** uploads validated by type and size (jpg/png/webp/gif/pdf, ≤10 MB); images shrunk; stored on the `public` disk (move receipts to a private disk before the server is internet-facing). **PDFs and receipts need a login — there are no public/signed links.** SVG uploads are rejected.
- **OCR is local** (Tesseract); a receipt image is read from PHP's temp file and not kept by the OCR endpoint; OCR output is always user-confirmed.
- **Audit log** of create/update/delete; **month close** freezes closed periods; backups before restore/reset.
- **Rate limits:** login, 2FA, OCR endpoints.

## For Claude (rules while working)
- Do not read, print, copy or commit `.env`, tokens, keys, passwords, backup contents or the `storage/app/backups` zips. `.env.example` is fine.
- Test credentials only ever exist in `lumiere_test`; never reuse them on `lumiere`; never ask the owner to paste passwords.
- No new external services, CDNs or telemetry; the app must keep working offline and without internet.
- Review any new route/action: permission check? validation? file handling? output escaping? does it leak other users' data? does it write the audit log?
- Dependencies: no new packages without asking; check licence and maintenance first (OpConsole precedent in `decisions.md`).

## Before going live (production checklist, not done yet)
`APP_ENV=production`, `APP_DEBUG=false`, real `APP_URL` with HTTPS, real `MAIL_*`, queue worker + cron, strong Super Admin password + 2FA, receipts on a private disk, off-site backup destination, firewall / only 443, `composer install --no-dev -o`, `config:cache route:cache view:cache`, consider Laravel OpConsole (postponed) with Gates limited to Super Admin and `migrate` disabled.
