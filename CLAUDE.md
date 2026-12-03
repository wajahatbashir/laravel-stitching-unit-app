# Lumiere Premium — project memory for Claude

A Laravel 12 business-management app for a ladies' garment stitching unit (orders, production, deliveries, invoices, expenses, labour, reports). The owner is a non-developer: **explain in plain English, be honest about what was and was not verified.** Full project knowledge lives in `.claude/project/` (imported below). Do not ask the owner to re-explain the project — read it.

## Non-negotiables (details in the imported files)
- **The local `lumiere` database is REAL production data.** Backup before any write; never run destructive commands on it (a hook in `.claude/hooks/guard_db.py` blocks them). Tests and browser checks use `lumiere_test` only.
- **Always `php8.3`** (default `php` is 7.4). Project root: `/var/www/html/local.lumiere-app.com`. Site: https://local.lumiere-app.com.
- **Commit and push only when the owner asks.** Run the full tests first (`php8.3 artisan test`, ~5–7 min).
- **Every change updates the docs in the same piece of work:** `PROJECT_NOTES.md` (always), in-app Help `config/help.php` + `lang/ur.json` (when users see a difference), `docs/USER_GUIDE.md` / `ADMIN_GUIDE.md` / `DEVELOPER.md` (when behaviour / architecture changes), `.claude/project/decisions.md` + `plans.md`; Notion only once a page is recorded in `workflow.md`.
- **Never invent business data; never read `.env` or secrets; owner decides accounting treatments.**

## Start of a session
Read the SessionStart brief (git state + latest notes entries), then the latest entries of `PROJECT_NOTES.md` and `.claude/project/plans.md`. Ask what to work on, or run `/brief`.

## Project knowledge (imported every session)
@.claude/project/overview.md
@.claude/project/rules.md
@.claude/project/database-safety.md
@.claude/project/workflow.md
@.claude/project/decisions.md

## Read when relevant (not imported, to keep context small)
- `.claude/project/scope.md` — what is built / not built · `.claude/project/plans.md` — backlog and next steps
- `.claude/project/architecture.md` — patterns and conventions · `.claude/project/security.md` — security measures and checklist
- `.claude/project/testing.md` — test and browser-verification recipes, pitfalls · `.claude/project/glossary.md` — business words
- `PROJECT_NOTES.md` — the full history of every change and decision · `docs/` — written guides

## Tools available in this project
- Agents (`.claude/agents/`): `docs-keeper`, `db-safety-reviewer`, `finance-auditor`, `security-reviewer`, `qa-browser-tester`.
- Commands (`.claude/commands/`): `/brief`, `/finish-change`, `/audit`, `/browser-check`, `/backup`, `/ship`.
- Hooks (`.claude/settings.json`): DB/secret guard before shell commands; project brief at session start; docs reminder when a session ends with code changes but no notes update.
