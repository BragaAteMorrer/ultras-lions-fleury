#!/usr/bin/env bash
# LWS Perso allows one scheduled job. Run finite jobs serially, never in parallel with deployment.
set -euo pipefail
umask 077
export PATH=/usr/local/bin:/usr/bin:/bin
root="${LWS_DEPLOY_ROOT:-/home/deployment}"
php="${LWS_PHP_BIN:-/usr/base/opt/php8.4/bin/php}"
mkdir "$root/dispatcher.lock" 2>/dev/null || exit 0
trap 'rmdir "$root/dispatcher.lock"' EXIT
trap 'exit 1' HUP INT TERM
rc=0
if [[ -f "$root/auto-enabled" && "$(cat "$root/auto-enabled")" == enabled ]]; then
    bash "$root/auto-deploy.sh" || rc=$?
else
    bash "$root/stage-release.sh" || rc=$?
fi
# Explicit opt-in; a disabled or failed deployment must not silently enable emails.
if [[ -f "$root/business-enabled" && "$(cat "$root/business-enabled")" == enabled ]]; then
    bash "$root/run-business-cron.sh" "$php" bin/console app:checkout-emails:send --env=prod --no-interaction || rc=$?
    bash "$root/run-business-cron.sh" "$php" bin/console app:buvette:send-reports --env=prod --no-interaction || rc=$?
fi
if (( rc != 0 )); then printf 'Dispatcher failed (%s) at %s\n' "$rc" "$(date)" >&2; fi
exit "$rc"
