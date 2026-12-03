---
description: Safety review of the pending changes — database safety, security and (if money is touched) finance
---
Review the pending changes (`git diff`, untracked files). Run, in parallel where possible:
- the `db-safety-reviewer` agent (migrations, data scripts, anything that writes),
- the `security-reviewer` agent (routes, permissions, uploads, validation),
- the `finance-auditor` agent ONLY if `Finance.php`, reports, invoices, payments, expenses or ledgers changed.
Combine their results into one short report: blocking issues first, then suggestions, then "nothing found" for areas that are clean. Do not change code unless the owner then asks you to. $ARGUMENTS
