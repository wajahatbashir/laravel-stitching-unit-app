# `.claude/` — how Claude works on this project

This folder is the project's "memory and operating manual" for Claude Code. It is committed to git, so it travels with the project. The root `CLAUDE.md` is loaded automatically at the start of every session and imports the key files below.

```
CLAUDE.md                     entry file (project root) — non-negotiables + imports
.claude/
  settings.json               permissions (deny .env / force-push …) and hooks (shared, committed)
  settings.local.json         YOUR personal overrides (git-ignored, created by Claude Code if needed)
  project/                    the knowledge
    overview.md               business, stack, environment, where things are      (imported)
    rules.md                  working rules                                      (imported)
    database-safety.md        real vs test DB, backups, forbidden commands       (imported)
    workflow.md               definition of done + documentation sync + commits  (imported)
    decisions.md              the owner's accounting / product decisions         (imported)
    scope.md  plans.md        what is built / not built; backlog and next steps
    architecture.md           patterns and conventions
    security.md               security measures and go-live checklist
    testing.md                tests, browser verification recipe, pitfalls
    glossary.md               business words -> app words
  agents/                     docs-keeper · db-safety-reviewer · finance-auditor · security-reviewer · qa-browser-tester
  commands/                   /brief · /finish-change · /audit · /browser-check · /backup · /ship
  hooks/
    guard_db.py               blocks destructive DB commands, secret reads, force-push (unless DB_DATABASE=lumiere_test)
    session_brief.py          prints git state + latest notes entries when a session starts
    docs_reminder.py          when a session ends with code changes but no PROJECT_NOTES.md update, reminds Claude once to update the docs
```

## Keeping it alive
- When something is decided, shipped or learned, update the matching file (the table in `project/workflow.md` says which). `/finish-change` is the checklist; the `docs-keeper` agent does the sweep.
- Keep files short and factual: they are read every session. Long history belongs in `PROJECT_NOTES.md`.
- Never put passwords, tokens or `.env` contents here.

## Notes about the guard hook
- It reads the command text: a command that merely *contains* a blocked phrase (for example inside a heredoc that writes a test file) is blocked too. Write such files with the editor/file tools instead.
- It is a safety net, not a replacement for judgement: the rules in `project/database-safety.md` apply even where the hook cannot see.
- `docs_reminder.py` (Stop hook) reminds only once per stop, never when everything is committed or only docs/tests changed.
- To test it: `python3 .claude/hooks/guard_db.py < payload.json` (payload = `{"tool_name":"Bash","tool_input":{"command":"..."}}`; exit 2 = blocked).

## Checking that a new session picked it up
Start a new chat in this folder and run `/memory` (lists the loaded CLAUDE.md files) or ask "what are the rules for the database?". The SessionStart brief should appear at the top.
