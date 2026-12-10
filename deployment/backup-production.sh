#!/usr/bin/env bash
# Manual invocation only until runtime and restore are verified.
set -euo pipefail
umask 077
export PATH=/usr/local/bin:/usr/bin:/bin
root="${LWS_DEPLOY_ROOT:-/home/deployment}"
live="${LWS_LIVE_ROOT:-/home/htdocs}"
backup="${LWS_BACKUP_ROOT:-/home/backups}"
php="${LWS_PHP_BIN:-/usr/base/opt/php8.4/bin/php}"
[[ "${1:-}" == "--confirm-backup" ]] || { echo "Usage: backup-production.sh --confirm-backup"; exit 2; }
[ -d "$backup" ] && [ -d "$root" ] && [ -f "$live/backend/.env" ]
[ -x "$php" ]
if ! mkdir "$root/backup.lock" 2>/dev/null; then echo 'Backup locked' >&2; exit 1; fi
work=""
cleanup() { if [ -n "$work" ] && [ -d "$work" ]; then rm -rf "$work"; fi; rmdir "$root/backup.lock"; }
trap cleanup EXIT
trap 'exit 1' HUP INT TERM
# LWS restricted shells do not provide mktemp. Reserve an exclusive
# directory under the private backup root; never reuse an existing path.
for ((attempt=0; attempt<16; attempt++)); do
    proposed="$backup/.partial.$.$RANDOM$RANDOM"
    if mkdir -m 700 "$proposed" 2>/dev/null; then
        work="$proposed"
        break
    fi
done
[[ -n "$work" ]] || { echo 'Cannot create private backup directory' >&2; exit 1; }
db=$(APP_ENV=prod APP_DEBUG=0 "$php" "$root/backup-db-config.php" "$live/backend" "$work/client.cnf")
dump="${LWS_DUMP_BIN:-$(command -v mariadb-dump || command -v mysqldump)}"
"$dump" --defaults-file="$work/client.cnf" --single-transaction --quick --skip-lock-tables --hex-blob "$db" > "$work/database.sql"
test -s "$work/database.sql"
rm -f "$work/client.cnf"
gzip "$work/database.sql"
gzip -t "$work/database.sql.gz"
tar --exclude='backend/var/cache' --exclude='backend/var/log' -czf "$work/site.tar.gz" -C "$live" .htaccess backend
tar -tzf "$work/site.tar.gz" >/dev/null
(cd "$work" && sha256sum database.sql.gz site.tar.gz > SHA256SUMS && sha256sum -c SHA256SUMS)
printf 'Created at %s; restore test still required.\n' "$(date)" > "$work/INFO"
dest="$backup/snapshot-$(date +%Y%m%d-%H%M%S)-${work##*/.partial.}"
mv "$work" "$dest"
printf 'Backup saved: %s\n' "$dest"
