# 社区帖子视频与网址链接功能方案

## 1. 方案概要

| 能力 | 设计 |
|---|---|
| 视频 | 每个帖子最多 1 个视频，支持本地上传或外部视频直链，二者互斥 |
| 网址 | 正文中的 HTTP/HTTPS 地址自动识别为可点击链接 |
| 第三方视频 | B 站、抖音等网页仅作为普通链接，不解析、不嵌入、不转存 |
| 审核 | 沿用现有“版本快照 + 先审后发”机制，不新增审核流程 |

核心取舍：

- 上传视频走现有私有文件体系，保留安全扫描、权限校验和 Range 播放能力。
- 外部直链只做协议与长度校验，由客户端直接播放，避免服务端抓取带来的 SSRF、版权和存储风险。
- 视频配置放在版本表而非帖子主表，保证编辑、审核、历史版本回滚时数据一致。

## 2. 数据模型

### 2.1 版本表新增字段

```sql
ALTER TABLE community_post_versions
  ADD COLUMN external_video_url VARCHAR(2048) NULL AFTER content;
```

迁移文件：`apps/api/database/migrations/2026_12_10_100000_add_external_video_url_to_community_post_versions.php`

### 2.2 存储规则

- 上传视频：使用 `community_attachments` + `uploaded_file_id`，文件用途为 `community`。
- 外部直链：写入 `community_post_versions.external_video_url`。
- 互斥约束：同一版本中两种来源最多一个，由接口层校验并返回明确错误。
- 字段加入 `CommunityPostVersion::$fillable`，创建、编辑、管理员创建均随版本保存。

选择版本表的原因：

- 标题、正文、分类本来就存放在版本快照中。
- 审核通过时按版本发布，避免“正文是旧版、视频是新版”的错位。
- 编辑被驳回时，旧版本仍可正常展示。

## 3. 接口设计

### 3.1 发帖与编辑入参

```json
{
  "title": "帖子标题",
  "content": "正文可以包含 https://example.com",
  "image_file_ids": ["01..."],
  "video_file_id": "01...",
  "external_video_url": "https://cdn.example.com/demo.mp4"
}
```

校验规则：

| 字段 | 规则 |
|---|---|
| `video_file_id` | 可选，26 位字符串，必须是本人上传且扫描状态为 `clean` 的 `community` 视频 |
| `external_video_url` | 可选，HTTP(S)，生产环境仅允许 HTTPS，最长 2048 |
| 互斥 | 同时提交时返回 422：“上传视频与外部视频直链只能选择一种” |
| 正文 | 保持原有长度与敏感词校验，不因链接改变 |

实现位置：`apps/api/app/Modules/Community/Http/Controllers/CommunityPostController.php` 的 `input()`。

### 3.2 响应结构

- 帖子详情：顶层返回 `external_video_url`。
- 我的帖子与编辑回显：`latest_version` 返回 `external_video_url`。
- 上传视频：继续通过 `attachments` 返回，前端拼接受控媒体地址。

### 3.3 媒体读取

统一走 `GET /api/v1/community/media/{file}`：

- 校验帖子已发布、未删除、文件属于当前发布版本。
- 校验文件状态为 `clean`，且文件用途为 `community`。
- `followers` 可见帖子必须携带有效签名，不能凭文件 ID 绕过可见范围。
- 视频支持 `Range` 请求，返回 `206`、`Content-Range`、`Accept-Ranges`，保证拖动进度条可用。
- 图片仍返回 `200` 全量内容。

### 3.4 上传链路

1. `POST /api/v1/files/upload-tickets` 创建票据，`purpose=community`。
2. 按票据返回的 `upload_url` 和请求头上传文件。
3. `POST /api/v1/files/{file}/complete` 触发安全扫描。
4. 轮询 `GET /api/v1/files/{file}`，状态为 `clean` 后提交 `video_file_id`。

限制：MP4、MOV、WebM，单文件不超过 100MB，真实 MIME 与扩展名必须匹配。

## 4. 前端交互

### 4.1 发布器

- 初始展示两个入口：“上传视频”和“填写视频直链”。
- 选择一种后隐藏另一入口，支持删除后重新选择。
- 上传中禁用发布与重选，失败展示错误并支持重试。
- 草稿保存视频来源、直链和编辑态。
- 编辑帖子完整回显视频或直链。
- 发布前预览同步展示视频。

实现位置：`apps/user-app/src/pages/community-compose/index.vue`。

### 4.2 列表与详情

- 使用原生 `<video controls>` 播放。
- 上传视频使用带权限的媒体地址，外部直链直接播放。
- 正文按 URL 分段渲染，仅 HTTP/HTTPS 片段生成链接，不使用 `v-html`。

### 4.3 链接打开策略

| 端 | 行为 |
|---|---|
| H5 | 弹窗展示目标域名，确认后 `window.open(url, '_blank', 'noopener,noreferrer')` |
| 小程序 / App | 确认后复制链接，由用户到浏览器打开 |
| 非 HTTP(S) | 按普通文本展示，不生成链接 |

共享实现：`apps/user-app/src/utils/externalLink.ts`。

## 5. 安全与合规

- 上传视频校验真实 MIME、扩展名和 100MB 上限，支持 MP4、MOV、WebM。
- 文件存放在私有存储，扫描通过后才允许读取。
- 外部直链不在服务端抓取，避免 SSRF、盗链转存和版权风险。
- 视频读取校验发布状态、可见性和签名，不能凭文件 ID 越权访问。
- 外链打开前展示域名，降低钓鱼风险。
- 正文按纯文本渲染，链接只通过受控组件跳转。

## 6. 兼容与边界

| 场景 | 处理 |
|---|---|
| 历史帖子无该字段 | 按空值处理，不影响展示 |
| 未选择视频 | 保持纯图文帖 |
| 上传视频与直链同时提交 | 返回 422，明确提示二选一 |
| 外部视频链接失效 | 播放器加载失败，建议展示“视频暂时无法播放”提示 |
| 第三方视频网页 | 仅作为参考链接，不解析播放 |
| 生产协议限制 | 外部直链仅允许 HTTPS |
| 可见性为 followers | 媒体地址必须带签名 |

## 7. 测试与上线

### 7.1 自动化测试

- 创建、审核、编辑外部视频帖子。
- 非法协议、超长 URL、两种来源互斥。
- 上传视频 `Range` 返回 206。
- 正文链接解析单测。
- 列表与详情字段返回。

已覆盖：

- `apps/api/tests/Feature/CommunityPostApiFlowTest.php`
- `apps/user-app/tests/externalLink.test.ts`

### 7.2 人工验收

- 手机 H5 与微信小程序上传视频、播放、拖动。
- 外部直链播放。
- 正文链接打开与复制。
- 编辑回显、草稿恢复。
- 未发布、已删除、`followers` 无签名时无法读取视频。

### 7.3 上线步骤

1. 执行迁移 `2026_12_10_100000_add_external_video_url_to_community_post_versions`。
2. 确认生产对象存储和安全扫描服务可用。
3. 发布用户端 H5 与微信小程序。

## 8. 当前落地状态

- 社区后端字段、互斥校验、Range 播放已实现。
- 用户端发布器上传/直链、草稿回显、列表详情播放、正文链接已实现。
- 本地验证：上传 788KB MP4、审核发布、列表详情、Range 206 均通过。
- 迁移已在本机执行，生产环境待上线时执行。
