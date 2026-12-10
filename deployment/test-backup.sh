#!/usr/bin/env bash
# CI-only disposable fixture. Never points to LWS.
set -euo pipefail
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
export LWS_DEPLOY_ROOT="$tmp/deployment"
export LWS_LIVE_ROOT="$tmp/live"
export LWS_BACKUP_ROOT="$tmp/backups"
export LWS_PHP_BIN="$(command -v php)"
mkdir -p "$LWS_DEPLOY_ROOT" "$LWS_LIVE_ROOT/backend/public/uploads" "$LWS_BACKUP_ROOT"
cp deployment/backup-db-config.php "$LWS_DEPLOY_ROOT/"
ln -s "$PWD/backend/vendor" "$LWS_LIVE_ROOT/backend/vendor"
printf 'APP_ENV=prod\nDATABASE_URL="mysql://root:root-test@127.0.0.1:3306/fixture"\n' > "$LWS_LIVE_ROOT/backend/.env"
unset DATABASE_URL || true
printf 'fixture upload\n' > "$LWS_LIVE_ROOT/backend/public/uploads/example.txt"
touch "$LWS_LIVE_ROOT/.htaccess"
export MYSQL_PWD=root-test
mariadb --protocol=tcp -h127.0.0.1 -uroot fixture -e "CREATE TABLE backup_probe (id INT PRIMARY KEY, label VARCHAR(100)) ENGINE=InnoDB; INSERT INTO backup_probe VALUES (1,'restore-me'); CREATE DATABASE fixture_restore;"
unset MYSQL_PWD
bash deployment/backup-production.sh --confirm-backup
snap=("$LWS_BACKUP_ROOT"/snapshot-*)
[ "${#snap[@]}" -eq 1 ]
[ ! -e "${snap[0]}/client.cnf" ]
(cd "${snap[0]}" && sha256sum -c SHA256SUMS)
export MYSQL_PWD=root-test
gzip -dc "${snap[0]}/database.sql.gz" | mariadb --protocol=tcp -h127.0.0.1 -uroot fixture_restore
[ "$(mariadb --protocol=tcp -h127.0.0.1 -uroot -Nse 'SELECT label FROM fixture_restore.backup_probe WHERE id=1')" = 'restore-me' ]
unset MYSQL_PWD
tar -xzf "${snap[0]}/site.tar.gz" -C "$tmp"
[ "$(cat "$tmp/backend/public/uploads/example.txt")" = 'fixture upload' ]
[ ! -e "$LWS_DEPLOY_ROOT/backup.lock" ]
echo 'SQL and upload restore passed'
