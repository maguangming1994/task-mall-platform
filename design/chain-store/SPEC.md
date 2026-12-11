# 连锁店功能 · 设计规格（v1）

> 状态：**待确认** · 关联原型：`design/chain-store/index.html`
> 决策基线（已与需求方确认）：① 连锁品牌 + 餐饮公司双主体都做；② 食堂档口 = 现有 `Store`，通过归组管理；③ 结算财务仅做**汇总视图**，不改变现有资金流；④ 品牌跨校区复制 = 在目标校区**新建独立 Store**（克隆）。

---

## 1. 背景与目标

### 现状（已具备的基础）
- `Store` 已有主校区 `campus_id`，并通过 `store_campuses` 关联表支持**一店开通多校区**（管理后台已有开通/停用接口 `AdminStoreController::campusStatus`）。
- 商品 `StoreProduct`、库存 `StoreInventory`、结算单 `StoreSettlement` 均已带 `campus_id`，**已按校区隔离**。
- 结算单已按 `(store_id, campus_id)` 维度生成，状态 `pending → confirmed → paid` 流转完整。
- 有「云商品库」可跨门店导入商品模板。

### 缺口（本次补齐）
- 没有「品牌」主体把同一品牌的跨校区门店归组，也没有「一键把品牌店复制到新校区」的动作。
- 没有「餐饮公司 / 食堂」主体把一个校区内的多个档口归组，也没有跨档口的**汇总结算与财务管理**视图。
- 没有面向「连锁 / 餐饮公司」的独立管理入口与权限。

### 目标
1. **连锁品牌**：运营可创建品牌、指定模板门店，一键克隆到任意目标校区，生成独立门店（独立库存 / 独立结算），并能跨校区汇总查看经营与结算。
2. **餐饮公司**：运营可在某校区创建餐饮公司，把本校区内的多个档口（Store）归到该公司名下，统一查看档口列表与跨档口的汇总结算 / 财务导出。
3. **不破坏**现有门店审核、下单、结算、资金流；新功能为**叠加层**。

### v1 范围与非目标
- ✅ v1 全部在**平台运营管理后台（admin-web）**操作与查看。
- ❌ v1 不做「餐饮公司 / 品牌方自助登录端」（独立 auth 与端外 UI），列为 Phase 2 可选。
- ❌ v1 不改变资金流：结算仍按单个 `Store` 生成与打款；品牌 / 公司视图仅为**只读聚合**。
- ❌ v1 不做品牌方自主开店申请流程（克隆由运营发起）。

---

## 2. 概念模型

```
                    ┌──────────────────────────┐
                    │      连锁品牌 ChainBrand    │  跨校区
                    │  (蜜雪冰城 / 正新鸡排…)     │
                    │  template_store_id ─────┐ │
                    └───────────┬──────────────┘ │
                                │ chain_brand_id │ │
                ┌───────────────┼───────────────┤ │
                ▼               ▼               ▼ │
        ┌────────────┐  ┌────────────┐  ┌────────────┐
        │ Store A校  │  │ Store B校  │  │ Store C校  │◄┘ 模板门店
        │ (独立库存)  │  │ (独立库存)  │  │ (独立库存)  │
        └────────────┘  └────────────┘  └────────────┘
              │
              │ catering_company_id（可同时归组）
              ▼
   ┌──────────────────────────┐
   │  餐饮公司 CateringCompany  │  本校区内
   │  campus_id = A校          │
   │  (运营 A 校某食堂的公司)    │
   └───────────┬──────────────┘
               │ 归组多个档口
       ┌───────┼────────┐
       ▼       ▼        ▼
   Store档口1  Store档口2  Store档口3   （均为现有 Store，campus_id = A校）
```

- 一个 `Store` 可同时拥有 `chain_brand_id`（属于某连锁品牌）与 `catering_company_id`（属于某餐饮公司的档口），两者独立、可并存。
- **克隆的产物是全新的 `Store` 行**：`campus_id` = 目标校区，`chain_brand_id` = 品牌，拥有独立的商品 / 库存 / 结算单。
- **餐饮公司归组不改写门店数据模型**：仅在 `stores` 表上打一个 `catering_company_id` 标签；档口仍是现有 `Store`。

---

## 3. 数据模型

### 3.1 新增表

#### `chain_brands`（连锁品牌）
| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint PK | |
| public_id | string ULID | 对外标识，unique |
| name | string | 品牌名称 |
| logo_url | string nullable | 品牌 Logo |
| description | text nullable | 品牌简介 |
| contact_name | string nullable | 联系人 |
| contact_phone | string nullable | 联系电话 |
| status | string | `active` / `suspended`，默认 active |
| commission_rate_bps | integer nullable | 克隆新店默认佣金（万分比）；空则沿用平台默认 500 |
| template_store_id | bigint FK→stores nullable | 克隆源模板门店 |
| owner_user_id | bigint FK→users nullable | 品牌归属用户（预留，v1 可不填） |
| created_by_admin_id | bigint FK→admin_users nullable | |
| timestamps | | |

索引：`name`；`status`。

#### `catering_companies`（餐饮公司）
| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint PK | |
| public_id | string ULID | unique |
| name | string | 公司名称 |
| campus_id | bigint FK→campuses | 所属校区（restrict） |
| contact_name | string nullable | |
| contact_phone | string nullable | |
| license_no | string nullable | 营业执照号 |
| license_expire_at | date nullable | |
| status | string | `active` / `suspended` |
| created_by_admin_id | bigint FK→admin_users nullable | |
| timestamps | | |

索引：`campus_id`；`(campus_id, status)`。

#### `store_clone_logs`（克隆审计）
| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint PK | |
| chain_brand_id | bigint FK→chain_brands | |
| source_store_id | bigint FK→stores | 模板门店 |
| target_store_id | bigint FK→stores nullable | 生成的新店 |
| target_campus_id | bigint FK→campuses | |
| status | string | `success` / `failed` |
| error | text nullable | 失败原因 |
| created_by_admin_id | bigint FK→admin_users nullable | |
| created_at | | |

### 3.2 现有表字段新增

#### `stores` 表新增
| 字段 | 类型 | 说明 |
|---|---|---|
| chain_brand_id | bigint FK→chain_brands nullable | 所属连锁品牌 |
| catering_company_id | bigint FK→catering_companies nullable | 所属餐饮公司（档口归组） |

索引：`chain_brand_id`；`catering_company_id`。

> 不强制 `(chain_brand_id, campus_id)` 唯一：允许同一品牌在同一校区开多家店；不强制公司与校区一致在 DB 层，由 Service 层校验（档口 campus_id 必须等于公司 campus_id）。

---

## 4. 克隆（复制到校区）逻辑

入口：`POST /admin/chain-brands/{brand}/clone`

请求体：
```json
{
  "target_campus_id": "camp_xxx",
  "new_store_name": "蜜雪冰城（B 大学店）",
  "copy": {
    "categories": true,
    "products": true,
    "home_sections": true,
    "settings": true
  }
}
```

前置校验：
- 品牌 `status = active` 且已设置 `template_store_id`。
- 目标校区存在且未停用。
- `new_store_name` 非空（默认 = 模板店名 + 「（校区名店）」）。

执行（单一事务）：
1. 以模板门店为源，复制以下字段生成新 `Store`：`name`（用传入名）、`logo_url`、`description`、`contact_phone`、`address`（清空，待新店填写）、`business_hours`、`commission_rate_bps`（品牌有则用品牌，否则源门店）、`min_order_amount`、`package_fee_amount`、`delivery_minutes`、`delivery_radius_meters`、`support_delivery`、`support_pickup`、`tags`、`announcement`、`home_sections`、`low_stock_threshold`。
2. 新门店：`campus_id` = 目标校区，`chain_brand_id` = 品牌，`owner_user_id` = 模板门店 `owner_user_id`（保持运营者可访问，可后续改派），`status` = **`active`**（品牌已审核，克隆即开业；操作记审计），`rating_avg/count` 归零。
3. `Store::booted` 自动创建主校区 `store_campuses` 关联。
4. 若 `copy.categories`：复制模板门店全部分类 → 新门店分类行（重建 id 映射）。
5. 若 `copy.products`：复制模板门店全部在售 / 草稿商品 → 新门店商品，`campus_id` = 目标校区，`status` = **`draft`**（沿用云商品导入 UX：价格/库存预填，新店复核后上架）；同步复制 SKU 与分类映射；不复制 `sold_count`、不复制历史库存（新门店库存初始为 0，待录入）。
6. 若 `copy.home_sections`：已在第 1 步复制。
7. 写 `store_clone_logs` 成功记录 + 审计日志。
8. 返回新门店 `public_id`。

> 成员（`StoreMember`）**不复制**，新店仅店主自动获得 owner 成员（由现有开店逻辑保证）；装修之外的活动、评价、打印机不复制。

---

## 5. 结算汇总（只读聚合）

不新建结算单，仅对现有 `store_settlements` 做聚合查询。

### 品牌视角汇总
- 范围：`StoreSettlement.store_id IN (品牌下所有门店 id)`。
- 指标：`gross_amount` / `refunded_amount` / `net_amount` / `commission_amount` / `distribution_amount` / `item_count` 合计；按 `status` 分组计数；按校区分组的小计。
- 列表：分页返回品牌下各门店各结算单，支持按校区、状态、账期筛选；导出 xlsx。

### 餐饮公司视角汇总
- 范围：`StoreSettlement.store_id IN (公司下所有档口 id)`（这些档口 `campus_id` 相同 = 公司校区）。
- 指标：同上合计；按档口分组小计。
- 列表 / 导出同上。

导出复用 `App\Common\Support\XlsxSpreadsheet`。

---

## 6. 接口清单（admin）

均挂在现有 admin 鉴权下，权限码（navCode）`chain_brands`、`catering_companies`。

### 连锁品牌
| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/v1/admin/chain-brands` | 列表（keyword / status 筛选，分页）|
| POST | `/api/v1/admin/chain-brands` | 新建 |
| GET | `/api/v1/admin/chain-brands/{brand}` | 详情（含门店分布与汇总概览）|
| PUT | `/api/v1/admin/chain-brands/{brand}` | 编辑 |
| POST | `/api/v1/admin/chain-brands/{brand}/clone` | 复制到目标校区 |
| GET | `/api/v1/admin/chain-brands/{brand}/stores` | 品牌下门店列表（按校区）|
| GET | `/api/v1/admin/chain-brands/{brand}/settlements` | 跨校区汇总结算列表 |
| GET | `/api/v1/admin/chain-brands/{brand}/settlements/export` | 结算导出 xlsx |
| GET | `/api/v1/admin/chain-brands/{brand}/clone-logs` | 克隆记录 |

### 餐饮公司
| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/v1/admin/catering-companies` | 列表（campus / status / keyword 筛选）|
| POST | `/api/v1/admin/catering-companies` | 新建 |
| GET | `/api/v1/admin/catering-companies/{company}` | 详情（含档口与汇总概览）|
| PUT | `/api/v1/admin/catering-companies/{company}` | 编辑 |
| POST | `/api/v1/admin/catering-companies/{company}/stores` | 分配档口（body: store_public_id）|
| DELETE | `/api/v1/admin/catering-companies/{company}/stores/{store}` | 移除档口 |
| GET | `/api/v1/admin/catering-companies/{company}/settlements` | 跨档口汇总结算列表 |
| GET | `/api/v1/admin/catering-companies/{company}/settlements/export` | 导出 |

> 分配档口的候选列表复用现有门店列表接口（筛选 `catering_company_id IS NULL` 且同校区）。

---

## 7. 前端页面（admin-web）

归属现有侧边栏分组「**渠道与门店**」（主色 `#06b6d4`），新增两个页面入口：

| 路径 | 标题 | navCode | 说明 |
|---|---|---|---|
| `/chain-brands` | 连锁品牌 | `chain_brands` | 品牌列表 + 新建/编辑抽屉 + 克隆向导 + 详情（门店分布 / 汇总结算 两个 Tab）|
| `/catering-companies` | 餐饮公司 | `catering_companies` | 公司列表（校区筛选）+ 新建/编辑抽屉 + 详情（档口管理 / 汇总结算 两个 Tab）|

新增文件：
- `apps/admin-web/src/features/chain-brands/ChainBrandsPage.tsx`
- `apps/admin-web/src/features/catering-companies/CateringCompaniesPage.tsx`
- `apps/admin-web/src/api/admin.ts` 追加类型与请求函数
- `apps/admin-web/src/routes/index.tsx` 注册到「渠道与门店」组

视觉与交互严格沿用现网 `xq.css`（绿色主色 `#22c55e`、深色侧栏、卡片圆角 12、统计卡栅格、状态 pill），见原型 `index.html`。

---

## 8. 权限与导航

- 后端新增两个 navCode：`chain_brands`、`catering_companies`，注册到 `AdminNavigationService` 导航定义；`super_admin` 默认全量，`platform_admin` / `finance` 可在角色权限页勾选（沿用现有角色权限机制，参见 `2026_12_08_120000_add_scope_to_roles_table`）。
- 前端 `visibleGroups` 按 navCode 过滤，无权限的运营看不到入口。
- 所有写操作（新建 / 编辑 / 克隆 / 分配档口）写审计日志（复用 `AuditLogger`）。

---

## 9. 验收标准

1. **品牌 CRUD**：可在后台创建 / 编辑 / 停用连锁品牌；停用后不可再克隆。
2. **模板门店**：可指定品牌的模板门店；未指定时克隆按钮置灰并提示。
3. **克隆正确性**：在目标校区生成一条全新 `Store`，`campus_id` / `chain_brand_id` 正确；分类、商品（草稿）、装修、设置被复制；新门店有独立的库存（初始 0）与结算单维度；模板门店数据不受影响；`store_clone_logs` 留痕。
4. **餐饮公司归组**：可创建公司并分配 / 移除档口；分配时校验档口与公司同校区，否则报错；移除不影响门店本身。
5. **汇总视图**：品牌跨校区、公司跨档口的结算合计与单店结算单加总一致；支持按状态 / 校区 / 档口 / 账期筛选；导出 xlsx 可打开且字段完整。
6. **权限隔离**：无 `chain_brands` / `catering_companies` 权限的账号看不到入口与接口（403）。
7. **回归无破坏**：现有门店审核、门店开通校区、下单、结算生成与打款流程全部不变；`php artisan test` 店铺相关用例通过；admin-web `npm run build` 通过。

---

## 10. 实施拆分（待确认后执行）

1. 后端迁移：`chain_brands` / `catering_companies` / `store_clone_logs` + `stores` 加列；navCode 种子。
2. 后端模型与关系：`ChainBrand`、`CateringCompany`、`StoreCloneLog`；`Store` 补 `chainBrand()` / `cateringCompany()` 关联。
3. 后端服务：`ChainBrandCloneService`（克隆事务）、`ChainBrandSettlementService` / `CateringSettlementService`（聚合）。
4. 后端控制器与路由：admin 路由组内注册；权限中间件。
5. 后端测试：克隆事务、归组校验、汇总一致性的 PHPUnit 用例。
6. 前端：两个页面 + 路由注册 + API 封装；克隆向导、汇总看板、导出。
7. 走查与回归。

---

## 11. 待确认 / 可选调整项

- [ ] 克隆后新门店状态：当前设计为 **`active` 直接开业**（品牌已审核）。是否希望改为 `pending` 走门店审核流？
- [ ] 克隆商品状态：当前设计为 **`draft` 草稿**（新店复核价格/库存后上架）。是否希望直接 `on_sale` 上架？
- [ ] 是否需要 **品牌 / 餐饮公司自助端**（公司方登录查看本公司档口与结算）？v1 暂不做，列入 Phase 2。
- [ ] 餐饮公司是否需要录入**收款账户**信息？v1 仅汇总视图不改资金流，故暂不需要；若 Phase 2 做资金流改造再加。
