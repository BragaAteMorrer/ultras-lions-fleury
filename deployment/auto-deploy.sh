#!/usr/bin/env bash
# Opt-in automation for tested, forward-only, code-only releases.
set -euo pipefail
umask 077
export PATH=/usr/local/bin:/usr/bin:/bin
root="${LWS_DEPLOY_ROOT:-/home/deployment}"
live="${LWS_LIVE_ROOT:-/home/htdocs}"
backups="${LWS_BACKUP_ROOT:-/home/backups}"
php="${LWS_PHP_BIN:-/usr/base/opt/php8.4/bin/php}"
[[ -f "$root/auto-enabled" && "$(cat "$root/auto-enabled")" == enabled ]] || exit 0
mkdir "$root/auto.lock" 2>/dev/null || exit 0
owned_work=0
cleanup() {
    if [[ "$owned_work" == 1 ]]; then rmdir "$root/work.lock"; fi
    rmdir "$root/auto.lock"
}
trap cleanup EXIT
trap 'exit 1' HUP INT TERM
bash "$root/stage-release.sh"
[[ -f "$root/active-sha" && -f "$root/staged-sha" ]] || exit 1
active=$(cat "$root/active-sha")
sha=$(cat "$root/staged-sha")
[[ "$active" =~ ^[0-9a-f]{40}$ && "$sha" =~ ^[0-9a-f]{40}$ ]] || exit 1
[[ "$sha" != "$active" ]] || exit 0
[[ ! -e "$root/rollback/$sha" && ! -e "$root/auto-attempts/$sha" ]] || exit 0
[[ ! -e "$root/activation.lock" && ! -e "$live/backend/public/maintenance.on" ]] || exit 0
mkdir "$root/work.lock" 2>/dev/null || exit 0
owned_work=1
[[ "$(cat "$root/active-sha")" == "$active" && "$(cat "$root/staged-sha")" == "$sha" ]] || exit 0
mkdir -p "$root/auto-attempts"
attempt="$root/auto-attempts/$sha"
# Do not replay old releases or deploy candidates outside main history.
git -C "$live" fetch --no-tags https://github.com/BragaAteMorrer/ultras-lions-fleury.git refs/heads/main
if ! git -C "$live" merge-base --is-ancestor "$active" "$sha" ||
   ! git -C "$live" merge-base --is-ancestor "$sha" FETCH_HEAD; then
    echo 'Blocked: candidate is not a forward main release.' > "$attempt"
    exit 1
fi
# All migration additions, removals or edits require manual approval.
if ! "$php" -r '
function hashes(string $dir): array {
    if (!is_dir($dir)) throw new RuntimeException("Migration directory missing");
    $files = glob($dir."/*.php");
    if (!$files) throw new RuntimeException("No migration files");
    $result = [];
    foreach ($files as $file) {
        $name = basename($file);
        if ($name === "Version20261014155937.php") continue;
        $result[$name] = hash_file("sha256", $file);
    }
    ksort($result); return $result;
}
exit(hashes($argv[1]) === hashes($argv[2]) && hashes($argv[2]) === hashes($argv[3]) ? 0 : 1);
' "$root/releases/$active/backend/migrations" "$live/backend/migrations" "$root/releases/$sha/backend/migrations"; then
    echo 'Blocked: migration files changed; manual review required.' > "$attempt"
    echo "Manual migration review required: $sha"
    exit 0
fi
# Never silently delete private backups or rollback points. Stop before unbounded growth.
shopt -s nullglob
snapshots=("$backups"/snapshot-*)
if (( ${#snapshots[@]} >= 8 )); then
    echo 'Automatic activation paused: eight backup snapshots retained; review quota and archive old backups.'
    exit 0
fi
printf 'Started %s\n' "$(date)" > "$attempt"
# No migration authorization flag is passed. Unexpected DB changes still block activation.
if bash "$root/activate-release.sh" apply "$sha" --confirm-restore-tested; then
    printf 'Success %s\n' "$(date)" >> "$attempt"
else
    rc=$?
    printf 'Failed (%s) %s; manual review required\n' "$rc" "$(date)" >> "$attempt"
    exit "$rc"
fi
