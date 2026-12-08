# 圈子动态置顶 / 精华后端开发步骤

## 1. 文档信息

| 项目 | 内容 |
| --- | --- |
| 功能名称 | 圈子动态置顶 / 精华 |
| 当前状态 | 已实现并通过回归测试 |
| 关联前端文档 | [CIRCLE_POST_HIGHLIGHT_UI_SPEC.md](../product/CIRCLE_POST_HIGHLIGHT_UI_SPEC.md) |
| 核心表 | `community_posts`、`circle_members`、`circles` |
| 更新时间 | 2026-12-07 |

## 2. 范围与业务规则

- 圈主可将圈子内已发布动态设为置顶或精华。
- 圈子动态排序：置顶 > 精华 > 发布时间倒序。
- 每个圈子同时最多一个圈主。
- 后台管理员可设置圈主，也可直接置顶/精华动态。
- 置顶/精华只影响圈子动态流，不改变帖子审核状态与社区广场排序。
- 置顶/精华仅在帖子归属圈子时生效。

## 3. 数据层

### 3.1 新增迁移

文件：`apps/api/database/migrations/2026_12_09_040000_add_circle_highlight_to_community_posts_table.php`

给 `community_posts` 增加：

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `circle_pinned_at` | nullable timestamp | 圈子内置顶时间 |
| `circle_featured_at` | nullable timestamp | 圈子内精华时间 |

设计说明：

- 使用时间戳而非布尔值，便于按置顶/精华时间倒序。
- 取消置顶/精华时将对应字段置空。
- 重复设置不会刷新已有时间，保持首次置顶/精华顺序。

回滚：`down()` 删除两列。

### 3.2 模型更新

文件：`apps/api/app/Modules/Community/Models/CommunityPost.php`

- `$fillable` 增加 `circle_pinned_at`、`circle_featured_at`
- `casts()` 增加两个 `datetime`

圈子关联已存在：

- `CommunityPost::circle()` belongsTo `Circle`
- `Circle::posts()` hasMany `CommunityPost`

## 4. 圈子动态排序

文件：`apps/api/app/Modules/Community/Http/Controllers/CommunityPostController.php`

当请求带 `circle_id` 时，使用 `reorder()` 覆盖默认排序：

```sql
ORDER BY
  CASE WHEN circle_pinned_at IS NULL THEN 1 ELSE 0 END,
  circle_pinned_at DESC,
  CASE WHEN circle_featured_at IS NULL THEN 1 ELSE 0 END,
  circle_featured_at DESC,
  published_at DESC,
  id DESC
```

要点：

- 使用 `CASE WHEN ... IS NULL` 兼容 MySQL 与 SQLite。
- 圈子动态下不返回社区推广位。
- 排序仅作用于圈子动态流，社区广场排序逻辑不变。

## 5. 接口序列化

在帖子 `data()` 中补充：

| 字段 | 类型 | 用途 |
| --- | --- | --- |
| `is_pinned` | boolean | 前端展示「置顶」标记、后台开关 |
| `is_featured` | boolean | 前端展示「精华」标记、后台开关 |
| `circle_pinned_at` | string / null | 置顶时间 |
| `circle_featured_at` | string / null | 精华时间 |

前端不自行计算排序优先级，完全以接口返回顺序为准。

## 6. 圈主权限与接口

### 6.1 圈主身份

- 数据来源：`circle_members`
- 条件：`status = active` 且 `role = owner`
- 未指定圈主时，仅后台管理员可管理置顶/精华。

### 6.2 圈主置顶/精华

文件：`apps/api/app/Modules/Circle/Http/Controllers/CirclePostController.php`

```http
PUT /api/v1/circles/{circle}/posts/{post}/highlight
```

请求体（至少一个字段）：

```json
{
  "pinned": true,
  "featured": false
}
```

校验顺序：

1. 圈子已发布。
2. 圈子对当前校区可见（沿用 `campus_database_id`）。
3. 帖子属于当前圈子。
4. 帖子状态为 `published`。
5. 当前用户为该圈子活跃成员。
6. 当前用户角色为圈主，否则返回：

```json
{
  "code": "CIRCLE_OWNER_ONLY",
  "message": "仅圈主可以管理圈子动态。"
}
```

7. `pinned` / `featured` 至少提交一个。

写入规则：

- 置顶：`circle_pinned_at = 原值 ?? now()`
- 取消置顶：`circle_pinned_at = null`
- 精华：`circle_featured_at = 原值 ?? now()`
- 取消精华：`circle_featured_at = null`

响应：

```json
{
  "data": {
    "id": "01H...",
    "is_pinned": true,
    "is_featured": false,
    "circle_pinned_at": "2026-12-07 12:00:00",
    "circle_featured_at": null
  }
}
```

## 7. 后台接口

### 7.1 设置 / 取消圈主

文件：`apps/api/app/Modules/Circle/Http/Controllers/AdminCircleController.php`

```http
PUT /api/v1/admin/circles/{circle}/members/{user}/role
```

请求体：

```json
{ "role": "owner" }
```

逻辑：

- `{user}` 为用户公开 ID。
- 目标用户必须是该圈子活跃成员。
- 事务内先将原圈主降为 `member`。
- 再将目标成员设为 `owner`。
- 保证每圈最多一个圈主。

权限：

- `community.review`
- `admin.recent_verification`

### 7.2 后台置顶 / 精华

```http
PUT /api/v1/admin/circles/{circle}/posts/{post}/highlight
```

- 请求体与响应同圈主接口。
- 校验帖子属于当前圈子。
- 允许对非已发布状态设置标记，但用户端仅展示已发布动态。
- 权限：`community.review` + 最近安全验证。

## 8. 路由与权限

文件：`apps/api/routes/api.php`

用户端：

```php
Route::put('/circles/{circle}/posts/{post}/highlight', [CirclePostController::class, 'highlight'])
    ->middleware('throttle:60,1');
```

后台：

```php
Route::put('/circles/{circle}/members/{user}/role', [AdminCircleController::class, 'updateMemberRole'])
    ->middleware(['admin.permission:community.review', 'admin.recent_verification']);

Route::put('/circles/{circle}/posts/{post}/highlight', [AdminCircleController::class, 'highlightPost'])
    ->middleware(['admin.permission:community.review', 'admin.recent_verification']);
```

说明：

- 用户端依赖登录与校区绑定中间件。
- 后台角色与标记变更需要最近安全验证。
- 帖子路由模型绑定使用 `public_id`。

## 9. 测试

文件：`apps/api/tests/Feature/CirclePostFlowTest.php`

覆盖场景：

- 普通成员置顶返回 403 `CIRCLE_OWNER_ONLY`
- 圈主置顶成功
- 圈主设精华成功
- 圈子动态按置顶 > 精华 > 时间排序
- 置顶动态排在精华之前
- 后台可置顶/精华
- 后台设置新圈主后原圈主自动降级
- 每圈仅一个圈主

测试结果：

- 圈子内容流测试：3 条链路、85 个断言通过
- 社区 / 圈子回归：79 条测试、1212 个断言通过

## 10. 上线与回滚

上线步骤：

1. 部署代码。
2. 执行 `php artisan migrate`。
3. 如启用配置缓存，执行 `php artisan optimize:clear`。
4. 后台为各圈子指定圈主。
5. 验证圈主「管理」入口、置顶/精华排序与后台开关。

回滚注意事项：

- 回滚迁移会删除两个时间字段，已有置顶/精华状态丢失。
- 回滚前确认迁移批次，仅回退对应迁移。
- 回滚代码前先停止后台置顶/精华操作。

## 11. 边界与后续

| 场景 | 行为 |
| --- | --- |
| 未指定圈主 | 用户端无人可管理，仅后台可操作 |
| 圈子删除 | 帖子保留，`circle_id` 置空，标记不在圈子流生效 |
| 帖子被隐藏/删除 | 用户端不展示，后台仍可见标记 |
| 取消标记 | 时间字段清空，动态回到普通排序 |
| 重复置顶 | 保留首次置顶时间，不刷新排序 |
| 跨圈操作 | 帖子不属于该圈子返回 404 |

当前未实现：

- 置顶/精华有效期与自动过期
- 自动置顶规则
- 多条置顶动态手动排序
- 独立操作日志页面（沿用后台审计日志）

性能说明：

- 圈子动态过滤使用 `circle_id` 索引。
- 当前排序包含 `CASE` 表达式，数据量较大时可能产生 filesort；若后续单圈动态量级明显增长，可将置顶/精华动态拆为独立查询后合并，或增加针对性索引。

## 12. 相关实现

- 数据迁移：`apps/api/database/migrations/2026_12_09_040000_add_circle_highlight_to_community_posts_table.php`
- 帖子模型：`apps/api/app/Modules/Community/Models/CommunityPost.php`
- 帖子列表与序列化：`apps/api/app/Modules/Community/Http/Controllers/CommunityPostController.php`
- 圈主管理接口：`apps/api/app/Modules/Circle/Http/Controllers/CirclePostController.php`
- 后台圈子接口：`apps/api/app/Modules/Circle/Http/Controllers/AdminCircleController.php`
- 路由：`apps/api/routes/api.php`
- 回归测试：`apps/api/tests/Feature/CirclePostFlowTest.php`
- 前端 UI 文档：`docs/product/CIRCLE_POST_HIGHLIGHT_UI_SPEC.md`