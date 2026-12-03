---
description: Run the full tests, then commit in themed commits and push to main (use only when you want everything pushed)
argument-hint: [optional note about what to emphasise in commit messages]
---
The owner is asking you to commit and push. Follow `.claude/project/workflow.md` ("Commits"):

1. `git status` — list every uncommitted file; stop and ask if anything looks unintended (secrets, backups, `.env`, `public/build`).
2. Make sure docs are current (`/finish-change` checklist); fix gaps first.
3. Run the **full** test suite in the background (`php8.3 artisan test`, ~5–7 min) and wait. If anything fails, report it and stop.
4. Group the files into themed commits (feature code + its tests, shared test setup, docs/notes/help). Message = what and why in plain words; end with the attribution line from the session's system reminder. $ARGUMENTS
5. `git push origin main`. Never force-push.
6. Report: commit hashes + titles, the pushed range, the test result, and anything left uncommitted.
