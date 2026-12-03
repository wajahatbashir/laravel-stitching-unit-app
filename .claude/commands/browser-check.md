---
description: Verify a UI change in a real browser on the test database, then clean up
argument-hint: <what to check, e.g. "New Delivery form fills pieces">
---
Use the `qa-browser-tester` agent (or follow `.claude/project/testing.md` yourself) to verify: $ARGUMENTS

Test DB only (`DB_DATABASE=lumiere_test`, guard check first). Exercise the real flow, check dark mode and phone width, report what worked and what could not be checked, stop the server and clean up.
