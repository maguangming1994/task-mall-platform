# 门店管理入口与店铺管理页 功能新增文档

> 文档版本：v1.0  
> 日期：2026-12-09  
> 状态：方案评审稿（待确认后进入开发）  
> 关联页面：后台「门店管理 → 门店审核」列表、店长 PC 工作台、参考商户后台截图

---

## 1. 背景与目标

### 1.1 现状问题

后台「门店管理」目前以列表 + 详情抽屉为主：

- 列表操作列只有「详情 / 复制 ID / 通过 / 驳回 / 编辑 / 暂停 / 关闭」等按钮；
- 点击「详情」打开 880px 宽的抽屉，包含概览、营业与配送、资质证照、评价、营销活动、会员、成员与校区等 Tab；
- 抽屉适合查看，不适合连续、深度地管理一个门店；
- 平台运营想替门店处理商品、库存、订单、活动时，入口分散，操作链路长。

### 1.2 目标

在后台门店列表的操作列新增一个「管理」按钮，点击进入**该门店的独立管理页**（店铺管理页/门店控制台）：

- 页面布局与功能参考商户后台（截图中的商品列表页）；
- 平台管理员可在电脑端直接管理指定门店；
- 复用已有店长 PC 工作台能力，不重复造轮子；
- 严格按权限和校区范围控制，所有写操作可审计；
- 店长端现有功能不受影响。

### 1.3 一句话结论

> 门店列表增加「管理」入口，进入一个以门店为上下文的独立控制台；左侧模块导航 + 右侧业务页面，模块覆盖商品、库存、订单、评价、活动、结算、门店设置等；平台管理员通过后台令牌 + `X-Store-Id` 复用现有 `store-manager` 接口，按 `store.view / store.manage / store.settle / store.printer_manage` 控制读写。

---

## 2. 现状盘点

### 2.1 后台门店管理现状

| 区域 | 现有能力 | 局限 |
|---|---|---|
| 门店审核列表 | 学校筛选、状态筛选、批量显示/隐藏、批量审核 | 操作以审核为主 |
| 详情抽屉 | 概览、营业与配送、资质证照、评价、营销活动、会员、成员与校区 | 抽屉空间有限，不适合长期操作 |
| 门店商品监督 | 全平台商品监督、批量导入、批量编辑、平台下架 | 不是单店完整商品管理 |
| 门店订单 | 全平台门店订单查询，可按 `store_id` 过滤 | 不是门店工作台式的订单处理页 |
| 门店结算 | 全平台结算单、生成、确认、打款 | 与门店页面割裂 |
| 店员管理 | 全平台店员列表、新增、删除、重置 PC 密码 | 不在单店上下文里 |
| 小票机 | 全平台小票机配置、测试、补打 | 不在单店上下文里 |

### 2.2 已有店长 PC 工作台

已实现的 `StoreManagerWorkspace` 已覆盖：

- 门店切换；
- 订单：列表、详情、自提核销、取消；
- 商品：列表、上下架；
- 库存：列表、低库存筛选、库存调整；
- 门店设置：资料、营业状态、配送费用、经纬度；
- 评价：列表、回复；
- 活动：列表、新建、编辑、删除；
- 结算：列表、提醒打款。

这套页面和接口可以直接作为新门店管理页的基础，只需把「店长身份」换成「平台管理员身份」，并补足权限控制、校区校验和更多模块。

### 2.3 参考界面分析（用户截图）

截图是一个商户后台的「商品列表」页，结构如下：

**左侧模块导航**

- 商品：商品列表、批量导入商品、其他平台导入、商品分类
- 店铺、当面付、桌台、订单、财务、统计、应用、直播、小程序、会员卡

**商品列表页**

- 顶部筛选卡片：
  - 商品类型：不限 / 仅外卖 / 仅内用 / 外卖+店内 / 仅商品券活动
  - 其他：不限 / 已售完 / 无照片
  - 排序：不限 / 统一价格 / 独立价格 / 统一库存 / 独立库存
  - 商品名称或编号搜索
  - 新增商品、导出商品
- 表格列：
  - 勾选、ID、缩略图、商品名称、价格（销售价/超级会员价/店内价）、餐盒费、排序、已售、库存、商品类型、商品来源、平台商品分类、是否上架、审核状态、操作
- 行内操作：编辑、删除
- 底部：全选、批量上架/下架/改价/改分类/批量删除

**可借鉴点**

1. 左侧模块导航，单店上下文清晰；
2. 筛选卡片 + 批量操作 + 表格行操作三层结构；
3. 价格、库存、状态同屏展示，减少跳转；
4. 行内开关直接上下架。

**不适用模块**

`当面付`、`桌台`、`直播`、`小程序` 等属于参考系统自有业务，本平台无对应能力，不纳入本次范围。

### 2.4 可复用的现有接口

店长端 `store-manager` 接口已经覆盖大部分门店操作，并且我们已让 `AuthenticateStoreManager` 支持后台管理员令牌 + `X-Store-Id`：

| 模块 | 现有接口 |
|---|---|
| 门店资料 | `GET /store-manager/profile`、`PUT /store-manager/store`、`PUT /store-manager/store/credentials` |
| 分类 | `GET/POST /store-manager/categories`、`PUT/DELETE /store-manager/categories/{id}` |
| 平台商品 | `GET /store-manager/cloud-products`、`POST /store-manager/cloud-products/{id}/import` |
| 商品 | `GET/POST /store-manager/products`、`GET/PUT/DELETE /store-manager/products/{id}`、`POST .../status`、`POST .../batch`、`GET .../import-template`、`POST .../import` |
| 库存 | `GET /store-manager/inventory`、`POST /store-manager/inventory/{sku}/adjust` |
| 订单 | `GET /store-manager/orders`、`GET .../{id}`、`POST .../verify-pickup`、`POST .../cancel`、`POST .../print` |
| 退款 | `GET /store-manager/refunds` |
| 云喇叭配送 | `GET /store-manager/yunlaba/deliveries`、`GET .../{id}`、`POST .../confirm`、`POST .../urge` |
| 评价 | `GET /store-manager/reviews`、`POST .../{id}/reply` |
| 活动 | `GET/POST /store-manager/activities`、`PUT/DELETE .../{id}` |
| 结算 | `GET /store-manager/settlements`、`GET .../{id}`、`GET .../export`、`POST .../remind` |
| 首页装修 | `GET/PUT /store-manager/home-sections` |
| 店员 | `GET/POST /store-manager/members`、`DELETE /store-manager/members/{id}` |
| 小票机 | `GET/POST /store-manager/printers`、`PUT/DELETE .../{id}`、`POST .../test`、`GET /store-manager/print-jobs` |

后台已有、适合店铺页复用的接口：

| 模块 | 现有接口 |
|---|---|
| 门店详情 | `GET /admin/stores/{store}` |
| 经营统计 | `GET /admin/stores/{store}/stats` |
| 会员/顾客 | `GET /admin/stores/{store}/customers` |
| 评价/活动运营 | `GET /admin/stores/{store}/reviews`、`GET/POST /admin/stores/{store}/activities` |
| 结算生成/确认/打款 | `GET /admin/stores/{store}/settlement-preview`、`POST /admin/stores/{store}/settlements`、`POST /admin/store-settlements/{id}/confirm`、`POST /admin/store-settlements/{id}/pay` |
| 小票机 | `GET /admin/store-printers` 等 |

---

## 3. 方案总览

### 3.1 入口设计

在「门店管理 → 门店审核」列表的操作列新增：

```text
[管理] [详情] [复制 ID] [通过/驳回] [编辑] [暂停] [关闭]
```

规则：

- 「管理」按钮使用 `SettingOutlined` 图标，放在「详情」前；
- **仅对拥有 `store.manage` 权限的管理员显示**；`store.view` 只读账号不提供管理入口；
- **所有门店状态都显示「管理」**（审核中/已驳回也可进入，但页面只读并给出状态提示）；
- 点击后进入独立页面，路由建议：`#/store-console?store={store_public_id}`；
- 页面顶部提供「返回门店列表」，保留后台 Tab 行为。

### 3.2 页面布局

参考截图，采用「顶部门店上下文 + 左侧模块导航 + 右侧内容区」：

```text
┌──────────────────────────────────────────────────────────────┐
│ ← 返回门店列表   云喇叭授权测试店  [营业中] [校区] [更多操作] │
├──────────────┬───────────────────────────────────────────────┤
│ 概览          │  面包屑：门店管理 / 云喇叭授权测试店 / 商品列表 │
│ 商品管理      │  ┌─────────────────────────────────────────┐  │
│ 商品分类      │  │ 筛选卡片：关键词 / 分类 / 状态 / 来源 …   │  │
│ 库存          │  ├─────────────────────────────────────────┤  │
│ 订单          │  │ 批量操作：上架 下架 改价 改分类 删除      │  │
│ 退款/售后     │  ├─────────────────────────────────────────┤  │
│ 评价          │  │ 表格                                      │  │
│ 营销活动      │  │                                          │  │
│ 结算财务      │  └─────────────────────────────────────────┘  │
│ 门店设置      │                                               │
│ 首页装修      │                                               │
│ 店员与PC账号  │                                               │
│ 小票机        │                                               │
│ 会员/顾客     │                                               │
│ 经营统计      │                                               │
└──────────────┴───────────────────────────────────────────────┘
```

### 3.3 权限与作用域

新页面不新造一套业务接口，优先复用 `store-manager` 接口：

- 前端继续使用 `Authorization: Bearer {admin_access_token}` + `X-Store-Id: {store_public_id}`；
- 后端 `AuthenticateStoreManager` 已支持后台管理员令牌模式，本次需要扩展权限判定：
  - **入口与基础能力：`store.manage`**（不接受 `store.view` 只读进入）；
  - `store.manage`：可写商品、库存、订单核销/取消、评价回复、活动、门店资料；
  - `store.settle`：控制台内的结算确认/打款按钮仅对此权限显示；
  - `store.printer_manage`：小票机配置与补打（P1）；
- 门店状态：`pending / rejected / suspended / closed` 的门店可进入控制台，但只读并显示状态原因；
- 校区范围：校区代理/区域代理只能进入自己校区绑定范围内的门店；
- 店长角色：继续只允许本人 owner/manager 门店，能力不变；
- 所有写操作记录审计：操作人、门店、模块、动作、前后关键字段、来源标记 `store_console`。

---

## 4. 功能清单

优先级说明：P0 本次必做；P1 紧随其后；P2 视运营需要排期。

### 4.1 概览

| 功能 | 说明 | 接口 | 权限 | 优先级 |
|---|---|---|---|---|
| 门店基础信息 | 名称、Logo、状态、营业状态、校区、地址、店主、评分 | `GET /admin/stores/{store}` | store.view | P0 |
| 今日/近30天经营数据 | 营业额、订单数、客单价、退款、结算 | `GET /admin/stores/{store}/stats` | store.view | P0 |
| 待办提醒 | 待处理订单、待回复评价、待生成结算 | 组合查询 | store.view | P1 |
| 快捷入口 | 商品、订单、评价、结算 | 前端路由 | store.view | P1 |

### 4.2 商品管理

| 功能 | 说明 | 接口 | 权限 | 优先级 |
|---|---|---|---|---|
| 商品列表 | 关键词、分类、状态、来源筛选；分页 | `GET /store-manager/products` | store.view | P0 |
| 新增/编辑商品 | 名称、分类、图片、SKU、价格、库存、属性 | `POST/PUT /store-manager/products` | store.manage | P0 |
| 上下架 | 行内开关/按钮 | `POST /store-manager/products/{id}/status` | store.manage | P0 |
| 批量操作 | 批量上架/下架/改价/改分类/删除 | `POST /store-manager/products/batch` | store.manage | P1 |
| 导入商品 | 下载模板、表格导入 | `GET /store-manager/products/import-template`、`POST /store-manager/products/import` | store.manage | P1 |
| 导出商品 | 按当前筛选导出 | **新增** `GET /store-manager/products/export` | store.manage | P1 |
| 平台商品导入 | 从平台商品库导入 | `GET /store-manager/cloud-products`、`POST .../{id}/import` | store.manage | P1 |
| 下架原因展示 | 展示平台强制下架原因 | 商品列表字段 | store.view | P0 |

### 4.3 商品分类

| 功能 | 说明 | 接口 | 权限 | 优先级 |
|---|---|---|---|---|
| 分类列表 | 门店分类树/列表 | `GET /store-manager/categories` | store.view | P1 |
| 新增/编辑/删除 | 名称、排序、状态 | `POST/PUT/DELETE /store-manager/categories` | store.manage | P1 |

### 4.4 库存

| 功能 | 说明 | 接口 | 权限 | 优先级 |
|---|---|---|---|---|
| 库存列表 | SKU、在库、预占、可售、低库存标记 | `GET /store-manager/inventory` | store.view | P0 |
| 库存调整 | 增加/减少/设置为，带版本号防并发 | `POST /store-manager/inventory/{sku}/adjust` | store.manage | P0 |
| 低库存筛选 | 只看低库存 | 列表参数 | store.view | P0 |

### 4.5 订单

| 功能 | 说明 | 接口 | 权限 | 优先级 |
|---|---|---|---|---|
| 订单列表 | 状态、订单号、金额、时间筛选 | `GET /store-manager/orders` | store.view | P0 |
| 订单详情 | 商品明细、金额、自提码、核销时间 | `GET /store-manager/orders/{id}` | store.view | P0 |
| 自提核销 | 输入 6 位自提码 | `POST /store-manager/orders/{id}/verify-pickup` | store.manage | P0 |
| 取消未支付订单 | 填写原因 | `POST /store-manager/orders/{id}/cancel` | store.manage | P0 |
| 打印订单 | 调用门店小票机 | `POST /store-manager/orders/{id}/print` | store.printer_manage | P1 |
| 云喇叭配送 | 配送单列表、详情、确认、催单 | `/store-manager/yunlaba/deliveries` | store.manage | P2 |

### 4.6 退款/售后

| 功能 | 说明 | 接口 | 权限 | 优先级 |
|---|---|---|---|---|
| 退款列表 | 退款单、状态、金额、原因 | `GET /store-manager/refunds` | store.view | P1 |
| 退款详情 | 明细与处理进度 | 视现有能力补充 | store.view | P1 |

### 4.7 评价

| 功能 | 说明 | 接口 | 权限 | 优先级 |
|---|---|---|---|---|
| 评价列表 | 评分、内容、订单号、回复状态 | `GET /store-manager/reviews` | store.view | P0 |
| 回复/修改回复 | 文本回复 | `POST /store-manager/reviews/{id}/reply` | store.manage | P0 |
| 隐藏/恢复 | 平台侧评价运营 | `/admin/store-reviews/{id}/status` | store.manage | P1 |

### 4.8 营销活动

| 功能 | 说明 | 接口 | 权限 | 优先级 |
|---|---|---|---|---|
| 活动列表 | 满减、新客、自提优惠 | `GET /store-manager/activities` | store.view | P0 |
| 新建/编辑/删除 | 门槛、优惠金额、时间、启用 | `POST/PUT/DELETE /store-manager/activities` | store.manage | P0 |

### 4.9 结算财务

| 功能 | 说明 | 接口 | 权限 | 优先级 |
|---|---|---|---|---|
| 结算单列表 | 账期、应结金额、状态 | `GET /store-manager/settlements` | store.view | P0 |
| 结算单详情 | 明细项 | `GET /store-manager/settlements/{id}` | store.view | P0 |
| 导出结算单 | 导出明细 | `GET /store-manager/settlements/{id}/export` | store.settle | P0 |
| 提醒打款 | 门店侧提醒 | `POST /store-manager/settlements/{id}/remind` | store.manage | P0 |
| 生成/确认/打款 | 平台财务操作 | `/admin/stores/{store}/settlements` 等 | store.settle | P0 |

### 4.10 门店设置

| 功能 | 说明 | 接口 | 权限 | 优先级 |
|---|---|---|---|---|
| 门店资料 | 名称、简介、地址、营业时间、联系电话 | `GET/PUT /store-manager/store` | store.manage（名称/电话仅店主） | P0 |
| 营业状态 | 营业中/休息中 | `PUT /store-manager/store` | store.manage | P0 |
| 配送设置 | 配送费、餐盒费、起送/免配送、配送半径、经纬度 | `PUT /store-manager/store` | store.manage | P0 |
| 资质证照 | 营业执照、食品许可证、环境图 | `PUT /store-manager/store/credentials` | store.manage | P1 |
| 店铺公告/首页 | 公告、首页板块 | `GET/PUT /store-manager/home-sections` | store.manage | P1 |

### 4.11 店员与 PC 账号

| 功能 | 说明 | 接口 | 权限 | 优先级 |
|---|---|---|---|---|
| 店员列表 | 店主/店长/店员/收银/财务 | `GET /store-manager/members` | store.view | P1 |
| 新增/删除店员 | 手机号绑定、角色 | `POST/DELETE /store-manager/members` | store.manage | P1 |
| 重置店长 PC 密码 | 重置为 123456，强制改密 | `POST /admin/store-managers/reset-password` | store.manage | P0 |

### 4.12 小票机

| 功能 | 说明 | 接口 | 权限 | 优先级 |
|---|---|---|---|---|
| 小票机列表 | 绑定状态、型号 | `GET /store-manager/printers` | store.view | P1 |
| 新增/编辑/删除 | 配置与绑定 | `POST/PUT/DELETE /store-manager/printers` | store.printer_manage | P1 |
| 测试打印 | 发送测试小票 | `POST /store-manager/printers/{id}/test` | store.printer_manage | P1 |
| 打印记录 | 任务状态 | `GET /store-manager/print-jobs` | store.view | P1 |

### 4.13 会员/顾客

| 功能 | 说明 | 接口 | 权限 | 优先级 |
|---|---|---|---|---|
| 顾客列表 | 昵称、手机号脱敏、消费、订单数 | `GET /admin/stores/{store}/customers` | store.view | P2 |

### 4.14 经营统计

| 功能 | 说明 | 接口 | 权限 | 优先级 |
|---|---|---|---|---|
| 核心指标 | 营业额、订单、客单价、退款、净收入 | `GET /admin/stores/{store}/stats` | store.view | P1 |
| 趋势图 | 按日/周趋势 | 视现有接口补充 | store.view | P2 |

---

## 5. 关键页面设计

### 5.1 商品列表（参考截图改造）

**筛选区**

- 关键词：商品名称/编号
- 分类：门店分类
- 状态：全部 / 销售中 / 已下架 / 草稿
- 来源：全部 / 平台商品 / 门店自建
- 库存：全部 / 有库存 / 低库存 / 已售罄
- 排序：默认 / 销量 / 价格 / 库存
- 操作：新增商品、导入商品、导出商品

**批量操作**

- 批量上架、批量下架、批量改价、批量改分类、批量删除

**表格列**

| 列 | 说明 |
|---|---|
| 勾选 | 批量操作 |
| 商品 ID | 短 ID 展示，可复制 |
| 缩略图 | 首图 |
| 商品名称 | 名称 + 规格数 |
| 分类 | 门店分类 |
| 价格 | 价格区间 |
| 餐盒费 | 门店/商品维度现有字段 |
| 排序 | 排序值 |
| 销量 | 累计已售 |
| 可售库存 | 所有 SKU 可售之和 |
| 来源 | 平台商品 / 门店自建 |
| 上架状态 | 开关 |
| 审核状态 | 正常 / 平台下架及原因 |
| 操作 | 编辑、库存、删除 |

### 5.2 订单

参考店长工作台现有实现：

- 顶部状态筛选 + 订单号搜索；
- 表格：订单号、状态、门店金额、商品数、下单时间、操作；
- 操作：查看、自提核销、取消（仅未支付）、打印；
- 详情抽屉：商品明细、金额、自提码、核销时间。

### 5.3 门店设置

- 顶部状态提示（营业中/休息中）；
- 表单分区：基础资料、营业与配送、资质证照、首页装修；
- 名称/联系电话仅店主可改，平台管理员进入时按权限禁用；
- 保存后即时刷新门店头部状态。

---

## 6. 后端改造

### 6.1 权限适配（核心）

扩展现有 `AuthenticateStoreManager` 的后台令牌模式：

| 管理员权限 | 控制台能力 |
|---|---|
| `store.view` | 只读进入，所有 GET 放行，写接口拒绝 |
| `store.manage` | 商品、库存、订单、评价、活动、门店资料可写 |
| `store.settle` | 结算相关接口可写 |
| `store.printer_manage` | 小票机相关接口可写 |
| 校区代理/区域代理 | 仅允许 `store` 校区在其授权校区内 |

实现建议：

- 新增 `StoreConsoleCapability` 服务，统一返回 `can_view / can_manage / can_settle / can_print`；
- 在 `AuthenticateStoreManager` 解析后台令牌后，绑定 `console_capabilities` 到请求属性；
- 对写接口增加 `EnsureStoreConsoleWritable` 中间件（或在各控制器入口校验），只读账号返回 403；
- 保留店长端原有逻辑，不改变 `store_manager` 角色行为。

### 6.2 新增接口

| 接口 | 说明 |
|---|---|
| `GET /admin/stores/{store}/console-context` | 返回门店摘要、校区、当前管理员能力、待办数量 |
| `GET /store-manager/products/export` | 商品导出（按筛选条件） |

### 6.3 审计

新增统一审计字段：

- `admin_id`、`store_id`、`module`、`action`、`target_id`、`before`、`after`、`source=store_console`、`ip`、`user_agent`；
- 覆盖商品新增/编辑/上下架/批量、库存调整、订单核销/取消、评价回复、活动增删改、门店设置、结算生成/确认/打款。

### 6.4 兼容性

- 店长端（手机 + 店长 PC 工作台）接口路径和返回结构保持不变；
- 后台管理员令牌模式仅新增权限判定，不改变原有店长会话模式；
- 历史门店缺少 `store_members` 店主记录时，继续使用现有 `owner_user_id` 兼容逻辑。

---

## 7. 前端改造

### 7.1 入口

修改 `StoresPage` 门店列表操作列，新增「管理」按钮：

```tsx
<Button
  type="link"
  size="small"
  icon={<SettingOutlined />}
  disabled={!canManage && !canView && !canSettle}
  onClick={() => navigate(`/store-console?store=${record.id}`)}
>
  管理
</Button>
```

### 7.2 路由

- 新增页面 `/store-console`；
- 该页面为「隐藏页」：不出现在左侧菜单，但可被路由解析；
- 需要对 `findRoute` 做两处小改造：
  1. 匹配时忽略 `?query`；
  2. 新增 `hidden` 页面标记，侧边栏过滤、路由解析保留。
- 门店 ID 通过 query 传递，刷新后可恢复。

### 7.3 组件拆分

```text
features/store-console/
  StoreConsolePage.tsx          // 顶部门店上下文 + 左侧导航 + 内容区
  ConsoleOverview.tsx
  ConsoleProducts.tsx
  ConsoleCategories.tsx
  ConsoleInventory.tsx
  ConsoleOrders.tsx
  ConsoleRefunds.tsx
  ConsoleReviews.tsx
  ConsoleActivities.tsx
  ConsoleSettlements.tsx
  ConsoleSettings.tsx
  ConsoleHomeSections.tsx
  ConsoleMembers.tsx
  ConsolePrinters.tsx
  ConsoleCustomers.tsx
  ConsoleStats.tsx
```

可复用：

- `features/manager/StoreManagerWorkspace.tsx` 中的订单、商品、库存、评价、活动、结算逻辑；
- `apps/admin-web/src/api/admin.ts` 的 `managerRequest(path, storeId, init)`；
- 现有 AntD 表格、抽屉、表单风格与 `xq` 设计组件。

### 7.4 权限态

- 只读账号：隐藏/禁用新增、编辑、删除、开关；
- 无 `store.settle`：结算模块只读；
- 无 `store.printer_manage`：小票机模块只读或隐藏；
- 门店暂停/关闭：页面顶部提示，写操作按现有规则禁用。

---

## 8. 分期计划

### P0（首批上线）

- 门店列表「管理」入口（所有门店状态显示，仅 `store.manage` 可见）；
- 独立门店控制台框架（顶部上下文 + 左侧导航）；
- 概览、商品列表与上下架、库存、订单、评价、活动、结算只读、门店设置；
- **首页装修、资质证照**；
- 权限适配、校区校验、审计；
- 店长 PC 密码重置入口。

### P1

- 商品新增/编辑、批量操作、导入导出、平台商品导入；
- 商品分类；
- 店员管理、小票机；
- 经营统计。

### P2

- 退款/售后详情；
- 云喇叭配送；
- 会员/顾客；
- 趋势图表、更多运营分析。

---

## 9. 验收标准

1. 门店列表出现「管理」按钮，点击进入对应门店控制台；
2. 页面顶部正确展示门店名称、状态、校区，可返回列表；
3. `store.view` 账号只能查看，所有写按钮禁用且接口返回 403；
4. `store.manage` 账号可完成商品上下架、库存调整、订单核销/取消、评价回复、活动编辑、门店资料保存；
5. `store.settle` 账号可查看并导出结算，执行确认/打款；
6. 校区代理无法进入非本校门店，接口返回明确错误；
7. 店长端原有功能全部回归通过；
8. 所有写操作产生审计记录；
9. 前后端构建、类型检查、相关测试通过。

---

## 10. 风险与待确认

### 10.1 风险

| 风险 | 说明 | 应对 |
|---|---|---|
| 权限放大 | 后台令牌复用店长接口，若只读账号能写 | 统一能力中间件，写接口强制校验 |
| 校区越权 | 校区代理通过改 `X-Store-Id` 访问他校门店 | 每次请求校验门店校区归属 |
| 审计缺失 | 平台代操作无法追溯 | 所有写接口统一审计 |
| 历史数据 | 老门店缺少成员记录 | 沿用店主兼容逻辑 |
| 导出压力 | 商品导出数据量大 | 限制单次导出条数、异步导出 |

### 10.2 已确认结论（2026-12-09）

1. 「管理」按钮**不只对营业中门店显示**：所有门店状态都显示入口。
2. `store.view` **不允许**进入管理页，也不提供只读管理入口；入口权限为 `store.manage`。
3. P0 **包含**首页装修与资质证照，不后置到 P1。
4. 结算的确认/打款**仅允许**拥有 `store.settle` 权限的账号操作。

仍未确认、按建议执行的事项：

- 控制台顶部切换门店：P1 再做。
- 商品分类：P1；其他平台导入：不纳入。
- 商品批量操作与导出：P1。

---

## 11. 需求确认清单

- [x] 入口位置：门店审核列表操作列，「详情」前
- [x] 页面形态：独立路由页（非抽屉）
- [x] 所有门店状态显示管理入口
- [x] 入口权限：`store.manage`（`store.view` 不进入）
- [x] P0 模块：概览、商品列表/上下架、库存、订单、评价、活动、结算只读、门店设置、首页装修、资质证照
- [x] 结算确认/打款：仅 `store.settle`
- [x] 校区代理只能管理本校门店
- [x] 所有写操作需要审计
