# Automatic LWS deployment (opt-in)

Manual activation and restore must already be verified. Resume business crons after manual smoke tests. Before enabling automatic activation, wrap **all** finite independent write jobs with run-business-cron.sh; do not enable while unwrapped jobs or persistent workers can run. Verify sufficient disk quota. Never run manual activation concurrently: disable auto-enabled first and wait for auto.lock/work.lock to clear naturally.

Examples (keep the existing frequencies):
- /usr/bin/bash /home/deployment/run-business-cron.sh /usr/base/opt/php8.4/bin/php bin/console app:buvette:send-reports --env=prod --no-interaction
- /usr/bin/bash /home/deployment/run-business-cron.sh /usr/base/opt/php8.4/bin/php bin/console app:checkout-emails:send --env=prod --no-interaction

Install the reviewed scripts from a pinned main commit into /home/deployment, chmod 700. Replace the staging cron, rather than adding a second competing one, with /usr/bin/bash /home/deployment/auto-deploy.sh. Only after all write jobs are coordinated, create /home/deployment/auto-enabled containing enabled. Without that file the script does nothing.

The automation stages tested releases, checks forward main ancestry and matching migration files, acquires an exclusive lock shared by wrapped workers, and invokes the tested activation script without any migration authorization. An unknown pending migration still fails closed and triggers code rollback. Each attempted or blocked revision is recorded in auto-attempts; failures are not retried blindly. An existing rollback snapshot blocks a replay. New migration files require manual review, even if additive. Stop after eight retained full snapshots; archive old backups privately and verify quota before resuming. No automatic backup deletion. Do not remove stale locks until you have verified no process owns them. HTTP 200 is a basic health check; verify functional routes after deployments. Existing web requests may still be in flight when maintenance begins; this is not a zero-downtime strategy.

To disable: remove /home/deployment/auto-enabled, wait until the current run is finished, then restore the staging-only cron if desired.
