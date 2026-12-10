#!/usr/bin/env bash
# Stage a published CI candidate privately. Does NOT deploy or access production DB.
set -euo pipefail
umask 077
export PATH=/usr/local/bin:/usr/bin:/bin
root=/home/deployment
php=/usr/base/opt/php8.4/bin/php
repo=BragaAteMorrer/ultras-lions-fleury
mkdir -p "$root/releases"
if ! mkdir "$root/stage.lock" 2>/dev/null; then exit 0; fi
tmp="$root/stage.lock/download"
cleanup() { rm -rf "$root/stage.lock"; }
trap cleanup EXIT
trap 'exit 1' HUP INT TERM
mkdir "$tmp"
fetch() { curl --fail --silent --show-error --location --proto '=https' --proto-redir '=https' --connect-timeout 10 --max-time "$1" "$2" -o "$3"; }
fetch 20 "https://api.github.com/repos/$repo/releases/latest" "$tmp/release.json"
tag=$("$php" -r '$j=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR); if(!empty($j["draft"])||!empty($j["prerelease"])) exit(1); echo $j["tag_name"]??"";' "$tmp/release.json")
[[ "$tag" =~ ^production-([0-9a-f]{40})$ ]] || exit 0
sha="${BASH_REMATCH[1]}"
dest="$root/releases/$sha"
if [ -f "$dest/REVISION" ] && [ "$(cat "$dest/REVISION")" = "$sha" ]; then exit 0; fi
[ ! -e "$dest" ] || { echo "Incomplete candidate exists: $sha" >&2; exit 1; }
url="https://github.com/$repo/releases/download/$tag"
fetch 20 "$url/ultras-lions-production.tar.gz.sha256" "$tmp/checksum"
fetch 120 "$url/ultras-lions-production.tar.gz" "$tmp/package"
"$php" -r '$s=trim(file_get_contents($argv[1])); if(!preg_match("/^([a-f0-9]{64})  ultras-lions-production\\.tar\\.gz$/D",$s,$m)||!hash_equals($m[1],hash_file("sha256",$argv[2]))) {fwrite(STDERR,"Checksum mismatch\n"); exit(1);}' "$tmp/checksum" "$tmp/package"
mkdir "$tmp/unpacked"
tar -xzf "$tmp/package" -C "$tmp/unpacked" --no-same-owner --no-same-permissions
[ "$(cat "$tmp/unpacked/REVISION")" = "$sha" ]
[ -f "$tmp/unpacked/backend/vendor/autoload.php" ]
[ ! -e "$tmp/unpacked/backend/.env" ]
[ ! -e "$tmp/unpacked/backend/public/uploads" ]
mv "$tmp/unpacked" "$dest"
printf '%s\n' "$sha" > "$root/staged-sha.tmp"
mv "$root/staged-sha.tmp" "$root/staged-sha"
printf 'Staged %s at %s; live site untouched\n' "$sha" "$(date)"
