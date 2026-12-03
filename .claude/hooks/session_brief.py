#!/usr/bin/env python3
"""
SessionStart hook: prints a short project brief that is added to Claude's context when a session starts,
so a new chat knows where the project stands without being told. Read-only: git and file reads only.
"""
import os
import re
import subprocess

root = os.environ.get("CLAUDE_PROJECT_DIR") or os.getcwd()


def sh(*args):
    try:
        return subprocess.run(args, cwd=root, capture_output=True, text=True, timeout=10).stdout.strip()
    except Exception:
        return ""


branch = sh("git", "rev-parse", "--abbrev-ref", "HEAD") or "?"
dirty = [l for l in sh("git", "status", "--short").splitlines() if l.strip()]
log = sh("git", "log", "--oneline", "-5")

entries = []
try:
    with open(os.path.join(root, "PROJECT_NOTES.md"), encoding="utf-8") as f:
        for line in f:
            m = re.match(r"^- \*\*(20\d\d-\d\d-\d\d[^*]*)\*\*", line)
            if m:
                entries.append(m.group(1).strip())
except Exception:
    pass

print("LUMIERE PREMIUM — project brief (automatic, SessionStart)")
print("- Project rules, scope, safety and workflow are in CLAUDE.md and .claude/project/*.md (already loaded or imported).")
print("- REMINDER: the local `lumiere` database is the owner's REAL data. Backup before writes; tests/browser checks use `lumiere_test`; use `php8.3`.")
print(f"- Git: branch {branch}; {len(dirty)} uncommitted file(s)." + (" Uncommitted work exists — ask whether it should be committed." if dirty else ""))
if log:
    print("- Recent commits:\n  " + log.replace("\n", "\n  "))
if entries:
    # the notes file is not strictly in date order: sort by the date at the start of each entry
    print("- Latest PROJECT_NOTES entries: " + " | ".join(e[:70] for e in sorted(set(entries), key=lambda e: e[:10])[-3:]))
print("- Start by asking what to work on (or run /brief). Every change must update PROJECT_NOTES.md, Help and guides (see .claude/project/workflow.md). Commit/push only when asked.")
