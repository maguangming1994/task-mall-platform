# 达人入驻申请审核流程

> 适用系统：任务商城平台（task-mall-platform）
> 业务模块：达人中心 `module_talent`
> 文档版本：v1.0（2026-12-07）
> 适用端：小程序达人申请端、管理后台达人审核端

---

## 1. 文档目的与范围

本文档说明「达人/博主」入驻申请从提交、系统校验、后台审核、身份生效到通知反馈的完整流程，供产品、运营、审核人员、客服与研发使用。

覆盖范围：

- 达人入驻申请提交与材料要求
- 系统自动校验规则
- 后台审核操作与权限
- 审核通过后的数据生成与身份生效
- 驳回、重新提交与异常处理
- 校区隔离、敏感信息与通知规则

不覆盖范围：

- 达人商务合作录入与结算（见《达人博主角色入驻与商务结算实施计划》P2）
- 达人专属任务、资料自助维护（P3，已上线，另行说明）
- 历史台账导入（使用 `talent:import-legacy` 命令）

---

## 2. 角色与权限

| 角色 | 权限 | 可执行操作 |
|---|---|---|
| 达人申请人 | 无后台权限 | 提交申请、查看进度、查看驳回原因、重新提交 |
| 校区代理 `campus_agent` | `talent.view`、`talent.review` | 查看本校申请、审核本校申请 |
| 运营管理员 `operations_admin` | `talent.view`、`talent.review`、`talent.manage`、`talent.business_manage` | 审核申请、管理达人状态 |
| 平台管理员 `platform_admin` | `talent.view`、`talent.review` | 查看与审核申请 |
| 客服 `customer_service` | `talent.view` | 查看达人资料与申请 |
| 财务 `finance` | `talent.view`、`talent.settle` | 查看达人、处理结算 |
| 审计 `auditor` | `talent.view` | 只读查看 |
| 超级管理员 `super_admin` | 全部权限 | 全量操作 |

说明：

- `talent.review` 是审核通过/驳回的唯一权限。
- `talent.manage` 用于停用/恢复达人主档，不等同于审核权限。
- 后台导航入口：达人审核 `/talent/applications`、达人库 `/talent/library`。

---

## 3. 申请前置条件

申请人必须同时满足：

1. 已登录且账号状态正常。
2. 已完成实名认证，实名状态为 `verified`。
3. 已绑定学校（`users.campus_id` 不为空）。
4. 当前不是达人（`users.is_talent = false`）。
5. 不存在审核中的达人申请。
6. 达人中心模块 `module_talent` 已对当前校区/端开启。

任一条件不满足，提交会被拒绝并返回对应错误提示。

---

## 4. 申请信息与校验规则

### 4.1 基础资料

| 字段 | 必填 | 规则 |
|---|---|---|
| 主营平台 `primary_platform_code` | 是 | 必须命中达人平台字典 |
| 达人昵称 `nickname` | 是 | 最长 80 字 |
| 性别 `gender` | 否 | `male` / `female` / `unknown` / `org`，默认 `unknown` |
| 达人类型 `talent_types` | 是 | 1–15 个，必须命中达人类型字典 |
| 达人微信 `wechat` | 是 | 2–64 字，加密存储并生成 hash |
| 手机号 `phone` | 是 | 中国大陆手机号：`1[3-9]` 开头 11 位 |
| 个人简介 `intro` | 否 | 最长 500 字 |
| 资质材料 `materials` | 否 | 最多 10 条，每条最长 500 字（链接或说明） |

### 4.2 平台账号

至少填写 1 个，最多 10 个。每个账号包含：

| 字段 | 必填 | 规则 |
|---|---|---|
| 平台 `platform_code` | 是 | 必须命中达人平台字典 |
| 达人 ID `account_id` | 是 | 最长 100 字，同平台下用于唯一识别 |
| 账号昵称 `account_nickname` | 否 | 最长 80 字 |
| 主页链接 `homepage_url` | 否 | 合法 URL，最长 500 字 |
| 粉丝数 `follower_count` | 否 | 非负整数 |
| 点赞数 `like_count` | 否 | 非负整数 |
| 收藏数 `collect_count` | 否 | 非负整数 |

### 4.3 账号唯一性（指纹）

系统使用账号指纹做跨申请、跨主档去重：

```text
fingerprint = sha256(lower(platform_code) + "|" + lower(trim(account_id)))
```

命中以下任一情况即拒绝：

1. 同一份申请内出现重复平台账号。
2. 该账号已存在于达人主档 `talent_accounts`。
3. 该账号存在于其他 `pending` 或 `approved` 的申请中。

> 被驳回的申请不占用账号指纹，申请人修改后可以重新提交。

### 4.4 字典

- 平台字典：`talent_platforms`（小红书、抖音、快手、微博、B站、逛逛、得物、京东、视频号、知乎）。
- 类型字典：`talent_types`（美妆护肤、时尚穿搭、美食探店、校园生活、学习成长、职场干货、数码科技、游戏电竞、健身运动、旅行户外、母婴亲子、家居好物、影视娱乐、音乐舞蹈、摄影剪辑、情感、萌宠、才艺、知识科普、健康养生、财经）。
- 服务端做字典白名单兜底，前端字典加载失败不影响服务端校验。

---

## 5. 端到端流程

```mermaid
flowchart TD
    A[申请人进入达人中心] --> B{module_talent 是否开启}
    B -- 否 --> B1[入口隐藏 / 提示模块未开放]
    B -- 是 --> C{是否已登录}
    C -- 否 --> C1[跳转登录]
    C -- 是 --> D{实名认证 verified?}
    D -- 否 --> D1[提示先实名认证]
    D -- 是 --> E{已绑定学校?}
    E -- 否 --> E1[提示先绑定学校]
    E -- 是 --> F{已是达人?}
    F -- 是 --> F1[进入达人中心]
    F -- 否 --> G{存在审核中申请?}
    G -- 是 --> G1[进入申请进度页]
    G -- 否 --> H[填写资料与平台账号]
    H --> I[提交申请]
    I --> J[服务端二次校验]
    J -- 失败 --> J1[返回具体字段错误]
    J -- 成功 --> K[写入申请 + 账号明细<br/>状态 pending]
    K --> L[发送“申请已提交”通知]
    L --> M[后台达人审核列表]
    M --> N{审核结论}
    N -- 通过 --> O[事务内生成达人主档/账号/类型]
    O --> P[授予 is_talent 身份]
    P --> Q[发送审核通过通知]
    N -- 驳回 --> R[必须填写驳回原因]
    R --> S[状态 rejected]
    S --> T[发送驳回通知]
    T --> U[申请人修改后重新提交]
    U --> I
```

---

## 6. 审核状态机

```mermaid
stateDiagram-v2
    [*] --> pending: 提交申请
    pending --> approved: 审核通过
    pending --> rejected: 审核驳回（必填原因）
    approved --> [*]: 生成达人主档与身份
    rejected --> pending: 修改后重新提交
    pending --> withdrawn: 预留（当前未开放）
    withdrawn --> [*]
```

| 状态 | 含义 | 可执行操作 |
|---|---|---|
| `pending` | 待审核 | 后台通过 / 驳回；申请人查看进度 |
| `approved` | 已通过 | 已生成达人主档，无审核操作 |
| `rejected` | 已驳回 | 查看驳回原因，重新提交新申请 |
| `withdrawn` | 已撤回 | 状态预留，当前无小程序撤回入口 |

说明：每次重新提交都会创建新的申请记录，历史申请保留可追溯。

---

## 7. 后台审核流程

### 7.1 进入审核列表

- 后台路径：`达人合作 → 达人审核`，对应 `/talent/applications`。
- 默认筛选「待审核」，支持按状态、主营平台、关键词筛选。
- 列表展示：达人昵称、平台用户、主营平台、达人类型、账号数、粉丝合计、状态、提交时间。

关键词匹配范围：

- 达人昵称
- 平台用户昵称

### 7.2 查看详情

点击「查看」打开申请详情，审核人员应核对：

1. 达人昵称、性别、简介是否完整。
2. 主营平台是否为该达人主要运营平台。
3. 达人类型是否与内容方向一致。
4. 每个平台账号的达人 ID、昵称、主页链接是否真实可访问。
5. 粉丝/点赞/收藏数据是否明显异常。
6. 达人微信、手机号是否可联系（默认脱敏展示）。
7. 资质材料是否与申请身份相关。
8. 是否与已有达人账号重复（系统已自动拦截，人工仍可复核）。

### 7.3 审核通过

操作：详情弹窗点击「通过」→ 二次确认「确认通过」。

服务端在同一个数据库事务内完成：

1. 锁定申请记录，确认状态仍为 `pending`。
2. 校验用户存在且当前没有达人主档。
3. 创建达人主档 `talent_profiles`：
   - 绑定 `user_id`、`campus_id`
   - `source = application`
   - 写入昵称、性别、主营平台、加密微信/手机、简介
   - 汇总所有账号的粉丝/点赞/收藏
   - `status = active`
   - 记录审核管理员与通过时间
4. 将申请中的平台账号复制到 `talent_accounts`：
   - 写入账号指纹，保证全局唯一
   - 主营平台对应账号标记 `is_primary = true`
5. 将达人类型复制到 `talent_profile_types`。
6. 更新申请：`status = approved`、审核人、审核时间。
7. 更新用户：`is_talent = true`、`talent_approved_at = now()`。

事务成功后发送「达人入驻审核通过」通知。

> 达人身份不会自动授予 `can_publish_tasks`，发布任务仍需走原有任务发布授权流程。

### 7.4 审核驳回

操作：详情弹窗点击「驳回」→ 填写驳回原因 → 「确认驳回」。

规则：

- **驳回原因必填**，最多 255 字。
- 驳回后申请状态变为 `rejected`，记录审核人、原因与审核时间。
- 已占用的账号指纹释放，申请人可修改资料或账号后重新提交。
- 发送「达人入驻审核未通过」通知，通知内容包含驳回原因。

常见驳回原因建议：

| 场景 | 建议原因 |
|---|---|
| 账号信息不真实 | 平台账号 ID 或主页链接无法核实，请修改后重新提交 |
| 数据明显异常 | 粉丝/点赞数据与实际主页不符，请更新真实数据 |
| 资料不完整 | 达人类型、简介或资质材料不完整 |
| 联系方式无效 | 微信或手机号无法联系，请填写有效联系方式 |
| 账号重复 | 该平台账号已被其他达人绑定 |
| 内容方向不符 | 当前平台内容与所选达人类型不匹配 |

### 7.5 审核后达人状态管理

审核通过后，达人进入「达人库」：

- 正常状态 `active`：可参与合作与结算。
- 停用状态 `suspended`：不可创建新结算，需 `talent.manage` 权限操作。
- 停用/恢复不会撤销 `is_talent`，但会影响结算前置校验。

---

## 8. 接口清单

### 8.1 申请人端

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/v1/me/talent/meta` | 获取平台、类型、性别字典 |
| GET | `/api/v1/me/talent/applications` | 我的申请列表与进度 |
| POST | `/api/v1/me/talent/applications` | 提交入驻申请 |
| GET | `/api/v1/me/talent/center` | 达人中心（资料/合作/收益） |

### 8.2 管理后台

| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/api/v1/admin/talent/applications` | `talent.view` | 申请列表与筛选 |
| POST | `/api/v1/admin/talent/applications/{application}/review` | `talent.review` | 通过或驳回 |
| GET | `/api/v1/admin/talent/profiles` | `talent.view` | 达人库列表 |
| GET | `/api/v1/admin/talent/profiles/{profile}` | `talent.view` | 达人详情 |
| POST | `/api/v1/admin/talent/profiles/{profile}/status` | `talent.manage` | 停用 / 恢复 |
| GET | `/api/v1/admin/talent/report` | `talent.view` | 达人运营概览 |
| GET | `/api/v1/admin/talent/profiles/export` | `talent.view` | 导出达人 CSV |

审核请求示例：

```json
{
  "decision": "approve"
}
```

```json
{
  "decision": "reject",
  "remark": "平台账号主页无法访问，请核实后重新提交"
}
```

---

## 9. 通知规则

| 场景 | 通知场景码 | 接收人 | 渠道 |
|---|---|---|---|
| 申请已提交 | `talent_application_submitted` | 申请人 | 站内信 |
| 审核通过 | `talent_application_approved` | 申请人 | 站内信、微信小程序 |
| 审核驳回 | `talent_application_rejected` | 申请人 | 站内信、微信小程序 |
| 结算到账 | `talent_settlement_credited` | 达人 | 站内信、微信小程序 |

通知点击跳转：

- 提交/驳回 → `pages-talent/progress`
- 审核通过/结算到账 → `pages-talent/center`

---

## 10. 校区隔离与数据安全

### 10.1 校区隔离

- 申请写入 `campus_id`（来自用户当前学校）。
- 后台列表按管理员校区上下文过滤。
- 审核时校验申请 `campus_id` 与管理员校区上下文：
  - 不一致 → 返回 403，提示无权审核该学校申请。
  - 跨校区不可见、不可审。

### 10.2 敏感信息

- 达人微信、手机号使用 Laravel `encrypted` 加密存储。
- 同时保存 `wechat_hash`、`phone_hash`，用于后续查重与匹配。
- 后台默认脱敏展示；仅拥有 `user.view_sensitive` 权限时展示完整值。
- 达人端仅能查看自己的资料与申请。

### 10.3 并发与幂等

- 审核通过使用 `lockForUpdate` 锁定申请，避免重复审核。
- 达人主档对 `user_id` 唯一，防止重复生成。
- 平台账号指纹唯一，防止重复绑定。
- 重复点击审核会提示「该申请已处理」。

---

## 11. 异常处理

| 异常 | 触发条件 | 处理方式 |
|---|---|---|
| 未实名 | 实名状态非 `verified` | 提示先完成实名认证 |
| 未绑定学校 | `campus_id` 为空 | 提示先绑定学校 |
| 已是达人 | `users.is_talent = true` | 提示无需重复申请，引导进入达人中心 |
| 重复待审 | 已有 `pending` 申请 | 提示审核中，引导查看进度 |
| 账号重复 | 指纹命中主档或其他申请 | 提示该平台账号已被绑定或已在申请中 |
| 字典无效 | 平台/类型 code 不在白名单 | 返回具体字段错误 |
| 手机号无效 | 不符合大陆手机号规则 | 返回手机号格式错误 |
| 跨校区审核 | 管理员校区与申请校区不一致 | 返回 403 |
| 申请已处理 | 非 `pending` 状态再次审核 | 返回「该申请已处理」 |
| 驳回未填原因 | `remark` 为空 | 返回「驳回时必须填写原因」 |
| 模块未开启 | `module_talent` 关闭 | 入口隐藏或提示模块未开放 |

---

## 12. 审核操作检查清单

审核人员每次审核建议按以下顺序检查：

- [ ] 申请人实名认证状态正常
- [ ] 达人昵称与平台账号昵称无明显冲突
- [ ] 主营平台与账号列表一致
- [ ] 每个账号的达人 ID、主页链接真实可访问
- [ ] 粉丝/点赞/收藏数据与主页基本一致
- [ ] 达人类型与内容方向匹配
- [ ] 微信、手机号可联系
- [ ] 资质材料与申请身份相关
- [ ] 无重复账号（系统已拦截，人工复核）
- [ ] 驳回时填写清晰、可执行的修改建议

建议审核时效：工作日内 24 小时内完成首次审核。该时效为运营建议，不作为系统强制规则。

---

## 13. 验收与测试覆盖

自动化测试位置：

- `apps/api/tests/Feature/Talent/TalentApplicationTest.php`
  - 未实名拦截
  - 提交 → 通过 → 生成主档与达人身份
  - 重复待审拦截
  - 驳回必填原因、驳回后重新提交
  - 重复平台账号拦截
  - 非法字典值拦截
  - 自助修改资料与账号管理
  - 达人报表与 CSV 导出
- `apps/api/tests/Feature/Talent/TalentCampusIsolationTest.php`
  - 跨校区列表不可见
  - 跨校区审核 403
- `apps/api/tests/Feature/Talent/TalentImportTest.php`
  - 历史台账导入与账号去重

手工验收路径：

1. 小程序提交申请 → 后台待审核列表出现记录。
2. 后台查看详情 → 通过 → 小程序用户 `is_talent` 生效，达人中心可访问。
3. 后台驳回并填写原因 → 小程序进度页展示原因并可重新提交。
4. 使用重复平台账号提交 → 被系统拦截。
5. 校区代理审核其他校区申请 → 403。

---

## 14. 上线与运维注意

1. 部署环境执行迁移：`php artisan migrate`。
2. 初始化字典与权限：
   ```bash
   php artisan db:seed --class=TalentDictionarySeeder
   php artisan db:seed --class=RbacSeeder
   ```
3. `module_talent` 默认未上线，需要在运营后台为目标校区/端开启后，小程序入口才会显示。
4. 历史达人数据先使用试运行校验：
   ```bash
   php artisan talent:import-legacy "入录模版.xlsx" --dry-run --campus=1
   ```
   确认报告无误后再去掉 `--dry-run` 正式导入。
5. 敏感字段展示依赖 `user.view_sensitive`，请按最小权限原则分配。

---

## 15. 相关文档

- 《达人博主角色入驻与商务结算实施计划》
- 数据库表：`talent_applications`、`talent_application_accounts`、`talent_profiles`、`talent_accounts`、`talent_profile_types`
- 后台页面：`apps/admin-web/src/features/talent/TalentApplicationPage.tsx`
- 后端服务：`apps/api/app/Modules/Talent/Services/TalentApplicationService.php`
- 小程序页面：`apps/user-app/src/pages-talent/apply.vue`、`progress.vue`、`center.vue`