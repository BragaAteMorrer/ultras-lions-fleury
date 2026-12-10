#!/usr/bin/env bash
# Read-only comparison: never modifies the live site or its database.
set -euo pipefail
umask 077
export PATH=/usr/local/bin:/usr/bin:/bin
root=/home/deployment
live=/home/htdocs/backend
sha="${1:-}"
[[ "$sha" =~ ^[0-9a-f]{40}$ ]] || { echo 'Pass the exact staged commit SHA' >&2; exit 2; }
candidate="$root/releases/$sha/backend"
[ "$(cat "$root/releases/$sha/REVISION")" = "$sha" ]
[ -f "$candidate/vendor/autoload.php" ]
[ -f "$live/.env" ]
[ ! -e "$candidate/.env" ] && [ ! -e "$candidate/public/uploads" ]
echo "Candidate $sha"
echo 'Synchronization statistics (dry-run only, not an activation command):'
for dir in assets bin config migrations src templates translations vendor; do
    echo "===== $dir ====="
    [ -d "$candidate/$dir" ] && [ -d "$live/$dir" ]
    rsync -an --stats --delete --exclude='/secrets/' --exclude='/Version20261014155937.php' "$candidate/$dir/" "$live/$dir/"
done
echo 'Managed root files: composer.json composer.lock importmap.php symfony.lock public/index.php'
echo 'Preserved: .env*, public/uploads, maintenance files, var, production .htaccess, historical migration, secrets'
echo 'Database migrations and production activation require separate approval and an isolated restore test.'
