#!/usr/bin/env bash
# Explicitly approved activation, or code-only rollback. Never invoked by staging cron.
set -Eeuo pipefail
umask 077
export PATH=/usr/local/bin:/usr/bin:/bin
root="${LWS_DEPLOY_ROOT:-/home/deployment}"
live="${LWS_LIVE_ROOT:-/home/htdocs}"
backups="${LWS_BACKUP_ROOT:-/home/backups}"
php="${LWS_PHP_BIN:-/usr/base/opt/php8.4/bin/php}"
curl_bin="${LWS_CURL_BIN:-/usr/bin/curl}"
url=https://ultraslions-fleury.fr/
app="$live/backend"
mode="${1:-}"
sha="${2:-}"
[[ "$mode" == apply || "$mode" == rollback ]] && [[ "$sha" =~ ^[0-9a-f]{40}$ ]] || { echo 'Usage: activate-release.sh apply SHA --confirm-restore-tested [--allow-reviewed-buvette-migration] | rollback SHA --confirm-code-only' >&2; exit 2; }
migration=0
if [[ "$mode" == apply ]]; then
    [[ "${3:-}" == --confirm-restore-tested ]] || exit 2
    if [[ "${4:-}" == --allow-reviewed-buvette-migration ]]; then migration=1; elif [[ -n "${4:-}" ]]; then exit 2; fi
    [ "$#" -le 4 ] || exit 2
else
    [[ "${3:-}" == --confirm-code-only && "$#" -eq 3 ]] || exit 2
fi
dirs=(assets bin config migrations src templates translations vendor public/assets public/bundles)
files=(composer.json composer.lock importmap.php symfony.lock public/index.php)
candidate="$root/releases/$sha/backend"
snap="$root/rollback/$sha"
flag="$app/public/maintenance.on"
mkdir -p "$root/rollback"
[[ -d "$app" && -f "$app/.env" && -f "$app/public/maintenance.html" && -f "$live/.htaccess" && -x "$php" ]]
[[ ! -e "$flag" && ! -L "$flag" ]] || { echo 'Maintenance is already active; review manually.' >&2; exit 1; }
for p in "${dirs[@]}" "${files[@]}"; do
    [[ ! -L "$app/$p" ]] || { echo "Refusing symlink target: $p" >&2; exit 1; }
done
mkdir "$root/activation.lock" || { echo 'Activation is locked' >&2; exit 1; }
owned_flag=0
changed=0
success=0
console() { (cd "$app" && APP_ENV=prod APP_DEBUG=0 "$php" bin/console "$@" --env=prod --no-interaction --no-ansi); }
status() { "$curl_bin" --silent --show-error --connect-timeout 8 --max-time 20 --proto '=https' -H 'Cache-Control: no-cache' -o /dev/null -w '%{http_code}' "${url}?deployment_check=$(date +%s)"; }
sync_dir() {
    local from="$1" to="$2" p="$3" phase="$4"
    local args=(-a --delete)
    [[ "$p" == config ]] && args+=(--exclude='/secrets/')
    [[ "$p" == migrations ]] && args+=(--exclude='/Version20261014155937.php' --include='/*.php' --exclude='*')
    if [[ "$phase" == deploy ]]; then args+=(--chmod=go+rX,go-w); fi
    mkdir -p "$to/$p" || return 1
    if [[ -d "$from/$p" ]]; then rsync "${args[@]}" "$from/$p/" "$to/$p/"; else
        local empty
        empty="$root/activation.lock/empty"
        mkdir -m 700 "$empty" || return 1
        if ! rsync "${args[@]}" "$empty/" "$to/$p/"; then rmdir "$empty"; return 1; fi
        rmdir "$empty" || return 1
    fi
}
copy_code() {
    local from="$1" to="$2" phase="$3" p
    for p in "${dirs[@]}"; do sync_dir "$from" "$to" "$p" "$phase" || return 1; done
    for p in "${files[@]}"; do
        if [[ "$phase" == deploy ]]; then rsync -a --chmod=go+rX,go-w "$from/$p" "$to/$p" || return 1
        else rsync -a "$from/$p" "$to/$p" || return 1; fi
    done
}
warm() { console cache:clear --no-warmup && console cache:warmup && console about; }
enter_maintenance() {
    (set -o noclobber; : > "$flag") || return 1
    owned_flag=1
    chmod 644 "$flag" || return 1
    [[ "$(status)" == 503 ]] || { echo 'Maintenance HTTP 503 not confirmed' >&2; return 1; }
}
leave_maintenance() { rm -f "$flag" || return 1; owned_flag=0; }
record_active() {
    printf '%s\n' "$1" > "$root/active-sha.tmp" || return 1
    mv "$root/active-sha.tmp" "$root/active-sha"
}
restore_code() {
    [[ -f "$snap/READY" && -f "$snap/previous-sha" ]] || return 1
    copy_code "$snap/backend" "$app" restore && warm || return 1
    record_active "$(cat "$snap/previous-sha")"
}
cleanup() {
    local rc=$?
    trap - EXIT HUP INT TERM
    set +e
    if [[ "$success" == 0 ]]; then
        if [[ "$mode" == apply && "$changed" == 1 ]]; then
            echo 'Activation failed; restoring previous code (no SQL down migration).' >&2
            if [[ "$owned_flag" == 0 ]]; then enter_maintenance || { echo 'Cannot reenter maintenance; manual intervention required.' >&2; exit 1; }; fi
            if restore_code; then
                if ! leave_maintenance; then echo 'Cannot leave maintenance after rollback.' >&2;
                elif [[ "$(status)" != 200 ]]; then enter_maintenance; echo 'Rollback HTTP check failed; maintenance retained.' >&2; fi
            else
                echo 'Code rollback failed; maintenance retained.' >&2
            fi
        elif [[ "$mode" == rollback && "$changed" == 1 ]]; then
            echo 'Rollback failed; maintenance retained. Use verified private snapshot.' >&2
        elif [[ "$owned_flag" == 1 ]]; then
            leave_maintenance
        fi
    fi
    # Retain lock when maintenance remains active after a failed mutation.
    if [[ "$owned_flag" == 1 && "$changed" == 1 && "$success" == 0 ]]; then
        echo 'Activation lock retained; inspect before retrying.' >&2
    else
        rmdir "$root/activation.lock" 2>/dev/null || true
    fi
    exit "$rc"
}
trap cleanup EXIT
trap 'exit 1' HUP INT TERM
[[ "$(status)" == 200 ]] || { echo 'Live HTTP baseline is not 200' >&2; exit 1; }
if [[ "$mode" == rollback ]]; then
    [[ -f "$root/active-sha" && "$(cat "$root/active-sha")" == "$sha" && -f "$snap/READY" ]]
    enter_maintenance
    changed=1
    restore_code
    leave_maintenance
    if [[ "$(status)" != 200 ]]; then enter_maintenance; exit 1; fi
    success=1
    echo 'Code rollback complete. Database unchanged.'
    exit 0
fi
[[ -f "$root/staged-sha" && "$(cat "$root/staged-sha")" == "$sha" && "$(cat "$root/releases/$sha/REVISION")" == "$sha" ]]
[[ ! -e "$snap" && ! -e "$candidate/.env" && ! -e "$candidate/public/uploads" && -f "$candidate/vendor/autoload.php" ]]
[[ ! -f "$root/active-sha" || "$(cat "$root/active-sha")" != "$sha" ]]
for p in "${dirs[@]}"; do
    [[ "$p" == public/bundles || -d "$candidate/$p" ]] || { echo "Missing candidate directory: $p" >&2; exit 1; }
done
for p in "${files[@]}"; do [[ -f "$candidate/$p" && -f "$app/$p" ]]; done
[[ -f "$app/migrations/Version20261014155937.php" ]] || { echo 'Missing historical LWS migration' >&2; exit 1; }
enter_maintenance
# The operator must also pause any separate jobs/workers before invocation.
result=$(bash "$root/backup-production.sh" --confirm-backup)
printf '%s\n' "$result"
backup_path=$(printf '%s\n' "$result" | sed -n 's/^Backup saved: //p' | tail -n 1)
[[ "$backup_path" == "$backups"/snapshot-* && -d "$backup_path" && -f "$backup_path/SHA256SUMS" ]]
(cd "$backup_path" && sha256sum -c SHA256SUMS)
mkdir "$snap"
mkdir "$snap/backend"
copy_code "$app" "$snap/backend" snapshot
if [[ -f "$root/active-sha" ]]; then cp "$root/active-sha" "$snap/previous-sha"; else printf 'legacy\n' > "$snap/previous-sha"; fi
printf '%s\n' "$backup_path" > "$snap/backup-path"
touch "$snap/READY"
changed=1
copy_code "$candidate" "$app" deploy
warm
if ! console doctrine:migrations:up-to-date; then
    [[ "$migration" == 1 ]] || { echo 'Pending migrations: explicit review required.' >&2; exit 1; }
    listing=$(console doctrine:migrations:list)
    pending=()
    while IFS= read -r line; do
        [[ "$line" == *'not migrated'* ]] || continue
        case "$line" in
            *'DoctrineMigrations\Version20261019115000 '*) pending+=('DoctrineMigrations\Version20261019115000') ;;
            *'DoctrineMigrations\Version20261210233000 '*) pending+=('DoctrineMigrations\Version20261210233000') ;;
            *) echo 'Unexpected pending migration; refusing DDL.' >&2; exit 1 ;;
        esac
    done <<< "$listing"
    case "${pending[*]}" in
        'DoctrineMigrations\Version20261210233000'|'DoctrineMigrations\Version20261019115000 DoctrineMigrations\Version20261210233000'|'DoctrineMigrations\Version20261019115000') ;;
        *) echo 'Unexpected pending migration set; refusing DDL.' >&2; exit 1 ;;
    esac
    for version in "${pending[@]}"; do
        console doctrine:migrations:execute "$version" --up
    done
    console doctrine:migrations:up-to-date
fi
console doctrine:schema:validate
leave_maintenance
[[ "$(status)" == 200 ]]
record_active "$sha"
success=1
printf 'Activated %s; code rollback snapshot: %s\n' "$sha" "$snap"
