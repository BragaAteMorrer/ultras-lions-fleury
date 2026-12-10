#!/usr/bin/env bash
# Wrap every independent finite business cron before enabling automatic deployment.
set -euo pipefail
umask 077
root="${LWS_DEPLOY_ROOT:-/home/deployment}"
live="${LWS_LIVE_ROOT:-/home/htdocs}"
[[ "$#" -gt 0 ]] || exit 2
mkdir "$root/work.lock" 2>/dev/null || exit 0
trap 'rmdir "$root/work.lock"' EXIT
trap 'exit 1' HUP INT TERM
[[ ! -e "$root/activation.lock" && ! -e "$live/backend/public/maintenance.on" ]] || exit 0
cd "$live/backend"
APP_ENV=prod APP_DEBUG=0 "$@"
