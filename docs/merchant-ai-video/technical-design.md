# 商家 AI 菜品视频「一镜上桌」技术方案

> 状态：评审稿（设计阶段，未改动业务代码）
> 适用版本：task-mall-platform 当前主干
> 关联原型：[design/merchant-ai-dish-video/prototype.html](../../design/merchant-ai-dish-video/prototype.html)
> 关联产品稿：[design/merchant-ai-dish-video/index.html](../../design/merchant-ai-dish-video/index.html)

## 1. 结论摘要

「一镜上桌」是嵌在门店工作台里的菜品短视频生成能力：商家选一个在售商品、上传 3–5 张参考图、选一个平台模板，先生成 15 秒 480P 预览，满意后再生成 45 秒 1080P 正式片，审核通过后一键写入商品视频。

技术上有四个关键判断：

1. **不改造现有 AI 网关的文本契约**。`AiGateway` / `ProviderContract` 目前只支持 `chat`，视频是异步长任务，单独建 `AiVideo` 模块与 `VideoProviderContract`，只复用场景开关、记账、审核和媒体存储思路。
2. **生成必须异步**。创建接口只做校验、配额预留和任务落库，随后投递队列；商家可以退出，进度通过轮询接口恢复。
3. **两段式控制成本**。预览固定 15s / 480P（模型成本约 ¥4.5），正式片 45s / 1080P（约 ¥54）。预览失败或取消必须退回额度，不能重复扣费。
4. **审核是应用的前置条件**。成片必须带不可关闭的「AI 生成」标识，并通过广告法词库、菜名/价格一致性、图片内容安全审核后才能应用到商品。

## 2. 范围与不做

### 2.1 本期做（P0）

| 能力 | 说明 |
| --- | --- |
| 工作台入口 | 门店工作台新增「一镜上桌」卡片，展示剩余额度、示例成片、预计耗时 |
| 商品与素材 | 从当前门店在售商品选择；主图必选，可补传门头/后厨/出餐/学生场景图，最多 5 张 |
| 模板选择 | 平台固定模板（刚出锅 / 今日食堂 / 限时开饭），商家不可编辑提示词 |
| 预览生成 | 15s、480P、9:16、带环境音；单任务约 40–90 秒 |
| 重生成 | 同一视频最多重新生成 2 次；换模板视为新任务 |
| 正式片 | 预览满意后生成 45s / 1080P 正式片 |
| 审核 | 文本词库、价格一致性、图片内容安全、AI 标识 |
| 应用到商品 | 审核通过的正式片写入商品视频字段，商品详情/店铺首页展示 |
| 后台 | 任务列表、任务详情时间线、失败重试、模板配置、商家配额、成本统计 |

### 2.2 本期不做（P1/P2）

- 批量生成、多商品一次成片。
- 商家自由输入提示词、自由运镜、上传背景音乐。
- 视频编辑（裁剪、字幕改写、重新配音）。
- 视频投放数据回流（曝光、点击、下单归因）只预留埋点字段，不做看板。
- 数字人/口播、直播切片。
- 跨门店素材共享与连锁品牌统一素材库。

## 3. 角色与权限

### 3.1 商家端

沿用 `auth.store` + `store.console.audit` + `ResolvesStoreContext`：

- 店长、有商品管理权限的店员：可创建、查看、取消、重生成、应用自己门店的任务。
- 普通店员：只读自己门店任务，不可应用。
- 所有查询强制 `store_id = currentStore()->id`，请求体不接收 `store_id`。
- 单店同时只允许 1 个进行中的生成任务，避免重复点击造成成本放大。

### 3.2 平台后台

新增权限（`permissions.group = 'store'`）：

| 权限码 | 名称 | 授予角色 |
| --- | --- | --- |
| `ai_video.task_view` | 查看 AI 视频任务与成本 | 运营、客服、财务（只读） |
| `ai_video.task_manage` | 重试、取消、补偿任务 | 运营管理员 |
| `ai_video.template_manage` | 模板与生成策略配置 | 运营管理员 |
| `ai_video.quota_manage` | 商家额度、补贴、平台预算 | 运营管理员、财务 |
| `ai_video.review` | 成片审核与驳回 | 内容审核员 |

迁移写法沿用 [2026_12_09_090000_add_chain_catering_permissions.php](../../apps/api/database/migrations/2026_12_09_090000_add_chain_catering_permissions.php)。

### 3.3 模块开关

- 全局配置 `settings['ai_video.enabled']`，默认关闭，按校区/门店灰度。
- 门店维度 `stores.ai_video_enabled`，默认 false，由运营开通。
- 关闭时商家端入口隐藏，接口返回 `403 AI_VIDEO_DISABLED`。
- 与现有 `module.gate` 不混用：`module.gate` 面向 C 端模块，本能力是门店工作台子能力。

## 4. 总体架构

```text
┌──────────────────────────────┐      ┌──────────────────────────────┐
│ uni-app 门店工作台            │      │ admin-web 运营后台            │
│ 入口 / 创建 / 进度 / 结果      │      │ 任务 / 详情 / 模板 / 配额      │
└──────────────┬───────────────┘      └──────────────┬───────────────┘
               │ /api/v1/store-manager/ai-video      │ /api/v1/admin/ai-video
               ▼                                     ▼
┌─────────────────────────────────────────────────────────────────────┐
│ Laravel API · Modules/AiVideo                                        │
│ Controller → TaskService → QuotaService / CostService / ReviewService│
│                     │                                                │
│                     ├─ VideoProviderContract → HappyWanProvider      │
│                     ├─ MediaStorageService（参考图/成片/封面）        │
│                     ├─ AiGateway（文案与镜头脚本，文本场景）          │
│                     └─ Notification（完成/失败/驳回提醒）            │
└──────────────┬──────────────────────────────────────────────────────┘
               │ dispatch
               ▼
┌─────────────────────────────────────────────────────────────────────┐
│ Queue（database / redis）· 独立队列 ai-video                          │
│ SubmitAiVideoTaskJob → PollAiVideoTaskJob → FinalizeAiVideoTaskJob   │
│ 下载 → ffprobe → 抽封面 → 内容审核 → 写资产 → 通知                    │
└──────────────┬──────────────────────────────────────────────────────┘
               ▼
┌──────────────────────────────┐      ┌──────────────────────────────┐
│ 阿里云百炼 DashScope          │      │ OSS / COS / Kodo             │
│ happywan · video-synthesis    │      │ 参考图、成片、封面、私有桶     │
└──────────────────────────────┘      └──────────────────────────────┘
```

### 4.1 代码落点

```text
apps/api/app/Modules/AiVideo/
├── Models/
│   ├── AiVideoTemplate.php
│   ├── AiVideoTask.php
│   ├── AiVideoTaskEvent.php
│   ├── AiVideoAsset.php
│   ├── AiVideoQuota.php
│   ├── AiVideoLedger.php
│   └── AiVideoReview.php
├── Http/Controllers/
│   ├── StoreManagerAiVideoController.php
│   └── AdminAiVideoController.php
├── Services/
│   ├── AiVideoTaskService.php
│   ├── AiVideoPromptBuilder.php
│   ├── AiVideoCostService.php
│   ├── AiVideoQuotaService.php
│   ├── AiVideoReviewService.php
│   ├── AiVideoAssetService.php
│   └── Providers/
│       ├── VideoProviderContract.php
│       ├── HappyWanProvider.php
│       └── VideoProviderFactory.php
├── Jobs/
│   ├── SubmitAiVideoTaskJob.php
│   ├── PollAiVideoTaskJob.php
│   └── FinalizeAiVideoTaskJob.php
└── Exceptions/
    └── AiVideoException.php
```

配套改动（非业务改造）：

- `config/services.php`：新增 `happywan` 与 `ai_video` 配置块。
- `app/Modules/Ai/Support/AiScene.php`：新增 `DISH_VIDEO_SCRIPT`（文案/镜头脚本，走现有 `AiGateway`）。
- `routes/api.php`：新增 store-manager 与 admin 两组路由。
- `store_products` 增加视频字段（见 5.8）。
- 权限迁移、队列 worker 配置、前端路由与页面。

## 5. 数据模型

### 5.1 ER 关系

```text
stores 1 ── n ai_video_tasks n ── 1 ai_video_templates
  │                 │
  │                 ├── 1 ── n ai_video_assets
  │                 ├── 1 ── n ai_video_task_events
  │                 └── 1 ── n ai_video_reviews
  ├── 1 ── n ai_video_quotas（按账期）
  └── 1 ── n ai_video_ledger
store_products 1 ── n ai_video_tasks
```

### 5.2 `ai_video_templates`

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `id` | bigint PK | 自增 |
| `public_id` | char(26) unique | ULID，对外 |
| `code` | varchar(40) unique | `fresh` / `canteen` / `limited` |
| `name` | varchar(60) | 刚出锅 |
| `description` | varchar(255) | 一句话说明 |
| `cover_url` | varchar(500) | 模板封面 |
| `prompt_template` | text | 平台维护的镜头/画面提示词 |
| `negative_prompt` | text nullable | 负向提示词 |
| `copy_template` | varchar(500) | 字幕/口播文案模板，支持占位符 |
| `duration_options` | json | `[15,30,45]` |
| `default_duration` | smallint | 15 |
| `default_resolution` | varchar(10) | `480P` |
| `resolution_options` | json | `["480P","720P","1080P"]` |
| `aspect_ratio` | varchar(10) | `9:16` |
| `audio_enabled` | boolean | 默认 true |
| `max_references` | tinyint | 5 |
| `status` | varchar(20) | `draft` / `active` / `archived` |
| `sort_weight` | int | 排序 |
| `version` | int | 并发编辑 |
| `created_by_admin_id` | bigint nullable | 操作人 |
| `created_at/updated_at` | timestamp | |

索引：`(status, sort_weight)`。

### 5.3 `ai_video_tasks`

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `id` | bigint PK | |
| `public_id` | char(26) unique | 对外任务号 |
| `store_id` | bigint FK | 门店 |
| `store_product_id` | bigint FK nullable | 商品；模板预览任务也必填 |
| `template_id` | bigint FK | 模板 |
| `parent_task_id` | bigint nullable | 重生成/正式片来源 |
| `stage` | varchar(12) | `preview` / `final` |
| `status` | varchar(16) | 见状态机 |
| `progress` | tinyint | 0–100，展示用 |
| `duration_seconds` | smallint | 15 / 30 / 45 |
| `resolution` | varchar(10) | 480P / 720P / 1080P |
| `aspect_ratio` | varchar(10) | 9:16 |
| `audio_enabled` | boolean | |
| `input_snapshot` | json | 商品名/价格/卖点、参考图资产 ID、模板版本 |
| `prompt_snapshot` | text | 实际提交给模型的提示词 |
| `copy_snapshot` | varchar(500) | 字幕/口播文案 |
| `provider` | varchar(20) | `happywan` |
| `provider_model` | varchar(60) | `happywan` |
| `provider_task_id` | varchar(80) nullable unique | DashScope task_id |
| `provider_request_id` | varchar(80) nullable | 排障用 |
| `idempotency_key` | varchar(80) | 创建幂等键 |
| `regenerate_count` | tinyint | 同源任务已重生成次数 |
| `estimated_cost_micros` | bigint | 预估成本（微元） |
| `actual_cost_micros` | bigint | 实际成本（微元） |
| `quota_units` | smallint | 消耗额度次数 |
| `error_code` | varchar(40) nullable | 稳定错误码 |
| `error_message` | varchar(500) nullable | 面向商家的可读原因 |
| `submitted_at` | timestamp nullable | 提交给 provider |
| `finished_at` | timestamp nullable | 终态时间 |
| `applied_at` | timestamp nullable | 应用到商品 |
| `created_by_user_id` | bigint nullable | 操作人 |
| `created_at/updated_at` | timestamp | |

索引：

- unique `(store_id, idempotency_key)`：防重复创建。
- `(store_id, created_at)`：商家任务列表。
- `(status, created_at)`：后台筛选与超时扫描。
- `(store_product_id, created_at)`：商品维度回溯。
- `provider_task_id` unique。

### 5.4 `ai_video_task_events`

任务时间线，只追加不修改。

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `id` | bigint PK | |
| `task_id` | bigint FK | |
| `from_status` | varchar(16) nullable | |
| `to_status` | varchar(16) | |
| `source` | varchar(20) | `merchant` / `admin` / `job` / `provider` / `system` |
| `message` | varchar(255) | 展示文案 |
| `payload` | json nullable | provider 原始状态、错误摘要（脱敏） |
| `created_at` | timestamp | |

索引：`(task_id, id)`。

### 5.5 `ai_video_assets`

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `id` | bigint PK | |
| `public_id` | char(26) unique | |
| `task_id` | bigint FK | |
| `kind` | varchar(12) | `video` / `cover` |
| `storage_provider` | varchar(20) | local / cos / kodo |
| `storage_bucket` | varchar(80) nullable | 私有桶 |
| `storage_path` | varchar(500) | 对象路径 |
| `url` | varchar(500) nullable | 审核通过后的公开地址 |
| `mime_type` | varchar(40) | video/mp4、image/jpeg |
| `size_bytes` | bigint | |
| `duration_ms` | int nullable | ffprobe |
| `width` | smallint nullable | |
| `height` | smallint nullable | |
| `checksum_sha256` | char(64) | 下载校验 |
| `ai_generated` | boolean | 固定 true |
| `visibility` | varchar(12) | `private` / `public` |
| `review_status` | varchar(16) | `pending` / `approved` / `rejected` |
| `expires_at` | timestamp nullable | 预览资产保留期 |
| `created_at/updated_at` | timestamp | |

索引：`(task_id, kind)`、`(review_status, created_at)`。

### 5.6 `ai_video_quotas`

按门店、按自然月。

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `id` | bigint PK | |
| `store_id` | bigint FK | |
| `period` | char(7) | `2026-12` |
| `monthly_limit` | smallint | 月度可用条数（含补贴） |
| `used_units` | smallint | 已消耗 |
| `reserved_units` | smallint | 进行中预留 |
| `bonus_units` | smallint | 运营加赠 |
| `subsidy_bps` | smallint | 平台补贴比例，5000 = 50% |
| `version` | int | 乐观锁 |
| `created_at/updated_at` | timestamp | |

唯一索引：`(store_id, period)`。

可用判断：`monthly_limit + bonus_units - used_units - reserved_units > 0`。

### 5.7 `ai_video_ledger`

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `id` | bigint PK | |
| `public_id` | char(26) unique | |
| `store_id` | bigint FK | |
| `task_id` | bigint nullable | |
| `type` | varchar(16) | `grant` / `reserve` / `consume` / `refund` / `adjust` |
| `units` | smallint | 正负 |
| `cash_amount` | int | 人民币分；平台侧成本/商家侧计费分开记 |
| `cost_micros` | bigint | 模型成本（微元） |
| `balance_after` | smallint | 可用条数快照 |
| `idempotency_key` | varchar(100) | 唯一 |
| `operator_admin_id` | bigint nullable | |
| `reason` | varchar(255) | |
| `created_at` | timestamp | |

唯一索引：`idempotency_key`。记账只追加，不回改历史。

### 5.8 `ai_video_reviews`

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `id` | bigint PK | |
| `public_id` | char(26) unique | |
| `task_id` | bigint FK | |
| `asset_id` | bigint FK nullable | |
| `status` | varchar(16) | `pending` / `approved` / `rejected` |
| `risk_level` | varchar(10) | `low` / `medium` / `high` |
| `rule_hits` | json | 命中词、价格差异、图片风险标签 |
| `reviewer_admin_id` | bigint nullable | 人工审核人 |
| `decision_reason` | varchar(500) nullable | |
| `reviewed_at` | timestamp nullable | |
| `created_at/updated_at` | timestamp | |

索引：`(status, created_at)`、`task_id`。

### 5.9 `store_products` 扩展

新增迁移：

- `video_asset_id` bigint nullable，指向 `ai_video_assets`。
- `video_url` varchar(500) nullable。
- `video_applied_at` timestamp nullable。

只写审核通过的正式片；换视频时旧资产保留，便于回滚。

## 6. API 设计

统一响应使用 `ApiResponse`，金额为人民币分，对外资源用 ULID。

### 6.1 商家端

#### `GET /api/v1/store-manager/ai-video/overview`

返回入口所需的一次性数据：开关、额度、模板、价格、最近任务、单店并发状态。

```json
{
  "enabled": true,
  "store": {"public_id": "01J...", "name": "阿香铁板饭"},
  "quota": {
    "period": "2026-12",
    "monthly_limit": 2,
    "bonus_units": 0,
    "used_units": 0,
    "reserved_units": 0,
    "available_units": 2
  },
  "pricing": {
    "preview": {"duration": 15, "resolution": "480P", "price_amount": 600},
    "final": [
      {"duration": 45, "resolution": "720P", "price_amount": 3900},
      {"duration": 45, "resolution": "1080P", "price_amount": 7900}
    ]
  },
  "templates": [
    {"public_id": "01J...", "code": "fresh", "name": "刚出锅", "cover_url": "https://...", "default_duration": 15}
  ],
  "recent_tasks": [],
  "active_task": null
}
```

#### `POST /api/v1/store-manager/ai-video/tasks`

请求头必须带 `Idempotency-Key`。

```json
{
  "product_id": "01JPRODUCT...",
  "template_id": "01JTEMPLATE...",
  "stage": "preview",
  "duration": 15,
  "resolution": "480P",
  "reference_asset_ids": ["01JASSET1...", "01JASSET2...", "01JASSET3..."],
  "copyright_confirmed": true
}
```

服务端校验：

1. 门店已开通、模板 `active`、商品属于当前门店且 `on_sale`。
2. 参考图 1–5 张，均属于当前门店且为图片资产；第一张默认为主图。
3. `stage=preview` 只允许 15s / 480P；`stage=final` 只允许 45s / 720P 或 1080P；`final` 必须来自已通过的预览任务（`parent_task_id`）。
4. `copyright_confirmed=true`，否则 `422 AI_VIDEO_COPYRIGHT_REQUIRED`。
5. 配额可用、平台日预算未超、单店无进行中任务。
6. 事务内：`ai_video_quotas.reserved_units + 1`、写 `reserve` 流水、创建 `queued` 任务、写事件。

返回 `201`：

```json
{
  "task_id": "01JTASK...",
  "status": "queued",
  "stage": "preview",
  "estimated_cost_amount": 450,
  "quota": {"available_units": 1}
}
```

#### `GET /api/v1/store-manager/ai-video/tasks`

`status`、`stage`、`page`、`page_size`，按 `created_at desc`。返回任务摘要、封面、成本、审核状态。

#### `GET /api/v1/store-manager/ai-video/tasks/{task}`

返回任务详情、时间线、资产、审核结论、可执行动作：

```json
{
  "task": {
    "public_id": "01JTASK...",
    "status": "succeeded",
    "stage": "preview",
    "progress": 100,
    "duration": 15,
    "resolution": "480P",
    "error": null
  },
  "video": {"url": "https://...", "cover_url": "https://...", "duration_ms": 15000},
  "review": {"status": "approved", "risk_level": "low"},
  "actions": {"can_regenerate": true, "can_finalize": true, "can_apply": false, "can_cancel": false},
  "timeline": [
    {"at": "2026-12-10T10:00:00Z", "status": "queued", "message": "已创建，等待生成"}
  ]
}
```

#### `POST /api/v1/store-manager/ai-video/tasks/{task}/regenerate`

- 仅 `failed` / `rejected` / `succeeded` 可用；同一 `parent_task_id` 链最多 2 次。
- 创建新任务，`parent_task_id` 指向源任务，重新预留额度。
- 幂等键必填。

#### `POST /api/v1/store-manager/ai-video/tasks/{task}/cancel`

- 仅 `queued` / `submitting` / `running` 且 provider 尚未产出可用结果时可取消。
- 取消成功后释放预留额度，写 `refund` 流水；provider 已产生的成本由平台承担并记 `actual_cost_micros`。

#### `POST /api/v1/store-manager/ai-video/tasks/{task}/finalize`

- 源任务必须是 `stage=preview` 且 `review.status=approved`。
- 请求体指定 `resolution`（720P/1080P），固定 45s。
- 复制源任务的商品、模板、参考图与提示词快照，创建 `stage=final` 新任务。

#### `POST /api/v1/store-manager/ai-video/tasks/{task}/apply`

- 仅 `stage=final`、`status=succeeded`、`review.status=approved`。
- 事务内写 `store_products.video_asset_id/video_url/video_applied_at`，任务写 `applied_at`，事件记录。
- 幂等：重复调用返回当前商品视频，不重复写流水。

#### `DELETE /api/v1/store-manager/ai-video/products/{product}/video`

移除商品视频，保留任务与资产记录。

### 6.2 后台

| 方法 | 路径 | 权限 | 说明 |
| --- | --- | --- | --- |
| GET | `/admin/ai-video/tasks` | `ai_video.task_view` | 筛选状态/门店/模板/日期，分页 |
| GET | `/admin/ai-video/tasks/{task}` | `ai_video.task_view` | 详情、时间线、provider 请求 ID、成本 |
| POST | `/admin/ai-video/tasks/{task}/retry` | `ai_video.task_manage` | 平台重试，不重复扣商家额度 |
| POST | `/admin/ai-video/tasks/{task}/cancel` | `ai_video.task_manage` | 强制取消并退款 |
| POST | `/admin/ai-video/tasks/{task}/review` | `ai_video.review` | `approve` / `reject` + 原因 |
| GET/POST/PUT | `/admin/ai-video/templates` | `ai_video.template_manage` | 模板 CRUD、上下架、版本 |
| GET/PUT | `/admin/ai-video/quotas/{store}` | `ai_video.quota_manage` | 月度额度、加赠、补贴比例 |
| GET | `/admin/ai-video/stats` | `ai_video.task_view` | 生成量、成功率、成本、应用率 |
| GET/PUT | `/admin/ai-video/settings` | `ai_video.quota_manage` | 开关、日预算、并发、默认规格 |

后台写操作统一要求近期验证（`admin.recent_verification`）并写审计日志。

### 6.3 错误码

| HTTP | code | 场景 |
| --- | --- | --- |
| 403 | `AI_VIDEO_DISABLED` | 门店未开通或全局关闭 |
| 404 | `AI_VIDEO_TASK_NOT_FOUND` | 非本店任务或不存在 |
| 409 | `AI_VIDEO_QUOTA_EXHAUSTED` | 额度不足 |
| 429 | `AI_VIDEO_BUDGET_EXHAUSTED` | 平台日预算耗尽 |
| 409 | `AI_VIDEO_ACTIVE_TASK_EXISTS` | 单店已有进行中任务 |
| 409 | `AI_VIDEO_TEMPLATE_UNAVAILABLE` | 模板下架 |
| 409 | `AI_VIDEO_PRODUCT_NOT_AVAILABLE` | 商品下架/不属于本店 |
| 422 | `AI_VIDEO_INVALID_REFERENCES` | 参考图数量/归属/类型不合法 |
| 422 | `AI_VIDEO_COPYRIGHT_REQUIRED` | 未确认素材授权 |
| 409 | `AI_VIDEO_REGENERATE_LIMIT` | 超过 2 次重生成 |
| 409 | `AI_VIDEO_TASK_STATE_INVALID` | 当前状态不允许该动作 |
| 409 | `AI_VIDEO_IDEMPOTENCY_CONFLICT` | 同键不同请求体 |
| 503 | `AI_VIDEO_PROVIDER_UNAVAILABLE` | 百炼不可用/限流 |
| 504 | `AI_VIDEO_PROVIDER_TIMEOUT` | 生成超时 |
| 422 | `AI_VIDEO_GENERATION_FAILED` | provider 返回失败 |
| 422 | `AI_VIDEO_REVIEW_REJECTED` | 审核驳回，附原因 |

## 7. 任务状态机

```text
queued ──► submitting ──► running ──► downloading ──► reviewing ──► succeeded
  │            │             │             │              │
  │            │             │             │              └──► rejected
  │            │             │             └──► failed
  │            │             └──► failed
  │            └──► failed
  └──► canceled（任意非终态可取消）
```

| 状态 | 进入条件 | 商家可见文案 | 可执行动作 |
| --- | --- | --- | --- |
| `queued` | 创建成功 | 排队中，预计 1 分钟内开始 | 取消 |
| `submitting` | 队列取出，调用 provider | 正在提交生成任务 | 取消 |
| `running` | provider 返回 task_id | 正在生成画面与配音 | 取消 |
| `downloading` | provider 成功 | 正在下载与校验成片 | — |
| `reviewing` | 资产落库 | 内容审核中 | — |
| `succeeded` | 审核通过 | 生成成功 | 重生成、出正式片、应用（正式片） |
| `rejected` | 审核驳回 | 审核未通过 | 查看原因、重生成 |
| `failed` | provider/系统失败 | 生成失败 | 查看原因、重试 |
| `canceled` | 商家/后台取消 | 已取消，额度已退回 | 重新生成 |

约束：

- 终态不可回退；重试永远创建新任务。
- 每次状态变更写 `ai_video_task_events`，事务内更新任务。
- `progress` 仅展示，不参与判断：提交 5、运行 10–85、下载 90、审核 95、完成 100。
- 超时：提交后 15 分钟未到终态，任务置 `failed`，错误码 `AI_VIDEO_PROVIDER_TIMEOUT`。

## 8. HappyWan 接入设计

### 8.1 Provider 契约

```php
interface VideoProviderContract
{
    public function name(): string;

    /** @return array{task_id:string,raw:array<string,mixed>} */
    public function submit(array $payload): array;

    /** @return array{status:string,progress:int,url:?string,error_code:?string,error_message:?string,raw:array<string,mixed>} */
    public function fetch(string $providerTaskId): array;

    public function cancel(string $providerTaskId): bool;
}
```

`HappyWanProvider` 使用 Laravel `Http` 客户端，禁止在业务层直接拼 HTTP。

### 8.2 提交参数

以百炼 `video-synthesis` 异步接口为准，实际字段名在 POC 首日按官方文档校准：

```json
{
  "model": "happywan",
  "input": {
    "prompt": "菜品特写，蒸汽升腾，45° 俯拍，暖色侧光，慢推镜头，突出酱汁与分量",
    "negative_prompt": "低清晰度，变形，文字水印，人物正脸",
    "ref_images": ["https://cdn.example.com/dish.jpg"]
  },
  "parameters": {
    "duration": 15,
    "resolution": "480P",
    "aspect_ratio": "9:16",
    "audio": true,
    "seed": 20261210,
    "watermark": true,
    "prompt_extend": false
  }
}
```

要点：

- 参考图使用已审核的公开 CDN 地址，单张 ≤ 10MB，短边 ≥ 720px。
- 提示词由 `AiVideoPromptBuilder` 用「模板 + 商品快照」渲染，商家不能注入自由文本。
- 首期只使用图生视频；首尾帧、参考视频、音频参考留作 P1。
- `watermark=true` 作为第一道 AI 标识；如果 provider 不支持，则在 `FinalizeAiVideoTaskJob` 用 ffmpeg 叠加右下角「AI 生成」角标。
- `seed` 记录在 `input_snapshot`，便于复现。

### 8.3 提交与轮询

- 提交：`POST /api/v1/services/aigc/video-synthesis`，带 `X-DashScope-Async: enable`，返回 `task_id`。
- 轮询：`GET /api/v1/tasks/{task_id}`，状态映射：

| provider 状态 | 本地状态 |
| --- | --- |
| `PENDING` | `running` |
| `RUNNING` | `running` |
| `SUCCEEDED` | `downloading` |
| `FAILED` | `failed` |
| `CANCELED` | `canceled` |
| `UNKNOWN` | 保持当前并重试 |

- 轮询节奏：5s、10s、15s、20s、30s，之后每 30s；最长 15 分钟。
- 每个任务用 `Cache::lock('ai-video:poll:{taskId}', 30)` 防并发重复轮询。
- `429` / `5xx` 按指数退避重试，最多 5 次；`4xx` 直接失败并记录 provider 错误码。
- 全局并发由独立队列 `ai-video` 的 worker 数控制（默认 5，与百炼并发上限一致）；单店同时 1 个任务在 Service 层强制。

### 8.4 下载与资产处理

`FinalizeAiVideoTaskJob`：

1. 流式下载到私有桶 `ai-video/{store_id}/{task_id}/output.mp4`，限制 500MB，校验 `Content-Type` 与文件头。
2. `ffprobe` 校验时长、分辨率、编码；异常直接失败。
3. 计算 sha256，写 `ai_video_assets(kind=video, visibility=private)`。
4. 用 ffmpeg 抽取 1s 帧，生成 720×1280 封面，写 `kind=cover`。
5. 进入审核；通过后把视频与封面复制/转正到公开素材桶，写 `url` 与 `visibility=public`。
6. 更新任务为 `succeeded`，发通知。

### 8.5 配置

```php
'happywan' => [
    'enabled' => filter_var(env('HAPPYWAN_ENABLED', false), FILTER_VALIDATE_BOOL),
    'base_url' => env('HAPPYWAN_BASE_URL', 'https://dashscope.aliyuncs.com'),
    'api_key' => env('HAPPYWAN_API_KEY', ''),
    'model' => env('HAPPYWAN_MODEL', 'happywan'),
    'timeout_seconds' => (int) env('HAPPYWAN_TIMEOUT_SECONDS', 30),
    'poll_timeout_seconds' => (int) env('HAPPYWAN_POLL_TIMEOUT_SECONDS', 900),
    'max_concurrent' => (int) env('HAPPYWAN_MAX_CONCURRENT', 5),
],

'ai_video' => [
    'enabled' => filter_var(env('AI_VIDEO_ENABLED', false), FILTER_VALIDATE_BOOL),
    'daily_budget_cents' => (int) env('AI_VIDEO_DAILY_BUDGET_CENTS', 200000),
    'retention_days' => (int) env('AI_VIDEO_RETENTION_DAYS', 180),
    'preview' => ['duration' => 15, 'resolution' => '480P', 'price_cents' => 600],
    'final' => [
        'duration' => 45,
        'resolutions' => ['720P' => 3900, '1080P' => 7900],
    ],
],
```

成本单价（写进 `AiVideoCostService`，可后台覆盖）：

| 分辨率 | 模型单价 | 15s 成本 | 45s 成本 |
| --- | --- | --- | --- |
| 480P | ¥0.3/s | ¥4.50 | ¥13.50 |
| 720P | ¥0.6/s | ¥9.00 | ¥27.00 |
| 1080P | ¥1.2/s | ¥18.00 | ¥54.00 |

`actual_cost_micros` 以 provider 账单为准，预估只用于创建时展示与预算拦截；每日 `ReconcileAiVideoCostsJob` 对账。

## 9. 成本、配额与计费

### 9.1 商家额度

- 每店每月默认 2 条免费额度，新店首条额外赠送 1 条（运营可调）。
- 1 条 = 1 次生成（预览或正式片都计 1 条）。正式片必须由预览转出，因此一条完整链路消耗 2 条。
- 平台补贴比例默认 50%，用于后台成本报表，不影响商家侧额度。
- 额度不足返回 `AI_VIDEO_QUOTA_EXHAUSTED`，前端展示「下月恢复 / 联系运营加赠」。

### 9.2 预留与结算

创建任务事务：

1. `SELECT ... FOR UPDATE` 锁 `ai_video_quotas` 行。
2. 校验可用条数。
3. `reserved_units += 1`，写 `reserve` 流水（幂等键 `task:{task_public_id}:reserve`）。
4. 创建任务。

终态：

- `succeeded`：`reserved_units -= 1`、`used_units += 1`，写 `consume` 流水。
- `failed` / `canceled` / `rejected`：`reserved_units -= 1`，写 `refund` 流水，额度回到可用。
- 审核驳回也退额度：商家没有获得可用成片，不应计费；模型成本由平台承担并记 `actual_cost_micros`。

所有流水幂等键唯一，队列重复执行不会重复加减。

### 9.3 平台预算

- `ai_video.daily_budget_cents` 默认 ¥2,000/天。
- 创建前统计当日 `consume + reserve` 的预估成本，超限返回 `AI_VIDEO_BUDGET_EXHAUSTED`。
- 后台可临时提高预算，写审计。

## 10. 审核与合规

### 10.1 生成前

- 提示词只来自平台模板与商品结构化字段，商家不可注入。
- 商品名、价格、卖点做广告法词库校验；命中绝对化用语直接拦截创建。
- 参考图必须属于当前门店；创建时勾选「我确认拥有图片版权与肖像授权」。
- 价格一致性：`input_snapshot` 固化商品价格；文案中出现的价格必须与快照一致。

### 10.2 生成后

1. 图片内容安全：抽取 0s / 50% / 90% 三帧，走现有阿里云内容安全配置 `services.green`。
2. 文本安全：字幕/口播文案走 `AiGateway::classify`，场景 `content_moderation`。
3. 价格/菜名一致性：OCR 或字幕文本比对（P0 先做字幕文本；画面 OCR 放 P1）。
4. 风险分级：
   - 低风险：自动通过。
   - 中风险：进入人工审核队列，商家看到「审核中」。
   - 高风险：直接驳回，保留证据，必要时冻结门店生成权限。
5. 人工审核只读成片与规则命中，不改商品价格；驳回必须选择原因码并填写说明。
6. 审核记录写 `ai_video_reviews`，不可删除。

### 10.3 AI 标识

- 成片右下角常驻「AI 生成」角标，贯穿全片，商家不可关闭。
- 视频元数据写入 `comment=AI-generated`，资产表 `ai_generated=true`。
- 商品详情展示「AI 生成」小标签，符合平台内容标识要求。
- 导出/下载保留标识；P1 若支持商家下载，需在文件名与元数据中保留。

### 10.4 数据保留

- 预览资产保留 30 天，正式片保留 180 天；商家删除商品视频后资产进入待清理。
- provider 原始 URL 不落库为长期地址，只存本地 OSS 地址。
- 审核证据（命中帧、文本）保留 180 天，仅审核与合规角色可见。

## 11. 幂等、重试与并发

| 场景 | 策略 |
| --- | --- |
| 创建任务 | `Idempotency-Key` + unique `(store_id, idempotency_key)`；重复请求返回同一任务 |
| 队列重复投递 | Job 内先查任务状态，终态直接返回；状态推进用条件更新 |
| provider 提交超时 | 不立即重提；先用 `provider_request_id` 查询，避免重复计费 |
| 轮询重复 | `Cache::lock` + 状态条件更新 |
| 下载重复 | 资产按 `task_id + kind` 唯一，存在即跳过 |
| 应用商品 | 任务 `applied_at` 幂等；重复调用返回当前视频 |
| 额度退款 | 流水幂等键唯一；`reserved_units` 不得为负 |
| 单店并发 | `Cache::lock('ai-video:store:{id}', 0)`，已有进行中任务返回 409 |
| 平台并发 | 独立队列 worker=5；provider 429 时全局退避 |

重试策略：

- `SubmitAiVideoTaskJob`：`tries=3`，`backoff=5,30,120`。
- `PollAiVideoTaskJob`：不设固定 tries，按 15 分钟总超时；每次 `release(delay)`。
- `FinalizeAiVideoTaskJob`：`tries=3`，`backoff=10,60`；下载失败可重试，审核不重复。

## 12. 前端实现要点

### 12.1 商家端（uni-app）

新增页面：

- `pages-store/ai-video-create.vue`：商品、素材、模板、规格、价格、授权勾选。
- `pages-store/ai-video-task.vue`：生成中、进度、取消、失败原因、重试。
- `pages-store/ai-video-result.vue`：播放、AI 标识、审核状态、重生成、出正式片、应用。
- `pages-store/ai-video-records.vue`：历史任务与状态筛选。

改动：

- `pages-store/workbench.vue` 增加入口卡片与额度角标。
- `pages-store/product.vue` / `product-edit.vue` 增加「商品视频」区块，支持预览与移除。
- `pages.json` 注册新页面；`api/stores.ts` 增加 ai-video 客户端。

交互约束：

- 创建按钮点击后立即禁用，防重复提交。
- 生成中允许退出，回到工作台通过 `active_task` 恢复。
- 额度不足、审核驳回、生成失败都要有独立状态页，不能只弹 toast。
- 预览未通过审核时，「出正式片」置灰并说明原因。

### 12.2 后台（admin-web）

新增 `features/ai-video/`：

- `AiVideoTasksPage.tsx`：KPI、筛选、列表、批量导出。
- `AiVideoTaskDetailPage.tsx`：时间线、provider 日志、成本、审核操作。
- `AiVideoTemplatesPage.tsx`：模板卡片、提示词、默认规格、上下架、版本。
- `AiVideoQuotasPage.tsx`：门店额度、加赠、补贴、平台日预算。
- `AiVideoStatsPage.tsx`：生成量、成功率、成本、应用率。

菜单挂在「运营中心 / 内容增长」下，权限沿用后台 RBAC。

## 13. 通知与埋点

### 13.1 通知

复用 `Notification` 模块，站内信 + 工作台红点：

- `ai_video.task_succeeded`：预览/正式片完成。
- `ai_video.task_failed`：失败与可读原因。
- `ai_video.task_rejected`：审核驳回与原因。
- `ai_video.quota_low`：额度剩余 1 条。

### 13.2 埋点

| 事件 | 关键属性 |
| --- | --- |
| `ai_video_entry_click` | store_id、available_units |
| `ai_video_task_create` | product_id、template_id、stage、duration、resolution |
| `ai_video_task_success` | task_id、出片耗时、成本 |
| `ai_video_task_fail` | error_code、provider 状态 |
| `ai_video_regenerate` | 第几次、原因 |
| `ai_video_finalize` | 预览任务、目标分辨率 |
| `ai_video_apply` | product_id、task_id |
| `ai_video_review` | 风险等级、人工/自动、结论 |

指标口径与产品稿一致：生成成功率、预览 P90 时长、使用率、应用率、商品 CTR 提升、单条成本。

## 14. 非功能要求

| 维度 | 要求 |
| --- | --- |
| 可用性 | 创建接口 P99 < 300ms；生成能力故障不影响门店其他功能 |
| 队列 | `ai-video` 独立队列，worker 默认 5；失败任务不阻塞普通队列 |
| 存储 | 成片私有桶，审核通过后转公开；单文件 ≤ 500MB；生命周期清理 |
| 安全 | provider key 只存环境变量/加密配置；日志脱敏；不记录完整签名 URL |
| 多租户 | 所有商家查询强制门店作用域；后台按校区/门店过滤 |
| 成本 | 日预算 + 单店并发 + 单任务超时三重护栏 |
| 观测 | 任务状态、provider 错误码、队列积压、成本、审核通过率接入现有监控 |
| 合规 | AI 标识、素材授权、广告法词库、审核留痕、数据保留策略 |

## 15. 测试计划

### 15.1 单元测试

- `AiVideoCostService`：分辨率/时长/补贴/分转元边界。
- `AiVideoPromptBuilder`：占位符渲染、禁用词注入、空值兜底。
- `HappyWanProvider`：状态映射、错误码映射、429/5xx 重试。
- `AiVideoQuotaService`：预留、消费、退款、并发不超卖。

### 15.2 Feature 测试

- 未开通门店创建返回 `AI_VIDEO_DISABLED`。
- 非本店商品/素材/任务返回 404 或 409。
- 预览规格非法、正式片无预览来源返回 422/409。
- 额度不足、单店并发、日预算耗尽返回对应错误码。
- 同幂等键重复创建只产生 1 个任务、1 条预留流水。
- 状态机：失败退款、取消退款、审核驳回退款、成功消费。
- 应用：未审核/预览任务不可应用；成功应用写商品字段；重复应用幂等。
- 权限：无 `ai_video.review` 不能审核；无 `ai_video.quota_manage` 不能调额度。

### 15.3 集成与 E2E

- Fake provider：提交 → 轮询 → 下载 → 审核 → 应用全链路。
- 失败注入：提交 429、轮询超时、下载中断、审核驳回。
- 前端 E2E：工作台入口 → 创建 → 生成中 → 结果 → 出正式片 → 应用。
- 压测：5 并发任务、100 任务排队，验证队列与限流。

## 16. 分阶段上线

| 阶段 | 内容 | 退出标准 |
| --- | --- | --- |
| Phase 0 · POC | 3 个真实菜品跑通百炼提交、轮询、下载、封面、播放 | 成片可播放，成本与官方账单一致 |
| Phase 1 · 最小闭环 | 商家端 4 屏 + 任务表 + 应用商品；内部 2 家店灰度 | 端到端成功率 ≥ 90%，无重复扣费 |
| Phase 2 · 审核与后台 | 审核队列、模板/配额/成本后台；开放 20 家店 | 审核可追溯，额度可运营 |
| Phase 3 · 优化 | 模板调优、失败原因归类、CTR 数据回流 | 应用率 ≥ 50%，单条成本达标 |

上线前检查：

- `HAPPYWAN_API_KEY`、队列 worker、存储桶权限、ffmpeg 可用。
- 权限迁移执行，运营/审核角色已授权。
- 日预算、超时、并发、保留期配置完成。
- 失败与驳回文案经过产品确认。
- AI 标识在真机与后台播放器中均可见。

## 17. 风险与对策

| 风险 | 影响 | 对策 |
| --- | --- | --- |
| HappyWan 字段/能力与文档不一致 | POC 返工 | Phase 0 首日校准字段；Provider 层隔离，业务不感知 |
| 生成失败率高 | 商家体验差、成本浪费 | 失败自动退款；模板收敛；失败原因归类；必要时切备用模型 |
| 生成内容不可控 | 合规风险 | 平台模板 + 禁用词 + 三帧审核 + 人工复核 + AI 标识 |
| 成本失控 | 预算超支 | 日预算、单店并发、15 分钟超时、预览优先 |
| 视频过大/播放失败 | 商品页卡顿 | 1080P 上限、H.264、封面图、CDN、首帧预加载 |
| 队列积压 | 出片慢 | 独立队列、worker 扩容、provider 429 全局退避 |
| 商家重复点击 | 重复扣费 | 幂等键 + 单店并发锁 + 前端禁用 |
| 预览/正式片价格不一致 | 投诉 | 创建页明示价格；任务快照固化；后台可审计 |

## 18. 待确认问题

1. HappyWan 的 `ref_images`、`watermark`、`audio` 等字段的准确命名与限制，需要 POC 首日以官方文档为准。
2. 45s 1080P 的生成耗时是否稳定在 3 分钟内；若超过 5 分钟，需要调整前端文案与超时。
3. 成片是否需要背景音乐；若 provider 不支持，首期用环境音，P1 再接曲库。
4. 正式片是否允许商家下载原片；涉及 AI 标识与二次传播合规。
5. 平台补贴比例与商家侧定价是否首期收费，还是全部平台补贴。
6. 预览资产 30 天保留是否足够；是否需要商家手动收藏长期保留。