# LWS backup and activation preflight

This PR does not deploy. Install scripts from a reviewed commit in /home/deployment (permissions 700). Never install credentials or backups inside htdocs. The backup requires an ordinary TCP MySQL/MariaDB Symfony DATABASE_URL, the prod CLI environment and the same production credentials used by Doctrine. Unsupported DSNs fail closed. Verify the database name privately before running. The generated option file is private, ephemeral, and never written in the repository.

Run manually:
- `bash /home/deployment/backup-production.sh --confirm-backup`
- `bash /home/deployment/plan-activation.sh <staged-commit>`

The first command snapshots the current backend including uploads and local environment, plus root .htaccess, and dumps InnoDB tables in a single transaction. Nontransactional tables require extra locking/maintenance. The dump contains no CREATE DATABASE or USE directive from --databases, so it can be restored into an isolated empty database. Cache and logs are omitted. Database and filesystem snapshots are not atomic together; maintenance and paused workers are required for a release-time consistent snapshot. Use the CI restore test as a baseline only; restore the actual LWS snapshot on an isolated database and confirm all essential files and uploads before relying on these backups. Do not copy the files into a public directory. Keep an encrypted off-site copy and check space before repeated backups. The shell scripts intentionally have no scheduled activation or automatic deletion.

The plan command only runs rsync in dry-run mode. It is not a full diff of every managed file, nor a deployment. Preserve the local historical migration and production Apache settings. Never overwrite local environment or runtime uploads, and never reset the Git worktree to deploy.

A later activation must verify the live PHP web runtime, CI artifacts and restore, maintain the 503 page, pause writes/jobs, apply only reviewed additive migrations, validate application/cache/assets and perform a smoke test. Rollback of code must not undo new orders or database writes. Do not activate from this PR alone.
