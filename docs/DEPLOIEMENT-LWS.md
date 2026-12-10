# LWS release pipeline — phase 1 (staging only)

## Guardrails
- Pushes to main and manual dispatch on main can publish a candidate; pull requests test and package but cannot publish. Full PHPUnit, fresh MariaDB migrations, Composer security audit and PHP 8.4 platform checks gate the published release. A failed gate publishes nothing.
- Release contains explicit application paths and locked production dependencies, not runtime uploads, local environment files or SQL dumps. SHA256 is checked on LWS; the GitHub release is the trusted publishing channel.
- LWS script stages into /home/deployment/releases/<commit>. It never changes /home/htdocs, runs Symfony or touches the database.
- Do not use a raw git pull on the dirty production checkout. Keep the existing .htaccess maintenance behavior and the local migration Version20261014155937.php (already executed; keep private archive, never replay). The four overlapping versions 20261014190000/203000/204000/205000 were reported registered by the operator after schema checks; confirm status before activation. Constraint names differ from GitHub migrations; don't roll those migrations down.
- First activation requires validated SQL backup and restore plan, preserved uploads, local environment copied to private storage, PHP 8.4 web/CLI alignment, staging test using isolated DB, EasyAdmin smoke test, and review of Version20261019115000 (prepared_at/collected_at). Never run doctrine:schema:update --force. Rollback of code cannot reverse DB changes.
- The previous SQL dump removed from main may remain in public history. Review exposure and credentials separately. Never publish archives, logs, database dumps or production environment.
- Existing cron probe must be verified before swapping its command; cron jobs may have different shell or time budget. Do not remove stale stage.lock unless certain no stage process remains. No automatic activation yet.

## Staging installation (after merging PR and automatic publication of a tested candidate)
Install the script from a reviewed commit using git show to /home/deployment/stage-release.sh, syntax-check it with bash -n, chmod 700, run manually once, then schedule /usr/bin/bash /home/deployment/stage-release.sh >> /home/deployment/stage.log 2>&1 every five minutes.
Verify /home/deployment/staged-sha and the log. The first release requires manual activation under maintenance after the checklist above; subsequent auto activation is a separate implementation and approval.
