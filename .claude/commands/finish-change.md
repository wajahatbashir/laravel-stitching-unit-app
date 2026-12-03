---
description: Definition-of-done checklist for the change just made (tests, browser check, notes, Help, guides) — does the missing parts
---
Run the definition of done from `.claude/project/workflow.md` for the work done in this session ($ARGUMENTS):

1. List what changed (`git status`, `git diff --stat`).
2. Tests: are there tests for the new behaviour? Run the related suites; say which and the result.
3. UI change? Was it verified in a browser on the test DB (light + dark, phone width)? If not, do it (or say it was not).
4. Update `PROJECT_NOTES.md` (dated entry), `config/help.php` + `lang/ur.json` if users see a difference, `docs/USER_GUIDE.md` / `ADMIN_GUIDE.md` / `DEVELOPER.md` if behaviour or architecture changed, and `.claude/project/decisions.md` / `plans.md` if a decision or backlog item changed. Notion only if a page is recorded in `workflow.md`.
5. `npm run build` if markup/CSS/JS changed; remember the owner needs Ctrl+Shift+R.
6. Final report in the format of `workflow.md`. Do NOT commit or push unless the owner asked.
