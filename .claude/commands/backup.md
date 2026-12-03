---
description: Take a database + files backup of the real data (lumiere) and report the file name
---
Run `php8.3 artisan lumiere:backup --type=manual` from the project directory. Report the backup file name and size (`ls -t storage/app/backups | head -3`). Do not open or print the contents of the backup. If the command fails, say so plainly and do not continue with any data-changing work.
