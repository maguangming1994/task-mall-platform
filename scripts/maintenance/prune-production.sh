#!/usr/bin/env bash

set -Eeuo pipefail

KEEP_RELEASES=${KEEP_RELEASES:-3}
KEEP_BACKUPS=${KEEP_BACKUPS:-3}
RELEASES_DIR=${RELEASES_DIR:-/www/wwwroot/task-mall-releases}
CURRENT_LINK=${CURRENT_LINK:-/www/wwwroot/task-mall-current}
BACKUP_DIR=${BACKUP_DIR:-/www/backups/task-mall}
APP_DIR=${APP_DIR:-/www/wwwroot/task-mall-platform}
DRY_RUN=${DRY_RUN:-false}

log() {
  printf '[prune] %s\n' "$*"
}

remove_path() {
  if [ "$DRY_RUN" = "true" ]; then
    log "would remove $*"
  else
    rm -rf -- "$@"
  fi
}

KEEP_VERSIONS=()

add_keep() {
  local version=$1
  local kept

  [ -n "$version" ] || return 0
  [[ "$version" =~ ^[0-9a-f]{40}$ ]] || return 0
  for kept in "${KEEP_VERSIONS[@]}"; do
    [ "$kept" = "$version" ] && return 0
  done
  KEEP_VERSIONS+=("$version")
}

is_keep_version() {
  local version=$1
  local kept

  for kept in "${KEEP_VERSIONS[@]}"; do
    [ "$kept" = "$version" ] && return 0
  done
  return 1
}

add_keep "${RELEASE_VERSION:-}"
if [ -L "$CURRENT_LINK" ]; then
  add_keep "$(basename "$(readlink -f "$CURRENT_LINK")")"
fi

release_dirs=()
if [ -d "$RELEASES_DIR" ]; then
  mapfile -t release_dirs < <(
    find "$RELEASES_DIR" -mindepth 1 -maxdepth 1 -type d -printf '%T@ %p\n' 2>/dev/null \
      | sort -rn | awk '{print $2}'
  )
fi

if [ ${#release_dirs[@]} -gt 0 ]; then
  for dir in "${release_dirs[@]}"; do
    [ ${#KEEP_VERSIONS[@]} -ge "$KEEP_RELEASES" ] && break
    add_keep "$(basename "$dir")"
  done

  deleted_releases=0
  for dir in "${release_dirs[@]}"; do
    version=$(basename "$dir")
    [[ "$version" =~ ^[0-9a-f]{40}$ ]] || continue
    is_keep_version "$version" && continue
    remove_path "$dir"
    deleted_releases=$((deleted_releases + 1))
  done
  log "release_dirs_deleted=$deleted_releases"
fi

if [ -d "$APP_DIR/.git" ] && [ "$DRY_RUN" != "true" ]; then
  git -C "$APP_DIR" worktree prune || true
fi

if [ -d "$BACKUP_DIR" ]; then
  mapfile -t backups < <(
    find "$BACKUP_DIR" -maxdepth 1 -type f -name 'pre-deploy-*.dump' -printf '%T@ %p\n' 2>/dev/null \
      | sort -rn | awk '{print $2}'
  )
  index=0
  for backup in "${backups[@]}"; do
    index=$((index + 1))
    [ "$index" -le "$KEEP_BACKUPS" ] && continue
    remove_path "$backup" "$backup.sha256"
  done
fi

for repo in \
  task-mall-api \
  task-mall-web \
  ccr.ccs.tencentyun.com/task-mall-platform/task-mall-release-api \
  ccr.ccs.tencentyun.com/task-mall-platform/task-mall-release-web; do
  while IFS= read -r image; do
    [ -n "$image" ] || continue
    version=${image##*:}
    [[ "$version" =~ ^[0-9a-f]{40}$ ]] || continue
    is_keep_version "$version" && continue
    if [ "$DRY_RUN" = "true" ]; then
      log "would remove image $image"
    else
      docker rmi "$image" >/dev/null 2>&1 || log "skip image in use: $image"
    fi
  done < <(docker images --format '{{.Repository}}:{{.Tag}}' "$repo" 2>/dev/null || true)
done

if [ "$DRY_RUN" != "true" ]; then
  docker image prune -f >/dev/null 2>&1 || true
fi

log "kept_versions=${KEEP_VERSIONS[*]}"
df -h /www | tail -n 1
