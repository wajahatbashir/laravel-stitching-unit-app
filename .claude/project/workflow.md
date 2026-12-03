# Workflow and definition of done

## For every change
1. Understand: read the last `PROJECT_NOTES.md` entries and the code involved; check `decisions.md` for an owner decision that applies.
2. Backup first if the change migrates or writes to `lumiere`.
3. Implement in the existing style (see `architecture.md`).
4. Test: write/update tests; run the related suites, then (before committing) the full suite.
5. UI changes: `npm run build`, check in a browser on the test DB (light + dark; phone width if it is a form/list).
6. **Update the documentation (below) in the same change.**
7. Report to the owner: what changed, how it was checked, what was not, any decision to confirm, what is uncommitted. Offer to commit and push; do it only when asked.

## Documentation sync — a change is not done until these are current
| What changed | Update |
|---|---|
| Anything (always) | `PROJECT_NOTES.md`: a dated entry in the changelog (problem → what changed → decisions/defaults → data notes → tests); keep "Known limits" and "To-do" in step; update the test count line. |
| A screen, field, button, message or rule a user can see | `config/help.php` (purpose/how/tips of that module) and the Urdu strings in `lang/ur.json` (titles/purposes; step lists fall back to English). |
| User-level behaviour (what staff do day to day) | `docs/USER_GUIDE.md` |
| Admin-level behaviour (roles, settings, master data, backups, month close) | `docs/ADMIN_GUIDE.md` |
| Architecture, new table, command, conventions, deployment | `docs/DEVELOPER.md` (+ `README.md` if setup or stack changes) and the matching file in `.claude/project/` |
| An owner decision or accounting choice | `.claude/project/decisions.md` |
| Scope, backlog, done items | `.claude/project/plans.md` and `scope.md` |
| A new risk, safety rule or recurring mistake | `database-safety.md`, `security.md`, `testing.md` or `rules.md` |
| Notion | see below |

The `docs-keeper` agent can do this sweep: "use docs-keeper to document the last change". The `/finish-change` command is the checklist.

## Notion
Notion is **not connected to this project yet** (no page recorded). Do not create Notion pages on your own. When the owner names a page or database, record its URL here and mirror each new `PROJECT_NOTES.md` entry there (Notion MCP tools), keeping the repo file the source of truth.
`NOTION_PROJECT_PAGE: (not set)`

## Commits (only when asked)
Run the full suite → group files into themed commits (feature, tests, docs) → message = what and why, ending with the attribution line from the system reminder → `git push origin main` → report the commit range. Never force-push; never commit `.env`, backups or `public/build`.

## Report format to the owner
Short plain-English summary of the outcome first; then bullets: what it does, how it was checked (tests / browser, test copy), what was changed in real data (usually nothing), decisions made for them, what is not committed. No file-by-file changelog.
