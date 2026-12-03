#!/usr/bin/env python3
"""
PreToolUse hook for Bash commands in the Lumiere Premium project.

The local `lumiere` database holds the owner's REAL data. This hook blocks commands that could destroy it, or that print secrets,
unless the same command explicitly targets the disposable test database (DB_DATABASE=lumiere_test).
Blocking = exit code 2; the message on stderr is shown to Claude. See .claude/project/database-safety.md.
"""
import json
import re
import sys

try:
    data = json.load(sys.stdin)
except Exception:
    sys.exit(0)  # never get in the way if the payload is unreadable

if data.get("tool_name") != "Bash":
    sys.exit(0)

cmd = (data.get("tool_input") or {}).get("command") or ""
flat = " ".join(cmd.split())

# an explicit test-database target makes database commands safe
TEST_DB = re.search(r"DB_DATABASE=lumiere_test\b", flat) is not None

DB_RULES = [
    (r"artisan\s+(migrate:fresh|migrate:refresh|migrate:reset|migrate:rollback|db:wipe)\b",
     "wipes or rolls back the database"),
    (r"\b(mysql|mariadb)\b.*\b(drop\s+(database|table)|truncate|delete\s+from|alter\s+table)\b",
     "runs a destructive SQL statement"),
    (r"artisan\s+tinker.*(truncate\s*\(|Schema::(drop|dropIfExists|dropAllTables)|dropAllTables|DB::(statement|unprepared)|forceDelete\s*\()",
     "runs destructive code through tinker"),
    (r"\brm\s+(-[a-zA-Z]+\s+)*[^;&|]*(storage/app|public/storage|storage/app/backups)",
     "deletes uploads or backups"),
]

ALWAYS_RULES = [
    (r"\bgit\s+push\b[^;&|]*(--force\b|--force-with-lease\b|\s-f\b)", "force-pushes (rewrites history)"),
    (r"\bgit\s+reset\s+--hard\b", "discards uncommitted work (irreversible)"),
    (r"\bgit\s+clean\s+-[a-zA-Z]*f", "deletes untracked files (irreversible)"),
    # secrets: reading or copying .env (but .env.example is fine)
    (r"(^|[;&|(]\s*)(cat|less|more|head|tail|grep|egrep|sed|awk|cp|mv|source|bat|xxd|base64|strings)\s+[^;&|]*\.env(?![.\w])",
     "reads or copies .env (secrets)"),
    (r"(^|[;&|(]\s*)\.\s+[^;&|]*\.env(?![.\w])", "sources .env (secrets)"),
]

HELP = (
    "BLOCKED by .claude/hooks/guard_db.py: this command {why}.\n"
    "The local `lumiere` database is the owner's REAL data (see .claude/project/database-safety.md).\n"
    "- For testing/browser checks use the disposable database: prefix the command with DB_DATABASE=lumiere_test "
    "(and check `DB::getDatabaseName()` first).\n"
    "- For real-data work: take a backup (`php8.3 artisan lumiere:backup`), make the smallest change through the model, "
    "and only when the owner asked for it.\n"
    "- If the owner explicitly wants this destructive step, ask them to run it themselves or to confirm in chat."
)

for pattern, why in ALWAYS_RULES:
    if re.search(pattern, flat, re.IGNORECASE):
        sys.stderr.write(HELP.format(why=why) + "\n")
        sys.exit(2)

if not TEST_DB:
    for pattern, why in DB_RULES:
        if re.search(pattern, flat, re.IGNORECASE):
            sys.stderr.write(HELP.format(why=why) + "\n")
            sys.exit(2)

sys.exit(0)
