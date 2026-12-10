#!/usr/bin/env bash
set -euo pipefail
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
export LWS_DEPLOY_ROOT="$tmp/root" LWS_LIVE_ROOT="$tmp/live" LWS_BACKUP_ROOT="$tmp/backups" LWS_PHP_BIN="$(command -v php)"
root="$LWS_DEPLOY_ROOT"
live="$LWS_LIVE_ROOT"
mkdir -p "$root" "$live/backend/migrations" "$LWS_BACKUP_ROOT"
git init -q "$live"
git -C "$live" -c user.name=test -c user.email=test@example.test commit --allow-empty -qm old
active=$(git -C "$live" rev-parse HEAD)
git -C "$live" -c user.name=test -c user.email=test@example.test commit --allow-empty -qm new
sha=$(git -C "$live" rev-parse HEAD)
# Rewrite only this public fetch URL into a disposable local repository.
git -C "$live" config url."$live".insteadOf https://github.com/BragaAteMorrer/ultras-lions-fleury.git
git -C "$live" branch main "$sha" 2>/dev/null || git -C "$live" branch -f main "$sha"
for rev in "$active" "$sha"; do mkdir -p "$root/releases/$rev/backend/migrations"; echo fixture > "$root/releases/$rev/backend/migrations/Version1.php"; done
cp "$root/releases/$active/backend/migrations/Version1.php" "$live/backend/migrations/"
echo "$active" > "$root/active-sha"
echo "$sha" > "$root/staged-sha"
printf '#!/usr/bin/env bash\nexit 0\n' > "$root/stage-release.sh"
cat > "$root/activate-release.sh" <<'ACT'
#!/usr/bin/env bash
set -eu
[[ "$#" == 3 && "$1" == apply && "$3" == --confirm-restore-tested ]]
echo "$2" >> "$LWS_DEPLOY_ROOT/calls"
echo "$2" > "$LWS_DEPLOY_ROOT/active-sha"
ACT
bash deployment/auto-deploy.sh
test ! -e "$root/calls"
echo enabled > "$root/auto-enabled"
mkdir "$root/work.lock"
bash deployment/auto-deploy.sh
test ! -e "$root/calls"
rmdir "$root/work.lock"
bash deployment/auto-deploy.sh
test "$(cat "$root/active-sha")" = "$sha"
bash deployment/auto-deploy.sh
test "$(cat "$root/calls")" = "$sha"
git -C "$live" -c user.name=test -c user.email=test@example.test commit --allow-empty -qm migration
next=$(git -C "$live" rev-parse HEAD)
git -C "$live" branch -f main "$next" 2>/dev/null || true
mkdir -p "$root/releases/$next/backend/migrations"
echo changed > "$root/releases/$next/backend/migrations/Version1.php"
echo "$next" > "$root/staged-sha"
bash deployment/auto-deploy.sh
grep -q 'migration files changed' "$root/auto-attempts/$next"
test "$(cat "$root/active-sha")" = "$sha"
bash deployment/run-business-cron.sh touch "$root/worker-ran"
test -f "$root/worker-ran"
rm "$root/worker-ran"
mkdir "$root/work.lock"
bash deployment/run-business-cron.sh touch "$root/worker-ran"
test ! -e "$root/worker-ran"
rmdir "$root/work.lock"
echo 'Opt-in, worker coordination, code-only activation and migration guard passed'
