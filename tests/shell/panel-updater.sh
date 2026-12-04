#!/usr/bin/env bash
# Runs the host updater end-to-end with a fake Docker CLI; no root or services.
set -euo pipefail

root="$(cd -- "$(dirname -- "$0")/../.." && pwd -P)"
temp="$(mktemp -d)"
trap 'rm -rf -- "$temp"' EXIT
export SERVEROS_DIR="$temp/install"
export MOCK_DIR="$temp"
export PATH="$temp/bin:$PATH"
mkdir -p "$SERVEROS_DIR" "$temp/bin" "$temp/cron"

# Even if a maintainer runs this as root, cron writes stay inside the fixture.
sed 's|^CRON=/etc/cron.d/serveros-panel$|CRON="$MOCK_DIR/cron/serveros-panel"|' \
    "$root/docker/self-hosted/serveros-panel" > "$temp/bin/serveros-panel"
chmod +x "$temp/bin/serveros-panel"
cp "$temp/bin/serveros-panel" "$temp/image-helper"
printf '%s\n' 'existing compose' > "$SERVEROS_DIR/compose.yaml"

cat > "$temp/bin/docker" <<'MOCK'
#!/usr/bin/env bash
set -euo pipefail
printf '%s\n' "$*" >> "$MOCK_DIR/calls"
case "$*" in
    *"php artisan panel:update-claim"*) [ ! -f "$MOCK_DIR/claim" ] || cat "$MOCK_DIR/claim" ;;
    *"php artisan panel:check-updates --available-version"*) cat "$MOCK_DIR/release" ;;
    *" pg_dump "*) printf '%s\n' 'database backup' ;;
    *" tar czf "*) printf '%s\n' 'storage backup' ;;
    "run --rm --entrypoint cat "*"/compose.yaml") printf '%s\n' 'new compose' ;;
    "run --rm --entrypoint cat "*"/serveros-panel") cat "$MOCK_DIR/image-helper" ;;
    "pull "*) [ ! -f "$MOCK_DIR/fail-pull" ] ;;
    *" cat /app/VERSION") cat "$MOCK_DIR/release" ;;
    *)
        if [[ "$*" == compose*' pull' ]]; then
            [[ "${SERVEROS_IMAGE:-}" == ghcr.io/noriwanne/community-panel:* ]]
        fi
        ;;
esac
MOCK
chmod +x "$temp/bin/docker"

script="$temp/bin/serveros-panel"
file="$SERVEROS_DIR/.env"
calls="$temp/calls"
printf '%s\n' 'SERVEROS_IMAGE=ghcr.io/noriwanne/community-panel:1.0.0' > "$file"
printf '%s\n' 1.1.0 > "$temp/release"

# Without host opt-in and without a dashboard request, nothing is pulled.
"$script" updater
if grep -Eq '^(pull |.*panel:check-updates)' "$calls"; then
    echo 'Found an update without opt-in or a dashboard request' >&2
    exit 1
fi

# A failed exact pull doesn't alter the selection or the current compose file.
touch "$temp/fail-pull"
if "$script" upgrade 1.1.0; then echo 'Expected pull to fail' >&2; exit 1; fi
grep -Fxq 'SERVEROS_IMAGE=ghcr.io/noriwanne/community-panel:1.0.0' "$file"
grep -Fxq 'existing compose' "$SERVEROS_DIR/compose.yaml"
rm "$temp/fail-pull"

# Dashboard-selected version is used, not whatever latest references.
printf '%s\n' '7 1.1.0' > "$temp/claim"
"$script" updater
grep -Fxq 'pull ghcr.io/noriwanne/community-panel:1.1.0' "$calls"
grep -Fq 'panel:update-finished 7' "$calls"
grep -Fxq 'SERVEROS_IMAGE=ghcr.io/noriwanne/community-panel:1.1.0' "$file"
rm "$temp/claim"

# A forced feed override can't quietly take over unattended updates.
printf '%s\n' 'SERVEROS_AUTO_UPDATE=true' 'SERVEROS_UPDATE_FEED_URL=https://other.example/releases/latest' >> "$file"
"$script" updater
if grep -Fq 'panel:check-updates --available-version' "$calls"; then
    echo 'Checked a foreign release feed' >&2
    exit 1
fi

# An opted-in host backs up and installs the fork's exact released version
# only once per hour.
sed -i '/^SERVEROS_UPDATE_FEED_URL=/d' "$file"
printf '%s\n' 1.2.0 > "$temp/release"
"$script" updater
"$script" updater
[ "$(grep -Fc 'panel:check-updates --available-version' "$calls")" = 1 ]
grep -Fxq 'SERVEROS_IMAGE=ghcr.io/noriwanne/community-panel:1.2.0' "$file"
grep -Fxq 'new compose' "$SERVEROS_DIR/compose.yaml"
find "$SERVEROS_DIR/backups" -name database.dump | grep -q .
printf '%s\n' 'Host updater smoke test passed.'
