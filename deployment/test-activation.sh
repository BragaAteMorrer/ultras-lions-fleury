#!/usr/bin/env bash
set -euo pipefail
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
export LWS_DEPLOY_ROOT="$tmp/deployment" LWS_LIVE_ROOT="$tmp/live" LWS_BACKUP_ROOT="$tmp/backups"
export LWS_PHP_BIN="$tmp/php" LWS_CURL_BIN="$tmp/curl"
sha=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa
live="$LWS_LIVE_ROOT/backend"
candidate="$LWS_DEPLOY_ROOT/releases/$sha/backend"
mkdir -p "$LWS_BACKUP_ROOT" "$live/public/uploads" "$candidate"
for p in assets bin config migrations src templates translations vendor public/assets public/bundles; do
    mkdir -p "$live/$p" "$candidate/$p"
done
for p in composer.json composer.lock importmap.php symfony.lock public/index.php; do
    printf 'old\n' > "$live/$p"; printf 'new\n' > "$candidate/$p"
done
printf 'old\n' > "$live/src/old.php"
printf 'new\n' > "$candidate/src/new.php"
touch "$candidate/vendor/autoload.php"
touch "$live/.env" "$live/public/maintenance.html" "$LWS_LIVE_ROOT/.htaccess"
printf 'preserve\n' > "$live/public/uploads/upload.txt"
printf 'legacy\n' > "$live/migrations/Version20261014155937.php"
mkdir "$live/config/secrets"
printf 'secret\n' > "$live/config/secrets/local"
printf '%s\n' "$sha" > "$LWS_DEPLOY_ROOT/releases/$sha/REVISION"
printf '%s\n' "$sha" > "$LWS_DEPLOY_ROOT/staged-sha"
cat > "$LWS_PHP_BIN" <<'PHP'
#!/usr/bin/env bash
if [[ "$*" == *doctrine:schema:validate* && -f "$LWS_DEPLOY_ROOT/fail-schema" ]]; then exit 1; fi
if [[ "$*" == *doctrine:migrations:up-to-date* && -f "$LWS_DEPLOY_ROOT/pending" ]]; then exit 1; fi
if [[ "$*" == *doctrine:migrations:list* && -f "$LWS_DEPLOY_ROOT/pending" ]]; then cat "$LWS_DEPLOY_ROOT/pending"; fi
if [[ "$*" == *doctrine:migrations:execute* ]]; then
    printf '%s\n' "$*" >> "$LWS_DEPLOY_ROOT/executed"
    rm -f "$LWS_DEPLOY_ROOT/pending"
fi
exit 0
PHP
cat > "$LWS_CURL_BIN" <<'CURL'
#!/usr/bin/env bash
if [[ -f "$LWS_LIVE_ROOT/backend/public/maintenance.on" ]]; then printf 503; else printf 200; fi
CURL
cat > "$LWS_DEPLOY_ROOT/backup-production.sh" <<'BACKUP'
#!/usr/bin/env bash
set -eu
dest="$LWS_BACKUP_ROOT/snapshot-$-$RANDOM"
mkdir -m 700 "$dest"
echo fixture > "$dest/database.sql.gz"
echo fixture > "$dest/site.tar.gz"
(cd "$dest" && sha256sum database.sql.gz site.tar.gz > SHA256SUMS)
echo "Backup saved: $dest"
BACKUP
chmod +x "$LWS_PHP_BIN" "$LWS_CURL_BIN"
# Exercise missing optional bundles and the restricted shell.
rm -rf "$candidate/public/bundles"
mktemp() { echo 'mktemp unavailable in restricted shell' >&2; return 127; }
export -f mktemp
bash deployment/activate-release.sh apply "$sha" --confirm-restore-tested
test -f "$live/src/new.php"
test ! -e "$live/src/old.php"
test "$(cat "$live/public/uploads/upload.txt")" = preserve
test "$(cat "$live/config/secrets/local")" = secret
test "$(cat "$live/migrations/Version20261014155937.php")" = legacy
test "$(cat "$LWS_DEPLOY_ROOT/active-sha")" = "$sha"
test ! -e "$live/public/maintenance.on"
bash deployment/activate-release.sh rollback "$sha" --confirm-code-only
test -f "$live/src/old.php"
test ! -e "$live/src/new.php"
test "$(cat "$LWS_DEPLOY_ROOT/active-sha")" = legacy
test ! -e "$live/public/maintenance.on"
# Exercise failure on a distinct candidate; previous snapshot remains intact.
bad=bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb
cp -a "$LWS_DEPLOY_ROOT/releases/$sha" "$LWS_DEPLOY_ROOT/releases/$bad"
printf '%s\n' "$bad" > "$LWS_DEPLOY_ROOT/releases/$bad/REVISION"
printf '%s\n' "$bad" > "$LWS_DEPLOY_ROOT/staged-sha"
touch "$LWS_DEPLOY_ROOT/fail-schema"
if bash deployment/activate-release.sh apply "$bad" --confirm-restore-tested; then echo 'Failure unexpectedly accepted' >&2; exit 1; fi
test -f "$live/src/old.php"
test ! -e "$live/src/new.php"
test "$(cat "$LWS_DEPLOY_ROOT/active-sha")" = legacy
test ! -e "$live/public/maintenance.on"
test ! -e "$LWS_DEPLOY_ROOT/activation.lock"
# A different candidate with an unknown pending migration must be rejected.
unexpected=cccccccccccccccccccccccccccccccccccccccc
cp -a "$LWS_DEPLOY_ROOT/releases/$sha" "$LWS_DEPLOY_ROOT/releases/$unexpected"
printf '%s\n' "$unexpected" > "$LWS_DEPLOY_ROOT/releases/$unexpected/REVISION"
printf '%s\n' "$unexpected" > "$LWS_DEPLOY_ROOT/staged-sha"
rm "$LWS_DEPLOY_ROOT/fail-schema"
printf '%s\n' '| DoctrineMigrations\Version20990101000000 | not migrated |' > "$LWS_DEPLOY_ROOT/pending"
if bash deployment/activate-release.sh apply "$unexpected" --confirm-restore-tested --allow-reviewed-buvette-migration; then echo 'Unexpected migration accepted' >&2; exit 1; fi
test -f "$live/src/old.php"
test ! -e "$live/src/new.php"
test ! -e "$live/public/maintenance.on"
test ! -e "$LWS_DEPLOY_ROOT/activation.lock"
echo 'Activation, migration guard and code rollback fixture passed'

test ! -e "$LWS_DEPLOY_ROOT/executed"
# Actual LWS state: previous migration recorded, only corrective migration pending.
fixed=dddddddddddddddddddddddddddddddddddddddd
cp -a "$LWS_DEPLOY_ROOT/releases/$sha" "$LWS_DEPLOY_ROOT/releases/$fixed"
printf '%s\n' "$fixed" > "$LWS_DEPLOY_ROOT/releases/$fixed/REVISION"
printf '%s\n' "$fixed" > "$LWS_DEPLOY_ROOT/staged-sha"
printf '%s\n' '| DoctrineMigrations\Version20261210233000 | not migrated |' > "$LWS_DEPLOY_ROOT/pending"
bash deployment/activate-release.sh apply "$fixed" --confirm-restore-tested --allow-reviewed-buvette-migration
grep -F 'DoctrineMigrations\Version20261210233000 --up' "$LWS_DEPLOY_ROOT/executed"
test "$(cat "$LWS_DEPLOY_ROOT/active-sha")" = "$fixed"
test ! -e "$live/public/maintenance.on"
echo 'Corrective migration authorized and activated'
