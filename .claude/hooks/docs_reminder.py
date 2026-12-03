#!/usr/bin/env python3
"""
Stop hook: when Claude is about to finish and the working tree has uncommitted CODE changes (app/, routes/, resources/, database/,
config/, lang/ — not tests or docs) but PROJECT_NOTES.md has not been touched, remind Claude ONCE to update the documentation
(notes, in-app Help, written guides, decisions) before finishing. See .claude/project/workflow.md.

Blocking = exit code 2 (the message on stderr goes back to Claude). It never blocks twice in a row (stop_hook_active), never blocks
when the tree is clean (everything already committed) and never blocks when only docs/tests/.claude changed.
"""
import json
import os
import subprocess
import sys

try:
    data = json.load(sys.stdin)
except Exception:
    data = {}

if data.get("stop_hook_active"):
    sys.exit(0)  # already reminded once in this stop sequence

root = os.environ.get("CLAUDE_PROJECT_DIR") or os.getcwd()
try:
    out = subprocess.run(["git", "status", "--porcelain"], cwd=root, capture_output=True, text=True, timeout=10).stdout
except Exception:
    sys.exit(0)

changed = []
for line in out.splitlines():
    path = line[3:].strip().strip('"')
    if " -> " in path:
        path = path.split(" -> ")[-1]
    changed.append(path)

CODE = ("app/", "routes/", "resources/", "database/", "config/", "lang/")
code = [p for p in changed if p.startswith(CODE) and p != "config/help.php" and p != "lang/ur.json"]
notes_touched = "PROJECT_NOTES.md" in changed

if code and not notes_touched:
    sample = ", ".join(code[:5]) + (" …" if len(code) > 5 else "")
    sys.stderr.write(
        "DOCS REMINDER (.claude/hooks/docs_reminder.py): there are uncommitted code changes (" + sample + ") but PROJECT_NOTES.md was not updated.\n"
        "If this work is complete, finish the definition of done from .claude/project/workflow.md before ending your reply:\n"
        "- add a dated entry to PROJECT_NOTES.md (problem -> what changed -> decisions -> real-data notes -> tests);\n"
        "- update config/help.php (+ lang/ur.json) if a user can see a difference;\n"
        "- update docs/USER_GUIDE.md / ADMIN_GUIDE.md / DEVELOPER.md and .claude/project/decisions.md / plans.md if behaviour, architecture or a decision changed;\n"
        "- Notion only if a page is recorded in workflow.md.\n"
        "If the work is genuinely not finished yet (waiting on the owner), say so and continue; this reminder is shown only once.\n"
    )
    sys.exit(2)

sys.exit(0)
