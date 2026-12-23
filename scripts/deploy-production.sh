#!/usr/bin/env bash

set -Eeuo pipefail

ROOT_DIR=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
COMPOSE_FILE="$ROOT_DIR/infra/compose.production.yaml"
ENV_FILE="${PRODUCTION_ENV_FILE:-$ROOT_DIR/infra/.env.production}"
RELEASE_VERSION="${RELEASE_VERSION:-$(git -C "$ROOT_DIR" rev-parse --verify HEAD)}"
PUBLIC_BASE_URL="${PUBLIC_BASE_URL:-https://rwsc.jxgxnxs.cn}"

case "$RELEASE_VERSION" in
  *[!0-9a-f]*|'')
    echo "RELEASE_VERSION 必须是小写十六进制提交号。" >&2
    exit 1
    ;;
esac

if [ ! -f "$ENV_FILE" ]; then
  echo "缺少生产配置：$ENV_FILE" >&2
  exit 1
fi

for command_name in docker curl; do
  if ! command -v "$command_name" >/dev/null 2>&1; then
    echo "缺少命令：$command_name" >&2
    exit 1
  fi
done

export RELEASE_VERSION

compose() {
  docker compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE" "$@"
}

wait_for_url() {
  local url=$1
  local label=$2
  local attempt=0

  until curl --fail --silent --show-error --max-time 10 "$url" >/dev/null 2>&1; do
    attempt=$((attempt + 1))
    if [ "$attempt" -ge 30 ]; then
      echo "$label 健康检查未通过：$url" >&2
      return 1
    fi
    sleep 2
  done
}

verify_service() {
  local service=$1
  local container_id
  local running
  local health

  container_id=$(compose ps -q "$service")
  if [ -z "$container_id" ]; then
    echo "服务没有容器：$service" >&2
    return 1
  fi

  running=$(docker inspect --format '{{.State.Running}}' "$container_id")
  health=$(docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$container_id")
  if [ "$running" != "true" ] || { [ "$health" != "none" ] && [ "$health" != "healthy" ]; }; then
    echo "服务状态异常：$service (running=$running, health=$health)" >&2
    return 1
  fi
}

echo "[1/14] 校验生产 Compose 配置"
compose config --quiet

echo "[2/14] 拉取 GitHub 已构建的版本镜像：$RELEASE_VERSION"
bash "$ROOT_DIR/scripts/pull-production-images.sh"

echo "[3/14] 等待 PostgreSQL 与 Redis"
compose up -d --no-build --pull never --wait --wait-timeout 180 postgres redis

echo "[4/14] 执行前向数据库迁移"
compose run --rm --no-deps api php artisan migrate --force

echo "[5/14] 同步 RBAC 权限（幂等：updateOrCreate + sync）"
compose run --rm --no-deps api php artisan db:seed --class=RbacSeeder --force

echo "[6/14] 同步全局功能开关（幂等：确保全部模块 flag 存在）"
compose run --rm --no-deps api php artisan db:seed --class=ReleaseControlSeeder --force

echo "[6b/14] 审核演示账号（幂等：仅审核期创建，含闲置/任务发布权限与预算池）"
compose run --rm --no-deps api php artisan db:seed --class=ProductionReviewDemoAccountSeeder --force

echo "[6c/14] 资料共享分类（幂等：仅补齐默认分类，不注入演示资料）"
compose run --rm --no-deps api php artisan db:seed --class=MaterialSeeder --force

echo "[6d/14] 专业目录（幂等：按 code 判重，覆盖 12 个学科门类常见专业）"
compose run --rm --no-deps api php artisan db:seed --class=MajorSeeder --force

echo "[6e/14] 首页装修（幂等：按 marker 判重，版本已含则跳过）"
compose run --rm --no-deps api php artisan db:seed --class=HomeShowcaseSeeder --force

if [ -f "$ROOT_DIR/apps/api/database/data/campus_majors.json" ]; then
  echo "[6f/14] 学校—专业对照数据（同一数据快照只导入一次，限时 900 秒）"
  compose run --rm --no-deps api timeout 900 php artisan campus:majors:import --once
fi

echo "[7/14] 启用人工实名认证（幂等：目标状态已满足则跳过）"
compose run --rm --no-deps api php artisan db:seed --class=ProductionEnableIdentityVerificationSeeder --force

echo "[8/14] 同步正式法律协议（幂等：按类型+版本判重）"
compose run --rm --no-deps api php artisan db:seed --class=ProductionLegalDocumentSeeder --force

if [ "${SYNC_CAMPUS_DATA_ON_DEPLOY:-false}" = "true" ]; then
  echo "[9/14] 同步全国高校公开名录"
  compose run --rm --no-deps api php artisan campuses:sync-directory

  echo "[10/14] 转存已核验的学校校徽"
  compose run --rm --no-deps api php artisan campuses:sync-branding
else
  echo "[9-10/14] 跳过高校目录和校徽全量同步（常规发布）"
fi

if [ "${SYNC_CAMPUS_BRANDING_SUPPLEMENT_ON_DEPLOY:-true}" = "true" ] \
  && [ -f "$ROOT_DIR/apps/api/database/data/campus-emblems-supplement/manifest.json" ]; then
  echo "[11/14] 导入新增校徽包（同一清单只处理一次，限时 600 秒）"
  compose run --rm --no-deps api timeout 600 php artisan campuses:sync-branding --supplement --once
fi

echo "[12/14] 启动 API、队列、调度器和 Web"
existing_api=$(compose ps -aq api)
if [ -n "$existing_api" ]; then
  api_running=$(docker inspect --format '{{.State.Running}}' "$existing_api")
  api_health=$(docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$existing_api")
  if [ "$api_running" != "true" ] || [ "$api_health" = "unhealthy" ]; then
    echo "检测到既有 API 容器异常（running=$api_running, health=$api_health），强制重建。"
    compose up -d --no-build --pull never --no-deps --force-recreate api
  fi
fi
if ! compose up -d --no-build --pull never --remove-orphans --wait --wait-timeout 240; then
  echo "服务启动失败，输出 API 状态和最近日志。" >&2
  compose ps api || true
  compose logs --tail 120 api || true
  exit 1
fi

# 前端静态资源随 web 镜像更新，显式重建 nginx 容器，避免沿用旧容器里的旧产物。
# 必须等待健康检查通过：nginx 的 start_period 内状态是 starting，
# 若直接进入下一步校验会被误判为服务异常并触发回滚。
compose up -d --no-build --pull never --force-recreate --wait --wait-timeout 180 nginx

echo "[13/14] 生成 Laravel 生产缓存"
compose exec -T api php artisan optimize

echo "[14/14] 验证全部服务与页面"
for service in postgres redis api queue scheduler nginx; do
  verify_service "$service"
done

wait_for_url "http://127.0.0.1:8080/gateway-health" "Nginx 网关"
wait_for_url "http://127.0.0.1:8080/api/v1/health/ready" "API readiness"
wait_for_url "http://127.0.0.1:8080/" "移动端"
wait_for_url "http://127.0.0.1:8080/admin/" "管理后台"
wait_for_url "$PUBLIC_BASE_URL/api/v1/health/ready" "公网 API readiness"
wait_for_url "$PUBLIC_BASE_URL/" "公网移动端"
wait_for_url "$PUBLIC_BASE_URL/admin/" "公网管理后台"

for base_url in http://127.0.0.1:8080 "$PUBLIC_BASE_URL"; do
  release_marker=$(curl --fail --silent --show-error --max-time 15 \
    "$base_url/release.json?commit=$RELEASE_VERSION")
  if [ "$release_marker" != "{\"release\":\"$RELEASE_VERSION\"}" ]; then
    echo "线上版本标记未匹配本次提交：$base_url (expected=$RELEASE_VERSION)" >&2
    exit 1
  fi
  admin_marker=$(curl --fail --silent --show-error --max-time 15 \
    "$base_url/admin/version.json" || true)
  case "$admin_marker" in
    *"\"release\":\"$RELEASE_VERSION\""*) ;;
    *)
      echo "后台静态资源未随镜像更新：$base_url/admin/version.json=$admin_marker (expected=$RELEASE_VERSION)" >&2
      exit 1
      ;;
  esac
done

campus_smoke=$(curl --fail --silent --show-error --max-time 10 --get \
  --data-urlencode "keyword=北京大学" \
  "http://127.0.0.1:8080/api/v1/campuses")
case "$campus_smoke" in
  *'"code":"moe-4111010001"'*) ;;
  *)
    echo "高校公开列表校验失败：未找到北京大学。" >&2
    exit 1
    ;;
esac
case "$campus_smoke" in
  *'"emblem_url":null'*)
    echo "高校校徽校验失败：北京大学尚未配置校徽。" >&2
    exit 1
    ;;
  *'"emblem_url":"'*) ;;
  *)
    echo "高校校徽校验失败：公开列表没有返回校徽字段。" >&2
    exit 1
    ;;
esac

compose ps
echo "部署完成：$RELEASE_VERSION"

if [ "${PRUNE_OLD_ARTIFACTS:-true}" = "true" ] \
  && [ -f "$ROOT_DIR/scripts/maintenance/prune-production.sh" ]; then
  echo "[清理] 保留最近 3 个版本并释放磁盘空间"
  bash "$ROOT_DIR/scripts/maintenance/prune-production.sh" \
    || echo "旧版本清理失败，不影响本次部署。" >&2
fi
