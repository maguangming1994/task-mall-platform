# 云瞻开放平台 API 接入分析（task-mall-platform）

> 调研对象：`https://pub.yunzhanxinxi.com/cms/abutment`
> 调研日期：2026-12-08
> 结论口径：该页面本身是登录后的 iframe 容器，真正的接口文档在 ApiPost。本文以公开的 [API 对接页](https://www.yunzhanxinxi.com/apiDocking.html) 和 [云瞻开放平台 CPS 业务 OpenAPI](https://doc.apipost.net/docs/detail/2dc437234064000) 为准。

---

## 0. 摘要

### 0.1 文档规模

- 公开 API 对接页展示 **53 个业务卡片**（API 接口、霸王餐、本地生活、卡券、美团/饿了么、快递、电影、大牌点餐、出行、电商）。
- 技术文档树共 **277 个节点**，其中 **217 个接口节点**（含停用分组、余额模式分组），分布在 10 余个业务文档中。
- 53 个卡片是“可接入的业务/产品入口”，不是 53 个 HTTP 接口；实际接口以 ApiPost 文档树为准。

### 0.2 接入判断

task-mall-platform 现有的任务、地推、商品、订单、钱包、分销、履约能力与云瞻 API 的契合度较高，建议按以下优先级接入：

| 优先级 | 项目模块 | 对应云瞻能力 | 判断 |
| --- | --- | --- | --- |
| P0 | 新增 `Cps` 基础模块 + 配置中心 | 签名、推广链接、订单/结算同步、回调 | 所有业务的地基，必须先做 |
| P0 | 任务大厅 `Task` | 外卖/本地生活/电商 CPS 任务、霸王餐报名 | 现有自动核验机制可直接复用，价值最高 |
| P0 | 钱包/佣金 `Assets` | 订单佣金、结算单入账、退款冲回 | 与现有 `WalletTransaction` 幂等账本天然匹配 |
| P1 | 商城/商品 `Product`、`CloudProduct` | 电商商品库、卡券、本地生活商品 | 扩充商品供给，不增加库存与履约压力 |
| P1 | 地推 `Push` | 推广链接、团队推广任务、佣金结算 | 把“拍照交单”升级为“订单自动核验” |
| P2 | 卡券/虚拟商品 `Assets` | 卡券分类、列表、购买、订单详情 | 新增虚拟商品品类，需预付余额 |
| P2 | 快递/履约 `ExpressPickup`、`Fulfillment` | 快递 CPS、同城配送、轨迹、工单 | 与云喇叭配送形成互补或备选 |
| P2 | 选品广场 + 社区/素材/海报 | 选品列表、转链 | 内容带货、分享海报、机器人分发 |
| P3 | 电影票、大牌点餐、霸王餐 | 票务、点餐、到店试吃 | 垂直交易闭环，改造量最大 |
| P3 | 通知/运营看板 | 订单状态、结算状态 | 提升留存与运营效率 |

### 0.3 一句话结论

**最自然的切入口不是“把云瞻接口全接一遍”，而是先做一层统一的 `Cps` 接入层，再把“推广链接 + 订单回调 + 结算入账”接到任务大厅和地推模块。** 这样能复用现有 `TaskVerificationService` 的自动核验、`AssetLedgerService` 的幂等钱包和 `PushSettlement` 的结算能力，投入产出比最高。

---

## 1. 接入基础

### 1.1 请求域名

| 用途 | 域名 |
| --- | --- |
| CPS/电商/本地生活/电影/快递/点餐等主接口 | `https://openapi.yunzhanxinxi.com` |
| 卡券采买部分接口（文档中为完整 URL） | `https://alliance.yunzhanxinxi.com` |
| 文档/控制台 | `https://pub.yunzhanxinxi.com` |

> 必须以正式文档中每个接口标注的 URL 为准；卡券相关接口在文档里直接给了完整地址，不能一律拼到 `openapi` 域名。

### 1.2 认证与签名

调用前需要申请：

- `app_key`：应用标识；
- `app_secret`：签名密钥；
- 推广位 `promotionId`：在云瞻后台“推广位管理”创建。

申请入口：

- 密钥：`https://pub.yunzhanxinxi.com/setting/secret`
- 推广位：`https://pub.yunzhanxinxi.com/promotion/manage`

签名规则：

1. 除 `sign` 外的所有请求参数按 key 的 ASCII 升序排列；
2. 拼接为 `key=value`，用 `&` 连接；
3. 字符串前后各拼接一次 `app_secret`；
4. 做 MD5，取 32 位小写。

```text
sign = md5(app_secret + "app_key=...&biz=...&timestamp=..." + app_secret)
```

PHP 写法与项目现有的签名思路一致：

```php
$params = array_filter($params, fn ($v) => $v !== null);
ksort($params);
$pairs = [];
foreach ($params as $key => $value) {
    if (is_array($value)) {
        $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    $pairs[] = $key.'='.$value;
}
$sign = md5($appSecret.implode('&', $pairs).$appSecret);
$params['sign'] = $sign;
```

注意：

- `biz` 这类对象参数要按 JSON 字符串参与签名；
- `timestamp` 为秒级时间戳；
- 大多数接口是 `POST` + `application/x-www-form-urlencoded`；
- 密钥只能放在服务端，不能下发到用户端或管理后台前端。

### 1.3 限流与费用

标准版（文档标注）：

| 项目 | 限制 |
| --- | --- |
| 每小时调用量 | 10,000 次 |
| 每天调用量 | 240,000 次 |
| QPS | 20 |
| 价格 | 5,000 元 |
| 超量 | 0.3 元/次 |
| QPS 扩容 | 200 元/QPS，最高 40 QPS |

部分业务文档另有更严格的同步限制：

- 同步订单接口：每小时不超过 240 次，每天不超过 4,800 次；
- 超出后返回“请求频率限制”。

这意味着**订单同步必须做增量轮询 + 队列限速 + 回调优先**，不能每个用户请求都实时拉取全量订单。

### 1.4 统一响应与错误码

主接口通用结构：

```json
{
  "status": true,
  "code": 0,
  "msg": "SUCCESS",
  "data": {}
}
```

卡券接口使用另一套结构：

```json
{
  "code": "200",
  "message": "SUCCESS",
  "data": {}
}
```

通用错误码：

| 状态码 | 含义 |
| --- | --- |
| 90000102 | 功能未购买或已过期 |
| 90000100 | 未开放接口 |
| 90000001 | 参数错误 |
| 90000500 | 系统错误 |
| 300100 | 请求超时 |

### 1.5 回调与幂等

- 通过 `POST /subscribe/callback` 设置 CPS 业务上下架回调地址。
- 霸王餐、电影票、卡券、快递等业务还有各自的订单/状态回调。
- 回调返回通常要求 `{"code":0,"msg":"success"}`；非 0 或非 200 会触发重试。
- 文档中霸王餐回调重试规则：`15s、15s、30s、180s、600s`，最多 5 次。
- 回调文档未统一给出签名机制，接入前必须和云瞻确认；至少要做：
  - 来源 IP 白名单；
  - 事件体哈希去重；
  - 本地回调日志表；
  - 订单号 + 子订单号唯一约束；
  - 处理失败可重放。

---

## 2. 接口地图

### 2.1 核心接口（已核对 Method/Path）

| 能力 | 接口 | Method | Path |
| --- | --- | --- | --- |
| 业务列表 | 获取支持 API 的 CPS 业务列表 | POST | `/api/business/api-list` |
| 业务列表 | 获取支持外卖相关的 CPS 转链列表 | POST | `/api/business/take-out-list` |
| 业务列表 | 获取支持打车出行 API 的 CPS 业务列表 | POST | `/api/business/trip-list` |
| 业务类型 | 获取订单业务类型 | POST | `/api/business/platform-list` |
| 转链 | 获取 CPS 业务的推广链接 | POST | `/api/api-list/promotion-link` |
| 订单 | 获取订单列表 / 同步业务订单列表 | POST | `/api/api-list/order_list` |
| 结算 | 获取结算单列表 | POST | `/api/api-list/order-settle-list` |
| 回调 | 设置 CPS 业务上下架回调通知地址 | POST | `/subscribe/callback` |
| 电商 | 淘宝商品列表 | POST | `/ecommerce/taobao/goods/list` |
| 电商 | 淘宝商品转链 | POST | `/ecommerce/taobao/goods/link` |
| 卡券 | 获取用户可用余额 | POST | `https://alliance.yunzhanxinxi.com/openApi/v1/balance/amount` |
| 卡券 | 获取卡券分类 | POST | `https://alliance.yunzhanxinxi.com/openApi/v1/card/card-category` |
| 卡券 | 获取卡券列表 | POST | `https://alliance.yunzhanxinxi.com/openApi/v1/card/card-list` |
| 卡券 | 购买卡券 | POST | `https://alliance.yunzhanxinxi.com/openApi/v1/order/buy-card` |
| 霸王餐 | 放单列表-新 | POST | `/api/olm/open/plan/list` |
| 霸王餐 | 获取放单详情 | POST | `/api/olm/open/plan/info` |
| 霸王餐 | 报名 | POST | `/api/olm/open/plan/apply` |
| 霸王餐 | 订单列表 | POST | `/api/olm/open/plan/get-order-list` |
| 快递 | 预下单获取金额 | POST | `/api/kuaidi/pre-create-order` |
| 快递 | 创建订单 | POST | `/api/kuaidi/create-order` |
| 快递 | 查询轨迹 | POST | `/api/kuaidi/track-query` |
| 电影票 | 登录换取 token | POST | `/api/movie/order/login` |
| 电影票 | 获取影院列表 | POST | `/api/movie/order/cinemas` |
| 电影票 | 获取座位信息 | POST | `/api/movie/order/session` |
| 电影票 | 创建订单 | POST | `/api/movie/order/create_order` |
| 电影票 | 创建支付订单 | POST | `/api/pay/order/movie` |
| 选品广场 | 选品列表 | POST | `/api/product-square/list` |
| 选品广场 | 转链 | POST | `/api/product-square/get_referral_link` |
| 大牌点餐 | 城市列表 | POST | `/topdinings/{brand}/city/list` |
| 大牌点餐 | 菜单列表 | POST | `/topdinings/{brand}/menu/list` |

> 路径来自文档数据；部分接口在不同业务文档中复用同一路径（例如订单同步、推广链接、上下架回调）。

### 2.2 分类接口清单

> 以下按业务分组列出全部接口名称、功能和接入要求；字段级参数（尤其是各品牌点餐、各电商平台的差异参数）以 ApiPost 对应接口页面为准。

#### A. 云瞻 CPS 业务 OpenAPI（基础）

接口：

- 文档说明
- 设置 CPS 业务上下架回调通知地址
- 获取订单列表
- 获取结算单列表
- 获取订单业务类型

用途：统一承接订单、结算、业务类型和回调配置，是所有 CPS 业务的基础。

接入要求：先开通 API 权限、拿到 `app_key/app_secret` 和推广位；订单同步需遵守频率限制；结算数据用于对账和佣金入账。

#### B. 本地生活推广转链 API

接口：

- 获取 CPS 业务的推广链接
- 获取支持 API 的 CPS 业务列表
- 获取订单业务类型
- 同步业务订单列表
- 设置 CPS 业务上下架回调通知地址

用途：为本地生活类业务生成短链/长链/二维码/小程序码/海报/deeplink。

接入要求：传业务 ID、推广位、链接类型、自定义参数；链接缓存不超过 20 小时；需要开启平台智能 PID（淘宝自定义参数场景）。

#### C. 外卖 API

接口：

- 文档说明
- 获取支持外卖相关的 CPS 转链列表
- 获取 CPS 业务的推广链接
- 同步业务订单列表
- 设置 CPS 业务上下架回调通知地址

用途：美团/饿了么外卖红包、返利、活动推广。

接入要求：区分美团/饿了么官方规则；外卖订单有报名/下单时限；需要处理订单失效、结算、退款。

#### D. 打车出行转链 API

接口：

- 文档说明
- 获取支持打车出行 API 的 CPS 业务列表
- 获取 CPS 业务的推广链接
- 同步业务订单列表
- 设置 CPS 业务上下架回调通知地址

用途：滴滴、花小猪、同程、飞猪、携程、T3 等出行类 CPS。

接入要求：按业务 ID 获取可转链列表；不同平台佣金口径不同；订单同步频率受限。

#### E. 电商

文档按平台拆分：

- 抖音：分类列表、商品列表、商品详情、商品转链、活动列表、活动转链（6）
- 京东：分类列表、商品列表、商品详情、商品详情（京东原数据）、商品转链、活动列表、活动转链、获取京东授权地址、京东授权成功通知、京东联盟精选优质商品列表（10）
- 唯品会：分类列表、商品列表、商品详情、商品转链、活动列表、活动转链（6）
- 拼多多：分类列表、商品列表、商品详情、商品转链、活动列表、活动转链、推荐商品、拼多多频道推广（8）
- 淘宝：分类列表、商品列表、商品详情、商品转链、商品短链、商品口令、活动列表、活动转链、活动短链、活动口令（10）

用途：商品导购、选品、活动页、短链/口令/海报分享。

接入要求：淘宝自定义参数需要智能 PID；商品/活动链接有缓存时效；京东需要授权；拼多多需要备案/频道权限；各平台商品 ID 与本地商品 ID 必须建立映射。

#### F. 卡券采买

接口：

- 获取用户的可用余额
- 获取卡券的分类接口
- 获取卡券的列表接口
- 购买卡券接口
- 获取卡券的订单详情的接口

用途：美团/饿了么代金券、视频会员、音乐会员、水果代金券等虚拟商品。

接入要求：需要预付余额；购买前校验余额；卡券有库存/有效期/使用限制；退款规则以上游为准。

#### G. 快递 API

接口：

- 文档说明
- 预下单获取金额
- 创建订单
- 取消订单
- 查询轨迹
- 获取订单详情
- 添加工单
- 回复工单
- 获取工单详情
- 催促工单
- 回调消息通知-同城适用
- 同城配送：预查询获取金额、下单并支付、查询轨迹、取消订单

用途：寄件 CPS、同城配送、轨迹查询、异常工单。

接入要求：预下单先算价；创建订单后保存外部订单号；轨迹回调做状态映射；同城配送与普通快递是两套接口。

#### H. 电影票 API

接口：

- 文档说明
- 登录换取 token
- 获取所有城市列表
- 根据经纬度获取城市 / 城市 ID
- 根据城市 ID 获取 banner
- 根据城市 ID 获取热门影片 / 即将上映
- 获取影院品牌和城市区域
- 获取影院列表
- 通过影片和影院查询场次
- 获取电影详情
- 通过电影 ID 查询影院信息
- 获取座位信息
- 创建订单
- 获取订单详情
- 创建支付订单接口
- 退款
- 电影票回调通知

用途：电影票在线选座、支付、退款、回调。

接入要求：先登录换 token；城市/影院/场次/座位逐级查询；创建订单后有时效；退款规则严格；需要处理回调。

#### I. 电影票 API（余额模式）

接口：

- 阅前必读
- 基础接口：城市列表、热映电影、即将上映、影院列表、影院过滤列表、按电影筛选影院、电影详情、广告列表
- 排片与座位：影院全部排片、按电影筛选排片、场次座位详情
- 订单：创建订单、订单简要信息、支付订单（扣余额）、订单详情、取消未付单
- 回调：电影票回调通知

用途：平台余额代下单模式，适合做自营票务。

接入要求：需要账户余额；支付即扣款；取消/退款规则与普通 API 不同。

#### J. 大牌点餐（余额模式）

接口：

- 阅前必读
- 基础接口：城市列表、餐厅列表、菜单列表
- 品牌菜单详情/创建订单/支付订单：肯德基、麦当劳、塔斯汀、德克士、汉堡王、必胜客、星巴克、瑞幸、奈雪、喜茶、霸王茶姬、茉莉奶白、爷爷不泡茶、库迪、古茗
- 订单：订单列表、订单详情、订单回调（平台推送）

用途：品牌点餐、到店自提/外送、余额代下单。

接入要求：按品牌传不同参数；需要账户余额；订单回调必接；退款/取消依赖品牌规则。

#### K. 综合霸王餐

接口：

- 文档说明
- 更新说明
- 放单列表-新
- 获取放单详情
- 报名
- 取消报名
- 订单列表
- 订单详情

用途：到店试吃返现、外卖霸王餐活动。

接入要求：

- 推广位必须是云瞻开放平台获取的；
- 不支持跨天预订单；
- 美团报名后 30 分钟内有效（23:50 下单则仅 10 分钟），评价有效期次日 24 点；
- 饿了么报名后 3 小时有效，次日 12 点前完成评价；
- 同一用户/商家/日期的次数限制较多；
- 必须接任务状态回调，返回 `{"code":0,"msg":"success"}`。

#### L. 选品广场

接口：

- 文档说明
- 分类列表
- 选品列表
- 通过经纬度获取地址信息
- 转链
- 同步业务订单列表
- 获取城市编码
- 通过城市 code 获取商编

用途：跨平台选品、转链、订单同步。

接入要求：选品列表按分类/城市/经纬度筛选；转链需要推广位；订单同步与其他 CPS 业务共用订单模型。

#### M. 停用分组

- 大牌点餐（余额模式）-停用
- 电影票 API（余额模式）-停用

不建议新接入；仅用于理解历史字段或迁移旧数据。

---

## 3. 可接入模块与接口对应清单

### 3.1 总表

| 项目模块 | 建议接入的云瞻接口 | 接入方式 | 价值 | 主要改造点 |
| --- | --- | --- | --- | --- |
| 新增 `Cps` 基础模块 | 业务列表、推广链接、订单列表、结算单、回调设置 | 服务端统一封装 | 统一签名、限流、重试、日志、对账 | 新建模块、配置中心、回调路由、队列表 |
| 任务大厅 `Task` | 外卖/本地生活/电商 CPS、霸王餐 | 领取任务时生成推广链接；订单回调触发自动核验 | 把“人工审核”变成“订单自动完成”，任务真实可结算 | 任务内容增加 CPS 字段；领取响应返回链接；回调映射 `TaskClaim` |
| 地推 `Push` | 推广链接、订单同步、结算单 | 推广位绑定团队成员；订单回调自动生成交单 | 团队推广可自动化，佣金更准确 | `PushTask/PushPosition` 增加平台字段；自动交单；结算对账 |
| 商城/商品 `Product`、`CloudProduct` | 电商分类/商品/详情/转链、选品广场 | 同步 CPS 商品为本地“导购商品” | 零库存扩品，增加佣金收入 | 商品来源字段、外部商品映射、转链接口、详情页跳转 |
| 钱包/佣金 `Assets`、`Distribution` | 订单列表、结算单列表 | 结算佣金入钱包；退款冲回 | 用户佣金可见、可提现；财务可对账 | 新增 CPS 佣金流水、幂等入账、退款冲回、分销扩展 |
| 卡券/虚拟商品 `Assets` | 卡券余额、分类、列表、购买、订单详情 | 本地下单支付后调用购买卡券 | 新增虚拟商品品类，无需库存 | 预付余额、卡券订单、券码发放、退款规则 |
| 快递/履约 `ExpressPickup`、`Fulfillment` | 快递预下单、创建、轨迹、工单、同城配送 | 创建外部运单；回调更新履约状态 | 降低寄件成本，补齐轨迹与异常处理 | 外部运单映射、状态机、回调、费用对账 |
| 选品/社区/素材/海报 | 选品列表、转链 | 生成商品卡片、海报、二维码 | 内容带货、分享转化 | 转链服务、海报模板字段、内容合规 |
| 电影票/大牌点餐/霸王餐 | 电影票、点餐、霸王餐 | 新建垂直交易流程 | 扩本地生活供给，提高客单 | 余额账户、品牌参数、订单状态机、退款 |
| 通知/运营 | 订单/结算状态 | 站内信、订阅消息、看板 | 提升复购与运营效率 | 通知模板、事件、指标 |

### 3.2 P0：新增 `Cps` 基础模块

建议目录：

```text
apps/api/app/Modules/Cps/
  Http/Controllers/CpsCallbackController.php
  Http/Controllers/AdminCpsController.php
  Http/Controllers/UserCpsController.php
  Models/CpsPromotionLink.php
  Models/CpsOrder.php
  Models/CpsOrderItem.php
  Models/CpsSettlement.php
  Models/CpsCallbackLog.php
  Services/CpsClient.php
  Services/CpsSigner.php
  Services/CpsSettingsService.php
  Services/CpsOrderSyncService.php
  Services/CpsSettlementService.php
  Services/CpsLinkService.php
  Jobs/SyncCpsOrdersJob.php
  Jobs/SyncCpsSettlementsJob.php
  Jobs/CreditCpsCommissionJob.php
```

职责：

- `CpsSigner`：按 ASCII 排序、拼接 `app_secret`、MD5 小写；
- `CpsClient`：统一 `Http::baseUrl()`、超时、重试、错误码映射；
- `CpsSettingsService`：`app_key/app_secret/callback_url/推广位/业务开关/超时`；
- `CpsLinkService`：按业务、平台、推广位、`user_source` 生成推广链接；
- `CpsOrderSyncService`：增量拉取订单/结算单，按 `order_no + order_child_no` 幂等入库；
- `CpsCallbackController`：公开路由，签名/来源校验、日志、幂等、分发；
- `SyncCpsOrdersJob`：队列限速执行，遵守 240 次/小时；
- `CreditCpsCommissionJob`：结算后写入钱包。

配置建议：

- `config/services.php` 新增 `yunzhan` 节点；
- `.env.example` 新增 `YUNZHAN_APP_KEY`、`YUNZHAN_APP_SECRET`、`YUNZHAN_BASE_URL`、`YUNZHAN_CALLBACK_URL`；
- 后台配置页复用云喇叭的 `YunlabaSettingsService` 模式（数据库配置 + env 兜底 + secret 掩码）。

可复用现有范式：

- [YunlabaClient.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Yunlaba/Services/YunlabaClient.php)：统一请求、签名、错误处理；
- [YunlabaCallbackService.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Yunlaba/Services/YunlabaCallbackService.php)：事件哈希去重、签名校验、终态保护、回调日志；
- [YunlabaSettingsService.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Yunlaba/Services/YunlabaSettingsService.php)：配置读取、掩码、`ready()` 判断。

价值：

- 所有模块共用一套客户端，避免每个业务重复实现签名和限流；
- 回调日志和订单表为对账、客服、风控提供依据；
- 后续接白标/多校区/多推广位时只需要扩展配置。

改造点：

- 新增数据库表与迁移；
- 新增后台配置菜单和 API；
- 新增公开回调路由；
- 新增定时任务和队列；
- 统一金额单位：云瞻返回的是“元”字符串，本地账本用“分”，入库时转换。

### 3.3 P0：任务大厅 `Task`（最高价值）

现有基础：

- 任务内容在 `TaskVersion.content`，支持 `participation_mode=claim_and_auto_verify` 和 `verification_mode=automatic`；
- [TaskVerificationService.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Task/Services/TaskVerificationService.php#L29-L115) 已提供可信服务端事件消费、事件幂等、进度累计、自动通过、奖励发放；
- [TaskClaimService.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Task/Services/TaskClaimService.php#L149-L226) 负责领取、名额与奖励预算预留。

建议接入方式：

1. 新增任务内容字段：
   - `cps_platform`：`meituan_takeout`、`eleme`、`taobao`、`jd`、`pdd`、`vip`、`douyin`、`didi` 等；
   - `cps_biz_id`：云瞻业务 ID；
   - `cps_link_type`：短链/长链/二维码/小程序码/海报；
   - `cps_min_paid_amount`：最低实付门槛；
   - `cps_order_status_rule`：支付完成/结算完成才算完成；
   - `progress_event_type`：固定为 `cps_order_settled` 或 `cps_order_paid`。
2. 用户领取任务后，后端调用 `POST /api/api-list/promotion-link`：
   - `platform` / `biz_id`：任务配置；
   - `promotionId`：任务或校区推广位；
   - `user_source`：建议用 `task_claim:{claim_public_id}`，作为订单归属键；
   - `link_type`：根据端能力选择短链/二维码/小程序码。
3. 领取响应增加：
   - `promotion_link`；
   - `qrcode_url`；
   - `expires_at`（链接缓存不超过 20 小时）；
   - `attribution_key`（即 `user_source`）。
4. 订单回调/同步：
   - 收到 `order_list` 数据后，用 `user_source` 找到 `TaskClaim`；
   - 校验订单状态（2 付款 / 3 结算）、金额门槛、平台/业务匹配；
   - 调用 `TaskVerificationService::consume($user, $task, 'cps_order_settled', 'yunzhan', $orderNo, true, $payload)`；
   - 现有逻辑会自动累计进度、自动通过、发放奖励、记录状态变更。
5. 风控：
   - 同一用户/商家/日期的次数限制；
   - 退款/失效订单触发冲回；
   - 异常订单进入 `TaskRiskCase`。

价值：

- 任务从“用户上传截图 + 人工审核”升级为“真实订单 + 自动核验”；
- 佣金来自上游，平台奖励预算可控；
- 现有 `TaskVerificationService` 的幂等设计正好匹配外部订单重复回调。

改造点：

- `TaskDefinitionService` 增加 CPS 字段校验；
- `TaskClaimService::claim()` 后生成推广链接（或新增 `CpsLinkService` 调用）；
- `TaskHallController`/任务详情返回链接与归属键；
- 新增 `CpsOrder` 到 `TaskClaim` 的映射表或字段；
- 管理后台任务发布页增加 CPS 配置；
- 用户端任务详情/领取页展示链接、二维码、倒计时和状态。

### 3.4 P0：钱包/佣金 `Assets`、`Distribution`

现有基础：

- [AssetLedgerService.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Assets/Services/AssetLedgerService.php#L179-L201) 的 `changeWallet()` 已是幂等、追加式账本；
- `WalletTransaction` 只追加、不可改删；
- 提现、银行卡、审核、打款链路完整。

建议接入方式：

1. 新增 `CpsCommission` 表：
   - `order_no`、`order_child_no`、`settle_num`；
   - `user_id`、`task_claim_id`/`push_submission_id`；
   - `platform`、`biz_id`、`order_type`；
   - `paid_amount_cents`、`settle_amount_cents`、`tech_service_fee_cents`；
   - `status`（预估/已结算/已冲回）；
   - `settled_at`、`credited_at`。
2. 结算单同步后，按 `settle_num` 幂等入账：
   - `changeWallet($user, +$settleAmountCents, 'CPS佣金结算入账', 'cps-settle:'.$settleNum, null, 'cps_commission')`；
3. 退款/失效：
   - 订单状态变为失效或发生退款时，写反向流水；
   - 已提现部分形成欠款或从后续佣金抵扣（可复用 `DistributionCommission` 的债务处理思路）。
4. 分销：
   - 现有 `DistributionCommission` 绑定本地 `Order`/`OrderItem`；
   - 若 CPS 订单也要参与二级分销，建议新增 `CpsDistributionCommission` 或给 `DistributionCommission` 增加 `source_type/source_id`，避免污染本地订单外键。

价值：

- 用户佣金直接进入现有钱包，提现链路无需重做；
- 结算单与钱包流水一一对应，财务可对账；
- 退款冲回有账可查。

改造点：

- 新增 CPS 佣金表与钱包业务类型；
- 结算同步 job；
- 管理后台财务页增加“CPS 佣金/结算”；
- 退款冲回与欠款处理；
- 金额单位统一为分。

### 3.5 P1：商城/商品 `Product`、`CloudProduct`

现有基础：

- `Product` 有 `product_type`、SKU、库存、分销比例；
- `CloudProduct` 是平台统一商品模板，门店可导入；
- 用户端有 `pages/products`、`pages/product-detail`、`pages/cart`、`pages/checkout`。

建议接入方式：

1. 增加商品来源：
   - `source_type`：`local` / `cps` / `card`；
   - `source_platform`：淘宝/京东/拼多多/唯品会/抖音；
   - `source_item_id`、`source_shop_name`；
   - `cps_biz_id`、`commission_rate_bps`、`coupon_amount_cents`；
   - `promotion_link_template`、`last_synced_at`。
2. 同步任务：
   - 按分类/关键词/活动拉取商品列表；
   - 商品详情补全；
   - 生成/更新本地导购商品；
   - 不进入本地库存和履约。
3. 用户端：
   - 商品详情展示“领券购买/去下单”；
   - 点击时后端生成推广链接（不要前端拼）；
   - 用 `webview` 或小程序跳转；
   - 不进入本地购物车/结算，避免与本地订单混用。
4. 卡券：
   - 作为 `product_type='card'` 或独立虚拟商品；
   - 本地支付成功后调用 `buy-card`；
   - 券码写入订单履约信息或用户卡券包。

价值：

- 快速扩充商品供给，零库存、零履约；
- 商品详情/活动页/海报可直接变现；
- 卡券毛利清晰，适合校园场景。

改造点：

- 商品表新增来源字段和外部 ID 唯一索引；
- 新增商品同步 job；
- 新增转链接口；
- 商品详情页区分“本地商品/导购商品/卡券”；
- 管理后台商品管理增加来源筛选、同步按钮、佣金展示；
- 订单模型不要直接复用本地支付订单，建议新增 `CpsOrder` 或只做导购跳转不做本地订单。

### 3.6 P1：地推 `Push`

现有基础：

- `PushTask` 是推广任务，`PushPosition` 是领取的推广位，`PushSubmission` 是交单，`PushSettlement` 是结算批次；
- 当前交单依赖用户上传图片，管理员审核后计算佣金；
- 用户端有 `pages/push-center`、`push-tasks`、`push-submit`、`push-earnings`；
- 管理后台有 `/push/tasks`、`/push/reviews`、`/push/settlements`。

建议接入方式：

1. `PushTask` 增加：
   - `cps_platform`、`cps_biz_id`、`cps_link_type`；
   - `commission_rule`（固定/比例/阶梯）；
   - `auto_verify` 开关。
2. `PushPosition` 增加：
   - `promotion_id`、`user_source`（建议 `push_position:{public_id}`）、`promotion_link`、`link_expires_at`。
3. 用户领取推广位时生成链接/二维码；
4. 订单回调按 `user_source` 找到 `PushPosition`，自动创建 `PushSubmission`：
   - `status=approved`（或先 `pending` 再自动通过）；
   - `commission_cents` 来自云瞻 `settle_amount`；
   - `settled_at` 来自结算单；
5. 管理员审核页显示“自动核验/来源订单号”，人工只处理异常；
6. 结算批次与云瞻结算单对账。

价值：

- 地推团队从“拍照交单”升级为“真实订单”；
- 减少审核人力，佣金按上游结算；
- 团队成员、等级、团队奖励可继续复用。

改造点：

- `PushTask`、`PushPosition`、`PushSubmission` 增加字段；
- `PushService` 增加链接生成与自动交单；
- 管理后台推广任务配置增加 CPS 选项；
- 用户端推广任务详情展示链接/二维码/实时状态；
- 结算对账与异常处理。

### 3.7 P2：卡券/虚拟商品

接入接口：

- 获取余额；
- 卡券分类；
- 卡券列表；
- 购买卡券；
- 卡券订单详情。

建议：

- 作为独立 `CpsCardOrder`，不要复用本地 `Order` 的库存/发货逻辑；
- 本地支付成功 → 调用 `buy-card` → 保存上游订单号 → 发放券码；
- 余额不足时提前拦截；
- 退款按上游规则，可能不支持退款；
- 管理后台增加卡券商品、库存、订单、余额预警。

价值：

- 视频会员、外卖券、水果券等适合校园/社群；
- 无需库存和物流；
- 与现有 `UserCoupon`、卡券模板可打通。

改造点：

- 余额账户与预警；
- 卡券订单表；
- 券码发放/查询；
- 退款与售后规则；
- 商品详情和订单详情展示。

### 3.8 P2：快递/履约

接入接口：

- 预下单获取金额；
- 创建订单；
- 取消订单；
- 查询轨迹；
- 订单详情；
- 工单：添加、回复、详情、催促；
- 同城配送：预查询、下单支付、轨迹、取消。

建议：

- 新增 `CpsExpressClient` 和 `CpsExpressOrder`；
- 与 `Fulfillment`/`ExpressPickupOrder` 建立映射；
- 回调更新轨迹与状态；
- 与云喇叭配送做路由：按校区/门店/价格/时效选择；
- 管理后台增加运单、轨迹、工单、费用对账。

价值：

- 寄件成本更低；
- 轨迹和异常处理更完整；
- 同城配送可作为云喇叭的备选。

改造点：

- 外部运单号映射；
- 状态机映射；
- 回调与重试；
- 费用对账；
- 与现有配送策略的开关。

### 3.9 P2：选品广场 + 社区/素材/海报

接入接口：

- 选品分类；
- 选品列表；
- 转链；
- 同步订单；
- 城市编码/商编。

建议：

- 在 `Material`、`Poster`、`Community`、`Robot` 中增加“商品卡片”；
- 用户分享时生成推广链接/二维码；
- 海报模板增加商品图、价格、券后价、二维码；
- 内容审核沿用现有 `Community`/`Audit` 能力。

价值：

- 内容带货，提升转化；
- 海报/社群/机器人自动分发；
- 与任务、地推共享归属键。

改造点：

- 转链服务；
- 商品卡片组件；
- 海报模板字段；
- 内容合规与禁推规则。

### 3.10 P3：电影票、大牌点餐、霸王餐

建议：

- 电影票：新建 `CpsMovie` 垂直模块，接 token、城市、影院、场次、座位、订单、支付、退款、回调；
- 大牌点餐：新建 `CpsDining`，按品牌配置参数，接城市、餐厅、菜单、创建/支付、订单回调；
- 霸王餐：接入 `Task`/`Push`，作为“到店试吃返现”任务，接放单列表、报名、订单、回调。

价值：

- 本地生活供给更完整；
- 电影票/点餐客单高；
- 霸王餐天然适合任务返现。

改造点：

- 余额账户与预付资金；
- 品牌参数配置；
- 订单状态机与退款；
- 回调；
- 用户端页面与客服流程；
- 合规与禁推规则。

### 3.11 P3：通知/运营看板

建议：

- CPS 订单支付/结算/退款 → 站内信/订阅消息；
- 管理后台增加：
  - CPS 订单量、GMV、佣金、结算率；
  - 业务维度转化；
  - 回调失败率；
  - 对账差异。

价值：

- 提升复购和运营效率；
- 及时发现回调/结算异常。

改造点：

- 通知模板与事件；
- 看板指标；
- 告警。

---

## 4. 关键数据模型建议

### 4.1 表设计

| 表 | 关键字段 | 说明 |
| --- | --- | --- |
| `cps_promotion_links` | `id`、`user_id`、`source_type`、`source_id`、`platform`、`biz_id`、`promotion_id`、`user_source`、`link_type`、`link_url`、`expires_at` | 推广链接与归属 |
| `cps_orders` | `order_no`、`order_child_no`、`platform`、`biz_id`、`order_type`、`order_status`、`paid_amount_cents`、`estimate_amount_cents`、`settle_amount_cents`、`ratio_bps`、`paid_time`、`settle_time`、`settle_entry_time`、`promotion_id`、`user_source`、`raw` | 订单主表 |
| `cps_order_items` | `cps_order_id`、`goods_name`、`platform`、`commission_amount_cents` | 订单明细（如需要） |
| `cps_settlements` | `settle_num`、`task_id`、`entry_time`、`statistics_date`、`amount_cents`、`raw` | 结算单 |
| `cps_commissions` | `cps_order_id`、`user_id`、`task_claim_id`、`push_submission_id`、`amount_cents`、`status`、`credited_at` | 佣金入账 |
| `cps_callback_logs` | `event_hash`、`payload`、`signature_valid`、`result`、`message` | 回调幂等与排障 |
| `cps_products` | `source_platform`、`source_item_id`、`title`、`price_cents`、`coupon_amount_cents`、`commission_rate_bps`、`promotion_link`、`synced_at` | 导购商品（也可扩展 `products`） |
| `cps_card_orders` | `local_order_id`、`upstream_order_id`、`card_id`、`amount_cents`、`status`、`card_code` | 卡券订单 |
| `cps_express_orders` | `external_order_no`、`fulfillment_id`、`express_pickup_order_id`、`status`、`track`、`fee_cents` | 快递运单 |

### 4.2 归属键设计

建议统一：

```text
task_claim:{task_claim_public_id}
push_position:{push_position_public_id}
cps_product:{product_public_id}
```

将归属键作为云瞻的 `user_source` 传入。订单回调时按前缀解析，找到本地业务对象。

注意：

- `user_source` 长度和字符集要确认；
- URL 编码/签名时保持一致；
- 不要用自增 ID，避免泄露和跨环境冲突；
- 一个用户可能有多个推广位，建议按业务/任务/团队维度建推广位。

### 4.3 状态映射

云瞻订单状态：

- `1` 订单失效；
- `2` 订单付款；
- `3` 订单结算。

建议本地映射：

| 云瞻 | 本地 CPS 订单 | 是否触发奖励 |
| --- | --- | --- |
| 1 失效 | `invalid` | 否；已发奖励需冲回 |
| 2 付款 | `paid` | 可记“预估佣金”，暂不发放 |
| 3 结算 | `settled` | 是；写钱包/分销佣金 |

退款/售后导致状态回退时，必须：

- 写反向钱包流水；
- 记录冲回原因；
- 更新任务/交单状态；
- 进入风控或客服队列。

---

## 5. 分阶段落地建议

### 第一阶段：基础 + 任务 + 钱包

- 新增 `Cps` 模块、配置、签名、回调、订单/结算同步；
- 任务大厅支持 CPS 任务：领取生成链接、订单回调自动核验、奖励发放；
- 钱包支持 CPS 佣金入账、退款冲回；
- 管理后台增加配置页、CPS 订单页、回调日志页。

这是投入产出比最高的一期，能直接验证“任务 → 推广链接 → 外部下单 → 自动完成 → 佣金入账”的闭环。

### 第二阶段：商城 + 地推

- 商品同步选品/电商商品；
- 商品详情转链跳转；
- 地推任务自动交单与结算对账；
- 卡券商品与购买流程（如余额和资质就绪）。

### 第三阶段：履约 + 内容

- 快递/同城配送；
- 选品广场接入社区、素材、海报、机器人；
- 运营看板与通知。

### 第四阶段：本地生活垂直交易

- 电影票；
- 大牌点餐；
- 霸王餐深度运营；
- 余额账户、退款、客服、合规。

---

## 6. 风险与待确认

### 6.1 商务与资质

- API 权限是否已购买、是否包含目标业务；
- 每个业务是否需要单独申请/授权；
- 推广位数量、命名、归属规则；
- 是否有行业/校园场景限制；
- 结算周期、发票、提现规则。

### 6.2 技术

- 回调是否带签名、是否有 IP 白名单；
- `user_source` 的长度/字符限制；
- 订单同步的增量参数和最大时间窗口；
- 链接缓存 20 小时的边界；
- 淘宝智能 PID、京东授权、拼多多备案等平台前置条件；
- 卡券/电影/点餐的余额与退款规则；
- 上游接口超时、限流、重复回调的处理；
- 金额单位与精度（元字符串 → 分）。

### 6.3 业务与合规

- CPS 推广禁止刷单、虚假交易、诱导退款；
- 霸王餐有严格的报名/下单/评价时限和次数限制；
- 电影票代下单可能不支持退改；
- 卡券有有效期和使用限制；
- 用户隐私与订单数据留存；
- 校园场景的广告/推广合规。

### 6.4 与现有系统的边界

- 不要把外部 CPS 订单直接写入本地 `orders` 表并复用本地支付状态，否则退款、库存、履约、分销都会被污染；
- 建议新增 `cps_orders`，本地 `Order` 只负责本地商品；
- 任务奖励与 CPS 佣金是两笔钱：任务奖励来自平台预算，CPS 佣金来自上游结算，账本要分开；
- 分销佣金如果也要覆盖 CPS，需明确是“按本地订单”还是“按 CPS 结算”，避免重复计算。

---

## 7. 附：文档入口与证据

- 目标页面：`https://pub.yunzhanxinxi.com/cms/abutment`
  - 该页面前端调用 `GET /marketing/tech/api-doc`，返回 iframe URL；未登录返回 `100100001 当前登录已失效`。
- 公开 API 对接页：`https://www.yunzhanxinxi.com/apiDocking.html`
- 技术文档：`https://doc.apipost.net/docs/detail/2dc437234064000`
- 文档说明（域名、签名、限流）：`target_id=1448ea0`
- 状态码说明：`target_id=1`
- 获取订单列表：`target_id=1448ea1`
- 获取结算单列表：`target_id=2ff6c938800d`
- 获取推广链接：`target_id=1448ea2`
- 淘宝商品转链：`target_id=2339ab1`

### 项目内可复用文件

- [TaskVerificationService.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Task/Services/TaskVerificationService.php)
- [TaskClaimService.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Task/Services/TaskClaimService.php)
- [PushService.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Push/Services/PushService.php)
- [PushTask.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Push/Models/PushTask.php)
- [PushSubmission.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Push/Models/PushSubmission.php)
- [AssetLedgerService.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Assets/Services/AssetLedgerService.php)
- [DistributionCommission.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Distribution/Models/DistributionCommission.php)
- [YunlabaClient.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Yunlaba/Services/YunlabaClient.php)
- [YunlabaCallbackService.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Yunlaba/Services/YunlabaCallbackService.php)
- [YunlabaSettingsService.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/app/Modules/Yunlaba/Services/YunlabaSettingsService.php)
- [services.php](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/api/config/services.php)
- [admin routes](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/admin-web/src/routes/index.tsx)
- [user pages.json](file:///c:/Users/Administrator/Desktop/trae/task-mall-platform/apps/user-app/src/pages.json)
