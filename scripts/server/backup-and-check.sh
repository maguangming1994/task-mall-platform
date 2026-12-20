#!/bin/sh
# Standalone backup for an existing task-mall production stack. No deployment.
set -eu
umask 077
expected=${1:?Pass the full SHA from release.json}
root=/www/wwwroot/task-mall-platform
dest=/www/backups/task-mall
exec 9>>/var/lock/task-mall-production-deploy.lock
flock -n 9 || { echo 'Production operation already running' >&2; exit 1; }

dir=$root
if [ -f "$root/.git/task-mall-production-release" ]; then
    recorded=$(cat "$root/.git/task-mall-production-release")
    [ "$recorded" = "$expected" ] || { echo 'Release record changed' >&2; exit 1; }
    dir="/www/wwwroot/task-mall-releases/$recorded"
fi
RELEASE_VERSION=$(git -C "$dir" rev-parse HEAD)
[ "$RELEASE_VERSION" = "$expected" ] || { echo 'Unexpected release' >&2; exit 1; }
export RELEASE_VERSION
export PRODUCTION_ENV_FILE="$root/infra/.env.preview"
compose() {
    docker compose --env-file "$PRODUCTION_ENV_FILE" -f "$dir/infra/compose.production.yaml" "$@"
}
compose config --quiet
api=$(compose ps -q api)
[ -n "$api" ] && [ "$(docker inspect --format '{{.Image}}' "$api")" = "$(docker image inspect --format '{{.Id}}' "task-mall-api:$expected")" ] ||
    { echo 'Unexpected running API image' >&2; exit 1; }
printf 'Release %s\n' "$RELEASE_VERSION"
compose exec -T postgres sh -ec '
    export PGPASSWORD="$POSTGRES_PASSWORD" PGOPTIONS="-c default_transaction_read_only=on"
    exec psql -X -w -At -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"
' <<'SQL'
SELECT count(*) FROM migrations;
SELECT migration, batch FROM migrations WHERE migration >= '2026_12_15' ORDER BY migration;
SQL

mkdir -p "$dest"
free=$(df -Pk "$dest" | awk 'END {print $4}')
[ "$free" -ge 5242880 ] || { echo 'Insufficient backup space' >&2; exit 1; }
tmp=$(mktemp "$dest/.preflight.XXXXXXXX")
trap 'rm -f -- "$tmp"' EXIT
compose exec -T postgres sh -ec '
    export PGPASSWORD="$POSTGRES_PASSWORD"
    exec pg_dump -w -Fc --no-owner --no-acl -U "$POSTGRES_USER" "$POSTGRES_DB"
' > "$tmp"
test -s "$tmp"
compose exec -T postgres pg_restore --list < "$tmp" >/dev/null
compose exec -T postgres pg_restore --file=- < "$tmp" >/dev/null
file="$dest/preflight-$(date -u +%Y%m%dT%H%M%SZ)-$expected.dump"
ln "$tmp" "$file"
sha256sum "$file" > "$file.sha256"
sha256sum -c "$file.sha256"
wc -c < "$file"
