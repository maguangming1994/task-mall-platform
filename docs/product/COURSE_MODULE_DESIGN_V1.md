# 校园课程板块 · 产品与 UI 设计方案 V1

> 状态：设计评审稿（未进入开发）
> 关联交付物：`design/prototypes/course-module/index.html`（可点击高保真原型）
> 范围：线上录播课、图文专栏 + 测验、线下面授课；免费 + 付费混合；导师与班主任走「用户端申请 → 审核 → 开通」
> 约束：沿用现有校区隔离、功能开关、订单支付、积分、钱包、内容安全、通知与装修体系

---

## 1. 定位与目标

### 1.1 一句话定位

把校园里「值得付费 / 值得跟着学」的课程，做成一个可发现、可报名、可学习、可督学、可结算的闭环板块：**导师负责课程内容，班主任负责班级运营，平台负责审核与交易**。

### 1.2 要解决的问题

| 现状 | 课程板块解决 |
|---|---|
| 学长/老师的优质内容散落在资料共享、社区帖子、私聊里 | 结构化课程：大纲、章节、进度、测验、评价 |
| 线下小班靠微信群接龙，出勤和进度不可见 | 班级、课表、扫码签到、督学提醒 |
| 知识内容无交易与履约保障 | 订单、退款、收益、结算、评价闭环 |
| 导师/班主任没有身份，无法被信任 | 认证身份 + 认证标识 + 公开主页 |

### 1.3 北极星与关键指标

- 北极星：**周完课人数**（真正学完一节及以上课程的独立用户）
- 转化：课程曝光 → 详情 8%，详情 → 报名 12%，付费转化 3%
- 留存：7 日回访 25%，课程完课率 ≥ 40%
- 质量：退款率 < 5%，课程评分 ≥ 4.6，投诉率 < 0.5%
- 供给：月新增过审课程数、活跃导师数、带班班主任数

---

## 2. 角色体系

### 2.1 用户端身份（申请 + 审核开通）

| 身份 | 获得方式 | 核心能力 | 认证展示 |
|---|---|---|---|
| 学员 | 默认拥有 | 浏览、报名/购买、学习、测验、签到、评价、提问、退款 | — |
| 导师 `tutor` | 用户端提交申请 → 平台/校区代理审核 → 开通 | 建课、上传章节、定价、开班、答疑、看数据、看收益 | 「认证导师」徽章 + 导师主页 |
| 班主任 `class_teacher` | 用户端提交申请 → 审核 → 开通 | 带班、排课、签到、督学、批作业、发公告、看班级数据 | 「班主任」徽章 + 带班信息 |

规则：

1. 一个账号可同时拥有导师和班主任身份，工作台在「我的」内切换，不新增 Tab。
2. 申请前置条件：已实名认证 + 已绑定校区 + 手机号可用。
3. 导师申请材料：身份类型（校内教师 / 优秀学长 / 校外讲师）、资质证明（教师证 / 学生证 / 作品链接，至少 1 项）、150 字简介、拟开课程方向。
4. 班主任申请材料：身份类型（辅导员 / 教师 / 班委 / 学长）、带班计划、可带班时间段。
5. 审核时效 48h；驳回后 7 天可重申，累计最多 3 次；认证有效期 1 年，到期前 30 天提醒复审。
6. 认证不是永久权限：出现严重违规、课程投诉率超标时由平台冻结，进行中的班级转交平台托管。

### 2.2 后台角色与权限

| 角色 | 课程审核 | 认证审核 | 班级管理 | 退款仲裁 | 结算 | 配置 |
|---|---|---|---|---|---|---|
| 超级管理员 | 全平台 | 全平台 | 全平台 | 全平台 | 全平台 | 全平台 |
| 运营管理员 | 全平台 | 全平台 | 全平台 | 参与 | 只读 | 可改 |
| 学校代理 | 本校 | 本校（可配置） | 本校 | 本校建议 | 本校只读 | 无 |
| 区域代理 | 辖区 | 辖区 | 辖区 | 辖区建议 | 辖区只读 | 无 |
| 财务 | 只读 | 只读 | 只读 | 财务处理 | 管理 | 无 |
| 审计 | 只读 | 只读 | 只读 | 只读 | 只读 | 只读 |

权限 code 建议新增：

`course.view`、`course.review`、`course.category_manage`、`course.application_review`、`course.class_manage`、`course.refund_arbitrate`、`course.settle`、`course.settings_manage`

其中退款仲裁、结算、抽成配置属于高风险动作，沿用近期二次验证 + 双人复核。

### 2.3 职责边界（避免角色打架）

- **导师**：课程内容、章节更新、答疑、结课确认；不直接操作钱款与退款打款。
- **班主任**：班级秩序、出勤、督学、作业批改、家校/学员沟通；不修改课程定价与内容。
- **平台**：审核、推荐、交易、退款、结算、风控；不替导师承诺教学效果。
- 同一个用户不能同时担任同一门课的导师和班主任（避免自审自批）。

---

## 3. 核心业务链路

### 3.1 学员

```
发现（首页金刚区/课程广场/分享/搜索）
  → 课程详情（试看、大纲、导师、评价、问答）
  → 报名（免费 / 积分 / 现金）
  → 学习（录播进度、图文阅读、测验、作业）
  → 线下到课（课表、扫码签到、请假）
  → 完成 → 评价 → 复购 / 推荐
```

### 3.2 导师

```
申请认证 → 开通工作台
  → 创建课程（草稿）
  → 编辑大纲/章节/定价/开班计划
  → 提交审核 → 平台审核（可驳回修改）
  → 发布 → 招生
  → 答疑 / 更新内容 / 查看数据
  → 结课 → 收益解冻 → 提现
```

### 3.3 班主任

```
申请认证 → 开通工作台
  → 被平台或导师分配班级（或自建班并申请关联课程）
  → 排课 / 发布公告 / 建群
  → 开课前提醒 → 发起签到 → 处理请假
  → 督学（未学习/未打卡提醒）
  → 批改作业 / 答疑
  → 结课统计（到课率、完课率）→ 带班津贴结算
```

### 3.4 平台

```
课程审核 / 认证审核 / 推荐位
  → 交易与退款仲裁
  → 内容安全与投诉处理
  → 结算批次 → 提现复核
  → 数据看板 → 供给运营（招募导师、扶持新课）
```

---

## 4. 课程模型

### 4.1 三种课程形态

| 维度 | 录播课 | 图文专栏 | 线下面授 |
|---|---|---|---|
| 交付单元 | 视频章节 | 图文章节 + 测验 | 课次（时间/地点） |
| 学习方式 | 播放、断点续播 | 阅读、随堂测验 | 到课签到 |
| 进度计算 | 播放时长 ≥ 90% 记为完成 | 阅读到底 + 测验提交 | 签到 + 作业 |
| 是否需要班级 | 可选（督学班） | 可选 | 必须 |
| 退款基准 | 7 天内且进度 < 20% | 7 天内且阅读 < 20% | 按开课时间阶梯 |
| 典型场景 | 四六级、考研、技能课 | 考证笔记、求职专栏 | 小班辅导、 workshops |

### 4.2 售卖类型（免费 + 付费混合）

| 类型 | 下单 | 支付 | 退款 | 导师收益 |
|---|---|---|---|---|
| 免费课 | 直接报名，无支付单 | — | 随时取消 | 不计现金，计授课贡献 |
| 积分课 | 积分扣减（幂等流水） | 积分 | 7 天内退积分 | **不计现金收益**，计贡献值 |
| 现金课 | 生成课程订单 | 复用现有支付 | 走退款规则 | 按抽成结算 |
| 混合课 | 免费试听 + 付费解锁全章 | 部分章节需购买 | 按已解锁章节核算 | 按实付结算 |

> 设计取舍：积分课不参与现金分账，避免「积分 → 现金」套利；积分课只累计导师贡献值与等级。

### 4.3 课程状态机

```
draft（草稿）
  → pending（待审核）
      → published（已发布）
          → suspended（已下架/冻结）
          → archived（已归档）
      → rejected（驳回）→ draft
```

- 已发布课程修改**标题/价格/大纲**需重新审核；仅改简介文案走轻审核。
- 已有报名学员的课程不可直接删除，只能下架；下架需填写原因并通知学员。
- 开课后下架：未开始章节按比例退款，已学章节不退。

### 4.4 报名状态机

```
pending_payment → active → learning → completed
       ↓             ↓
   cancelled      refunding → refunded
```

- `active`：已报名未开始学习；`learning`：有进度；`completed`：进度 100% 或线下全部签到。
- 线下课报名成功即占用名额；取消/退款释放名额。
- 名额售罄后进入候补队列（P1）。

### 4.5 班级与课次

- 一个班级绑定 1 门课程 + 1 名班主任（可另设导师为授课人）。
- 线下课班级状态：`draft → recruiting → ongoing → finished`。
- 课次状态：`scheduled → checkin_open → finished`；可 `cancelled` 并自动通知改期。
- 签到方式：学员扫班主任出示的动态码 / 定位签到（100m 内）/ 班主任代签；请假需提前 2h。
- 出勤结果：`present / late / absent / leave`，迟到阈值可配置（默认开课后 15 分钟）。

---

## 5. 交易、退款与结算规则

### 5.1 定价

- 课程支持：原价、现价、积分价、早鸟价（P1）、优惠券（复用现有券体系）。
- 价格变更需审核；已产生的订单不受影响。
- 线下课按班期定价，同一课程不同班期可不同价。

### 5.2 退款规则（默认值，后台可配）

| 课程类型 | 可退条件 | 退款比例 |
|---|---|---|
| 录播 / 图文 | 购买 7 天内且学习进度 < 20% | 100% |
| 录播 / 图文 | 超出 7 天或进度 ≥ 20% | 不退 |
| 线下课 | 开课前 ≥ 48h | 100% |
| 线下课 | 开课前 24–48h | 70% |
| 线下课 | 开课前 < 24h | 不退，可转班 1 次 |
| 平台原因（取消/改期/师资变更） | 无条件 | 100% |

流程：学员申请 → 导师 48h 内确认（超时自动转平台）→ 平台仲裁 → 原路退款 → 追回已结算收益。

### 5.3 分账与结算

- 平台抽成：默认 20%，按类目/校区可覆盖，区间 0–50%。
- 导师实收 =（实付金额 − 退款 − 优惠券分摊）×（1 − 抽成）。
- 班主任津贴：线下课按「班期 × 课时」计，默认 30 元/课时/班，从课程成本列支，由平台结算。
- 解冻：课程结束（或报名后 7 天，取较晚）T+7 解冻，每月 1 日 / 15 日生成结算批次。
- 负余额：退款追回导致负值时，从后续收益抵扣，连续 2 期未补齐则冻结新课发布。

---

## 6. 内容审核与合规

1. 课程标题、简介、章节图文、测验题目、问答、评价统一走「机器审核 → 人工复核」。
2. 认证材料（教师证/学生证）仅审核人员可见，前台只展示「已认证」与认证类型。
3. 课程封面与视频需版权承诺；用户可举报，举报进入后台工单。
4. 未成年人/校外培训合规：线下课需登记授课地点与安全责任人，平台保留抽检权。
5. 课程内容不得出现站外引流（微信号、二维码），与社区规则一致。

---

## 7. 数据模型（建议）

> 命名沿用现有 Laravel 模块风格，金额字段用整数分，时间统一 UTC 存储。

| 表 | 关键字段 | 说明 |
|---|---|---|
| `course_categories` | id, parent_id, name, sort, status | 两级类目 |
| `courses` | id, public_id, campus_id, tutor_id, category_id, type(video/column/offline), title, subtitle, cover, intro, price, original_price, points_price, sale_type, status, review_status, rating, student_count, published_at | 课程主表 |
| `course_chapters` | id, course_id, title, sort, is_free | 章节 |
| `course_lessons` | id, chapter_id, type(video/article/quiz), title, media_url, duration, content, sort, is_trial | 课时 |
| `course_quizzes` | id, lesson_id, pass_score, max_attempts, questions_json | 测验 |
| `course_quiz_attempts` | id, quiz_id, user_id, score, status, answers_json, submitted_at | 答题记录 |
| `course_classes` | id, course_id, campus_id, class_teacher_id, name, capacity, enrolled_count, start_at, end_at, status | 班级 |
| `course_class_sessions` | id, class_id, title, start_at, end_at, location_name, lat, lng, checkin_code, checkin_status | 课次 |
| `course_enrollments` | id, course_id, class_id, user_id, order_id, source, status, progress, started_at, completed_at | 报名 |
| `course_lesson_progress` | id, enrollment_id, lesson_id, position, duration, completed_at | 学习进度 |
| `course_attendance` | id, session_id, enrollment_id, status, checked_at, checkin_type, remark | 出勤 |
| `course_assignments` | id, lesson_id, class_id, title, content, due_at | 作业 |
| `course_submissions` | id, assignment_id, enrollment_id, content, attachments_json, score, feedback, graded_by, graded_at | 作业提交 |
| `course_reviews` | id, course_id, enrollment_id, user_id, rating, content, is_anonymous, status | 评价 |
| `course_questions` | id, course_id, lesson_id, user_id, content, status, answered_at | 提问 |
| `course_answers` | id, question_id, user_id, role, content | 回答 |
| `course_role_applications` | id, user_id, role(tutor/class_teacher), campus_id, real_name, identity_type, materials_json, intro, status, reviewer_id, review_remark, expires_at | 认证申请 |
| `course_tutor_profiles` | id, user_id, campus_id, title, bio, tags_json, rating, course_count, student_count, status | 导师档案 |
| `course_earnings` | id, tutor_id, course_id, enrollment_id, gross_amount, platform_fee, net_amount, status, available_at | 收益明细 |
| `course_settlements` | id, batch_no, payee_type, payee_id, amount, status, paid_at | 结算批次 |
| `course_settings` | key, value | 抽成、退款、签到阈值等 |

索引建议：`courses(campus_id, status, type)`、`course_enrollments(user_id, status)`、`course_enrollments(course_id, status)`、`course_attendance(session_id)`。

> 待定：课程订单是复用 `orders` 增加 `biz_type=course`，还是独立 `course_orders`。建议复用，退款/对账链路成本最低（详见第 12 节决策项）。

---

## 8. 页面清单与信息架构

### 8.1 入口策略

- 一期**不改 TabBar**（当前为 首页 / 任务 / 发布 / 社区 / 我的）。
- 入口三处：首页金刚区「课程」、我的「我的课程」、课程分享卡片/短链。
- 二期根据数据决定是否升级为一级 Tab（原型中已预留课程广场的 Tab 视觉）。

### 8.2 学员端页面

| 页面 | 路由建议 | 核心内容 |
|---|---|---|
| 课程广场 | `pages/course/index` | 搜索、分类（录播/专栏/线下/免费）、Banner、推荐、课程卡片流、筛选排序 |
| 课程详情 | `pages/course/detail` | 封面、价格、导师卡、评分人数、标签、大纲（试看/锁）、评价、问答、底部报名栏 |
| 学习页（录播） | `pages/course/learn` | 播放器、章节目录、进度、笔记、答疑、下一节 |
| 阅读页（图文） | `pages/course/article` | 正文、随堂测验、提交与解析 |
| 测验结果 | `pages/course/quiz-result` | 得分、对错、解析、重考/下一节 |
| 线下课详情 | `pages/course/offline-detail` | 班期、课表、地点、名额、班主任、退款规则、报名 |
| 我的课程 | `pages/course/my` | 学习中/已报名/已完成、进度、待签到提醒 |
| 班级详情 | `pages/course/class` | 公告、下次课、课表、签到、作业、同学 |
| 签到页 | `pages/course/checkin` | 扫码/定位签到、结果、请假 |
| 评价 | `pages/course/review` | 评分、标签、文字、匿名 |
| 申请认证 | `pages/course/apply` | 导师/班主任二选一、材料、进度查询 |

### 8.3 导师工作台

| 页面 | 路由建议 | 核心内容 |
|---|---|---|
| 工作台 | `pages/tutor/dashboard` | 收入、评分、学员、完课率、待办（待答疑/待结课/审核驳回） |
| 课程管理 | `pages/tutor/courses` | 课程列表、状态、数据、上下架、复制 |
| 课程编辑 | `pages/tutor/course-edit` | 四步：基本信息 → 章节内容 → 定价开班 → 提交审核 |
| 学员数据 | `pages/tutor/students` | 名单、进度、测验、退款 |
| 答疑 | `pages/tutor/qa` | 待回复问题、按课程筛选 |
| 收益 | `pages/tutor/earnings` | 可提现/冻结/累计、流水、结算规则 |

### 8.4 班主任工作台

| 页面 | 路由建议 | 核心内容 |
|---|---|---|
| 工作台 | `pages/class-teacher/dashboard` | 班级卡、今日课表、待批作业、到课率、快捷操作 |
| 班级详情 | `pages/class-teacher/class` | 学员名单、学习进度、签到状态、批量提醒 |
| 课表与签到 | `pages/class-teacher/schedule` | 课次列表、发起签到、动态码、请假审批 |
| 作业批改 | `pages/class-teacher/homework` | 待批/已批、打分与评语 |
| 公告 | `pages/class-teacher/notice` | 发布班级公告，触达学员 |

### 8.5 管理后台页面

| 页面 | 路由建议 | 核心内容 |
|---|---|---|
| 课程管理 | `/course/list` | 筛选、表格、状态、推荐位、上下架 |
| 课程审核 | `/course/review` | 待审队列 + 详情抽屉（内容预览、材料、通过/驳回） |
| 类目管理 | `/course/categories` | 两级类目、排序、启停 |
| 认证审核 | `/course/applications` | 导师/班主任申请、材料、通过/驳回、有效期 |
| 班级管理 | `/course/classes` | 班级、排课、班主任、学员数、到课率 |
| 结算管理 | `/course/settlements` | 收益明细、批次、打款状态、负余额 |
| 课程配置 | `/course/settings` | 抽成、退款阈值、签到阈值、申请条件、开关 |

后台菜单建议挂在「社区内容」之后新增一级「课程中心」，或作为「内容与教学」分组。

---

## 9. 关键页面 UI 说明

> 原型：`design/prototypes/course-module/index.html`，可直接打开并点击。

### 9.1 课程广场

- 顶部：校区名 + 搜索 + 消息；下拉可切换校区（受校区隔离）。
- 主视觉：深墨绿到品牌绿的渐变 Banner，左侧大标题「新学期，跟对人学」，右侧课程封面；不使用通用插画。
- 分类 Tab：全部 / 录播课 / 专栏课 / 线下课 / 免费课，滑动切换。
- 筛选行：综合排序、价格、好评、只看可试听。
- 卡片：16:9 封面（渐变 + 课程类型角标 + 价格角标），标题两行截断，导师头像行，评分 + 学习人数 + 校区标签。
- 空态/开关关闭态：显示「课程板块当前未开放」并保留返回。

### 9.2 课程详情

- 首屏：封面 + 标题 + 价格 + 「可试看 2 节」标签。
- 导师卡：头像、认证徽章、职称、课程数/学员数、关注按钮。
- 数据条：评分、学习人数、完课率。
- 大纲：章节折叠，试看节高亮，锁标识；显示总时长/节数。
- 评价：评分分布 + 2 条精选评价。
- 底部吸底：咨询、收藏、主 CTA（免费报名 / ¥199 立即报名 / 积分兑换）。
- 付费课展示退款规则的一句话摘要，点击展开完整规则。

### 9.3 学习页

- 播放器区域深色，右上角「课程进度 3/12」。
- 章节目录默认展开当前章，已完成打勾，锁定节置灰。
- Tab：目录 / 笔记 / 答疑；笔记自动保存时间。
- 底部：上一节 / 下一节；学完弹出「完成本节，继续下一节」。
- 图文阅读页：正文 16px/1.9，重点用品牌绿左边框；测验卡片独立成块，选项点击即选中，提交后展示对错与解析。

### 9.4 线下课详情与签到

- 班期选择（日期/时间/剩余名额），售罄置灰。
- 课表时间线：3 次课，含地点、授课人、状态。
- 班主任卡：头像、带班数、响应时长、私信入口。
- 签到页：大按钮「立即签到」，定位状态提示；成功后显示绿色对勾与时间；异常时提供「申请请假」。

### 9.5 导师工作台

- 顶部深色身份卡：头像、认证导师、评分、本月收入、可提现。
- 四宫格数据：课程数 / 学员数 / 完课率 / 待答疑。
- 待办：审核驳回、待结课、待回复问题，按优先级排序。
- 快捷入口：发布课程、课程管理、学员数据、收益。
- 课程编辑四步条固定顶部，底部「保存草稿 / 提交审核」；提交前校验必填与内容安全。

### 9.6 班主任工作台

- 班级切换器（多班时）。
- 关键指标：学员数、到课率、平均进度、待批作业。
- 今日课表卡：时间、地点、签到状态、发起签到按钮。
- 学员名单：头像、姓名、进度条、签到状态、一键提醒；支持批量选择。
- 签到管理：动态码 + 倒计时刷新 + 已签到/未签到分栏 + 代签。

### 9.7 管理后台

- 沿用现有 antd 风格：左侧导航 + 顶部筛选 + 表格 + 右侧抽屉详情。
- 课程审核抽屉：左内容预览（封面、简介、大纲、试看），右审核信息（导师、资质、类目、价格、风险提示），底部通过/驳回。
- 认证审核：材料缩略图、身份类型、校区、历史申请记录。
- 结算：批次、金额、状态、负余额标红、导出。
- 配置：抽成比例、退款阈值、签到阈值、申请条件；保存草稿 → 发布，高风险二次验证。

---

## 10. 接口草案

### 10.1 学员端

```
GET    /api/v1/courses                    课程列表（type/category/keyword/free/sort/campus）
GET    /api/v1/courses/{publicId}         课程详情
GET    /api/v1/courses/{publicId}/chapters
POST   /api/v1/courses/{publicId}/enroll  免费/积分报名
POST   /api/v1/courses/{publicId}/orders  现金下单
GET    /api/v1/my/courses                 我的课程
GET    /api/v1/my/courses/{publicId}      我的课程详情（含进度）
POST   /api/v1/lessons/{id}/progress      上报学习进度
GET    /api/v1/lessons/{id}/quiz          获取测验
POST   /api/v1/quizzes/{id}/attempts      提交测验
GET    /api/v1/classes/{publicId}         班级详情
GET    /api/v1/classes/{publicId}/sessions
POST   /api/v1/sessions/{id}/checkin      签到
POST   /api/v1/sessions/{id}/leave        请假
POST   /api/v1/courses/{publicId}/reviews 评价
GET    /api/v1/courses/{publicId}/questions
POST   /api/v1/courses/{publicId}/questions
```

### 10.2 认证与工作台

```
POST   /api/v1/course-role-applications        提交导师/班主任申请
GET    /api/v1/course-role-applications/my     我的申请与状态
GET    /api/v1/tutor/dashboard
GET    /api/v1/tutor/courses
POST   /api/v1/tutor/courses
PATCH  /api/v1/tutor/courses/{publicId}
POST   /api/v1/tutor/courses/{publicId}/submit
GET    /api/v1/tutor/courses/{publicId}/students
GET    /api/v1/tutor/earnings
GET    /api/v1/class-teacher/dashboard
GET    /api/v1/class-teacher/classes
POST   /api/v1/class-teacher/classes/{publicId}/sessions
POST   /api/v1/class-teacher/sessions/{id}/checkin/open
POST   /api/v1/class-teacher/attendance/{id}   代签/改签
GET    /api/v1/class-teacher/submissions
POST   /api/v1/class-teacher/submissions/{id}/grade
POST   /api/v1/class-teacher/classes/{publicId}/notices
```

### 10.3 管理后台

```
GET    /api/v1/admin/courses
POST   /api/v1/admin/courses/{publicId}/review
GET    /api/v1/admin/course-categories
POST   /api/v1/admin/course-categories
GET    /api/v1/admin/course-applications
POST   /api/v1/admin/course-applications/{id}/review
GET    /api/v1/admin/course-classes
GET    /api/v1/admin/course-settlements
POST   /api/v1/admin/course-settlements/{id}/confirm
GET    /api/v1/admin/course-settings
PUT    /api/v1/admin/course-settings
```

约定：分页 `page/page_size`，错误码沿用现有业务错误码体系；写接口需校区门禁与功能开关校验。

---

## 11. 与现有系统的集成点

| 现有能力 | 集成方式 |
|---|---|
| 校区隔离 | 课程、班级、订单、数据默认按 `campus_id` 隔离；公开课可配置跨校区可见，但报名仍归属学员校区 |
| 功能开关 | 新增父开关 `module_course`，子开关 `course_video`、`course_column`、`course_offline`、`course_trade`、`course_class`、`course_tutor`、`course_review`，接入 ModuleRegistry 与 release-control |
| 订单/支付/退款 | 建议复用 `orders` + `biz_type=course`，退款走现有售后链路并增加课程专属规则 |
| 积分 | 积分兑换课程复用积分流水，幂等键 = 报名单号 |
| 钱包/提现 | 导师收益进入钱包余额，提现复用现有提现与复核 |
| 内容安全 | 标题/简介/图文/问答/评价走现有机审 + 人审记录 |
| 通知 | 报名成功、开课提醒、作业批改、退款、结算；复用站内信 + 小程序订阅 + 公众号 |
| 装修中心 | 课程广场 Banner、精选课程、分类入口作为 sections 接入 |
| 用户公开主页 | 导师/班主任新增「课程」标签与认证徽章 |
| 海报/短链 | 课程分享复用现有海报与短链能力 |
| 客服工单 | 新增「课程」分类，投诉直达后台 |

---

## 12. 埋点与指标

- 曝光：`course_card_expose`、`course_detail_view`
- 转化：`course_enroll_click`、`course_order_paid`、`course_free_enroll`
- 学习：`lesson_play`、`lesson_complete`、`quiz_submit`、`quiz_pass`
- 线下：`session_checkin_open`、`session_checkin_success`、`session_leave`
- 运营：`tutor_apply_submit`、`application_approved`、`course_review_submit`、`course_publish`
- 质量：`review_submit`、`refund_apply`、`complaint_create`

看板维度：校区、类目、课程类型、导师、渠道。

---

## 13. 分期建议

### P0 · 可上线最小闭环

- 录播课 + 图文专栏（含随堂测验）
- 免费 / 积分 / 现金三种报名
- 导师申请认证、导师工作台、建课与提交审核
- 课程广场、课程详情、学习页、我的课程
- 后台课程管理、课程审核、类目、认证审核
- 复用订单/支付/退款/积分/钱包/内容安全/通知
- 功能开关与校区隔离

### P1 · 线下与班级

- 线下面授课、班级、课表、扫码/定位签到、请假
- 班主任申请认证、班主任工作台、学员名单、督学提醒
- 作业发布与批改、班级公告
- 出勤统计与班级数据

### P2 · 商业化与运营

- 导师收益、结算批次、提现联动、负余额处理
- 评价体系、问答、举报
- 装修中心接入、首页推荐位、优惠券/早鸟价
- 数据看板、退款仲裁工作台

### P3 · 增长（暂不做）

- 直播课、拼团、分销、课程卡、系列课、企业/学校团购

---

## 14. 待确认决策清单

| # | 待确认 | 选项 | 建议 |
|---|---|---|---|
| 1 | 课程订单是否独立建表 | 复用 `orders` / 独立 `course_orders` | 复用，降退款对账成本 |
| 2 | 导师收益是否现金结算 | 现金 / 仅积分与贡献值 | 现金 + 平台代扣，需财务确认个税与发票 |
| 3 | 积分课是否计现金收益 | 计 / 不计 | 不计，避免套利 |
| 4 | 是否允许跨校区售课 | 允许 / 仅本校 | 仅本校，公开课单独白名单 |
| 5 | 班主任资质门槛 | 任何人 / 需教师或辅导员证明 | 至少实名 + 身份证明，学校代理可初审 |
| 6 | 线下课场地与安全责任 | 平台承担 / 导师承担 / 共担 | 导师承担并签署承诺书，平台抽检 |
| 7 | 课程视频存储 | 现有 OSS / 新增点播服务 | 复用现有 OSS + 签名 URL，P1 评估点播转码 |
| 8 | 入口是否升级 TabBar | 首页金刚区 / 一级 Tab | 一期金刚区，二期看数据 |
| 9 | 退款阈值 | 上述默认 / 自定义 | 先按默认，后台可配 |
| 10 | 是否引入直播 | 本期 / 后续 | 后续，本期不做 |

---

## 15. 原型使用说明

打开 `design/prototypes/course-module/index.html`：

- 左侧为屏幕清单，按「学员端 / 导师端 / 班主任端 / 管理后台」分组，点击切换。
- 手机内可点击：分类 Tab、课程卡片、报名、播放、测验选项、签到、工作台 Tab、返回。
- 后台可点击：菜单、筛选 Tab、审核按钮（打开右侧抽屉）。
- 所有数据为演示数据，不代表真实业务数据。
