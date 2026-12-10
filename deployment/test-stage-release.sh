#!/usr/bin/env bash
set -euo pipefail
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
export FIXTURE="$tmp/fixture"
export LWS_DEPLOY_ROOT="$tmp/deployment"
export LWS_PHP_BIN="$(command -v php)"
export LWS_CURL_BIN="$tmp/mock-curl"
mkdir -p "$FIXTURE/tree/backend/vendor"
sha=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa
printf '%s\n' "$sha" > "$FIXTURE/tree/REVISION"
touch "$FIXTURE/tree/backend/vendor/autoload.php"
printf '{"tag_name":"production-%s","draft":false,"prerelease":false}\n' "$sha" > "$FIXTURE/release.json"
tar -czf "$FIXTURE/ultras-lions-production.tar.gz" -C "$FIXTURE/tree" .
(cd "$FIXTURE" && sha256sum ultras-lions-production.tar.gz > ultras-lions-production.tar.gz.sha256)
cat > "$LWS_CURL_BIN" <<'MOCK'
#!/usr/bin/env bash
set -eu
while [ "$#" -gt 0 ]; do
  case "$1" in
    https://*) url="$1"; shift ;;
    -o) output="$2"; shift 2 ;;
    *) shift ;;
  esac
done
case "$url" in
  */releases/latest) file=release.json ;;
  */ultras-lions-production.tar.gz.sha256) file=ultras-lions-production.tar.gz.sha256 ;;
  */ultras-lions-production.tar.gz) file=ultras-lions-production.tar.gz ;;
  *) exit 1 ;;
esac
cp "$FIXTURE/$file" "$output"
MOCK
chmod 700 "$LWS_CURL_BIN"
bash deployment/stage-release.sh
test "$(cat "$LWS_DEPLOY_ROOT/staged-sha")" = "$sha"
test -f "$LWS_DEPLOY_ROOT/releases/$sha/backend/vendor/autoload.php"
rm "$LWS_DEPLOY_ROOT/staged-sha"
bash deployment/stage-release.sh
test "$(cat "$LWS_DEPLOY_ROOT/staged-sha")" = "$sha"
bad=bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb
printf '{"tag_name":"production-%s"}\n' "$bad" > "$FIXTURE/release.json"
printf 'invalid digest\n' > "$FIXTURE/ultras-lions-production.tar.gz.sha256"
if bash deployment/stage-release.sh; then echo 'Corrupt artifact accepted' >&2; exit 1; fi
test ! -e "$LWS_DEPLOY_ROOT/releases/$bad"
test ! -e "$LWS_DEPLOY_ROOT/stage.lock"
test "$(cat "$LWS_DEPLOY_ROOT/staged-sha")" = "$sha"
echo 'Staging tests passed'
