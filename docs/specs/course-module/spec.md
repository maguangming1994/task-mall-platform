# 课程板块 P0 工程规格（Spec）

> 关联产品设计：`docs/product/COURSE_MODULE_DESIGN_V1.md`
> 关联原型：`design/prototypes/course-module/index.html`
> 状态：待审批（审批通过后才进入编码）

## 1. 目标与范围

### 1.1 P0 交付
- 课程形态：**录播课、图文专栏（含随堂测验）**；线下面授/班级/签到/作业/结算留到 P1。
- 售卖：免费、积分、现金（钱包 + 微信支付）。
- **允许跨校区售课**（本次用户明确要求的核心变更）。
- 导师：申请认证 → 开通工作台 → 建课/大纲/定价 → 提交审核。
- 班主任：本 P0 仅开放「申请认证 + 后台审核」，工作台留 P1。
- 学员：课程广场、详情、报名、学习（录播进度 / 图文阅读 / 测验）、我的课程。
- 后台：课程管理、课程审核、类目管理、认证审核。
- 功能开关、校区隔离、权限、支付、积分、钱包全部复用现有能力。

### 1.2 非目标（P0 不做）
- 线下面授、班级、课次、签到、作业、候补。
- 退款仲裁、导师收益结算、提现（P2）。
- 课程评价、问答（P1）。
- 外部订阅消息通知（P1；P0 仅接口返回结果，不发外部通知）。
- 小程序 TabBar 改造（入口走首页金刚区 + 我的）。

## 2. 关键决策（需审批确认）

| # | 决策 | 结论 | 理由 |
|---|---|---|---|
| D1 | 跨校区售卖 | 课程新增 `visible_scope`（`campus` / `all`），导师可在建课时选择；平台开关 `course_cross_campus_enabled` 默认开 | 用户明确要求“运行跨校” |
| D2 | 跨校可见 | 广场/详情：`campus_id = 当前校区 OR visible_scope = 'all'`（仅 `published`） | 三处统一：可见、下单、报名归属 |
| D3 | 跨校报名归属 | 报名/学习/进度归属**学员所在校区**（`course_enrollments.campus_id = user.campus_id`），不写课程所属校区 | 校区隔离硬约束，数据归属清晰 |
| D4 | 课程订单 | **不改造 mall `orders`**；报名记录 `course_enrollments` 即支付凭证，`payments` 新增 `course_enrollment_id` | mall 订单带履约/发货/结算链路，复用它会把课程拖进商城结算；现有 `ExpressPickup`/`SecondHand` 已是“业务单 + payment FK”范式 |
| D5 | 积分课 | 积分课不计现金收益；取消且未学习时退回积分 | 避免积分套现 |
| D6 | 现金课退款 | P0 不支持退款（接口返回 `COURSE_REFUND_NOT_SUPPORTED`），仅可取消未支付报名 | 退款仲裁在 P1/P2 |
| D7 | 权限粒度 | 新增 `course.view`、`course.review`、`course.category_manage`、`course.application_review` | 与现有 `material.manage` 风格一致 |

> D4 与早前口头默认「复用 orders」不一致，原因是工程上 mall 订单强绑定履约结算。若坚持复用 orders，需要改动 `CheckoutOrderService`、`OrderSettlementService`、`PaymentNotificationService` 三处并新增 `biz_type` 分支，风险显著更高。

## 3. 数据模型

新增 10 张表，1 处 payments 扩展。金额一律整数分；时间 `timestampTz`。

### 3.1 `course_categories`
`id, public_id char(26) uniq, parent_id nullable FK self nullOnDelete, name varchar(40), sort_order uint default 0, status varchar(16) default 'active', timestamps, index(status)`

### 3.2 `courses`
`id, public_id char(26) uniq, campus_id FK campuses nullOnDelete, tutor_id FK users cascadeOnDelete, category_id FK course_categories nullOnDelete, type varchar(16) (video/column), title varchar(120), subtitle varchar(200) null, cover varchar(500) null, intro text null, sale_type varchar(16) (free/points/cash), price_cents uint default 0, original_price_cents uint default 0, points_price uint default 0, visible_scope varchar(16) default 'campus' (campus/all), status varchar(24) default 'draft' (draft/pending/published/rejected/suspended/archived), reject_reason varchar(255) null, rating decimal(3,2) default 5.00, student_count uint default 0, lesson_count uint default 0, published_at timestampTz null, timestamps, softDeletes`
索引：`(campus_id,status)`, `(status,type)`, `(tutor_id,status)`, `(visible_scope,status)`

### 3.3 `course_chapters`
`id, course_id FK cascade, title varchar(120), sort_order uint default 0, timestamps`，索引 `(course_id,sort_order)`

### 3.4 `course_lessons`
`id, chapter_id FK cascade, type varchar(16) (video/article/quiz), title varchar(120), media_url varchar(500) null, duration_seconds uint default 0, content longText null, sort_order uint default 0, is_trial bool default false, timestamps`，索引 `(chapter_id,sort_order)`

### 3.5 `course_quizzes`
`id, lesson_id FK cascade uniq, pass_score uint default 60, max_attempts uint default 3, questions json, timestamps`

### 3.6 `course_quiz_attempts`
`id, quiz_id FK cascade, enrollment_id FK cascade, user_id FK cascade, score uint, status varchar(16) (passed/failed), answers json, submitted_at timestampTz, timestamps`，索引 `(user_id,quiz_id)`

### 3.7 `course_enrollments`
`id, public_id char(26) uniq, campus_id FK campuses nullOnDelete, course_id FK cascade, user_id FK cascade, source varchar(16) (free/points/cash), status varchar(24) default 'pending_payment' (pending_payment/active/learning/completed/cancelled), price_cents uint default 0, paid_amount_cents uint default 0, payment_method varchar(16) null, progress uint default 0, idempotency_key_hash varchar(64) null uniq, paid_at, started_at, completed_at, cancelled_at, timestamps`
索引：`(user_id,status)`, `(course_id,status)`, `(campus_id,status)`

### 3.8 `course_lesson_progress`
`id, enrollment_id FK cascade, lesson_id FK cascade, position_seconds uint default 0, duration_seconds uint default 0, completed_at timestampTz null, timestamps, unique(enrollment_id,lesson_id)`

### 3.9 `course_role_applications`
`id, public_id char(26) uniq, user_id FK cascade, role varchar(20) (tutor/class_teacher), campus_id FK campuses nullOnDelete, real_name varchar(40), identity_type varchar(24), materials json, intro varchar(500) null, status varchar(16) default 'pending' (pending/approved/rejected), reviewer_id FK admin_users nullOnDelete, review_remark varchar(255) null, expires_at timestampTz null, timestamps`
索引：`(user_id,role,status)`, `(role,status)`

### 3.10 `course_tutor_profiles`
`id, user_id FK users uniq cascade, campus_id FK campuses nullOnDelete, title varchar(60) null, bio varchar(500) null, tags json null, rating decimal(3,2) default 5.00, course_count uint default 0, student_count uint default 0, status varchar(16) default 'active', timestamps`

### 3.11 `payments` 扩展
`course_enrollment_id` FK `course_enrollments` nullOnDelete，索引。

## 4. 状态机

- 课程：`draft → pending → published → suspended / archived`；`pending → rejected → draft`。已发布课程改标题/价格/大纲需重新审核（P0：编辑后自动回 `pending` 并下架）。
- 报名：`pending_payment → active → learning → completed`；`pending_payment → cancelled`；`active → cancelled`（免费/积分且 progress=0 才允许）。
- 认证申请：`pending → approved / rejected`；有效期 1 年。

## 5. 后端改动清单（精确到文件）

根目录 `apps/api`。

### 5.1 迁移
- 新增 `database/migrations/2026_11_28_120000_create_course_module_tables.php`：建 10 张表（顺序：categories → courses → chapters → lessons → quizzes → attempts → enrollments → progress → applications → tutor_profiles），`down()` 逆序 drop。
- 新增 `database/migrations/2026_11_28_120100_add_course_enrollment_id_to_payments.php`：`payments` 增列 + 索引；`down()` dropColumn。

### 5.2 模型 `app/Modules/Course/Models/`
`CourseCategory`、`Course`、`CourseChapter`、`CourseLesson`、`CourseQuiz`、`CourseQuizAttempt`、`CourseEnrollment`、`CourseLessonProgress`、`CourseRoleApplication`、`CourseTutorProfile`。

统一约定：
- `public_id` 在 `booted()` 用 `Str::ulid()` 生成；`getRouteKeyName()` 返回 `public_id`（Category/Course/Enrollment/Application）。
- 金额、计数、进度 `integer` cast；json 字段 `array` cast；时间 `datetime`。
- `Course`、`CourseEnrollment` 使用 `BelongsToCampus`；`Course` 覆盖 `applyCampusScope(Builder $b, ?int $campusId)`：
  - `null` → `whereRaw('1 = 0')`
  - 否则 `where(campus_id = $campusId OR visible_scope = 'all')`
- 关系：Course `chapters()->ordered()`、`lessons()`（hasManyThrough 或经 chapter）、`tutor()`（User）、`category()`、`enrollments()`；CourseChapter `lessons()`；CourseLesson `quiz()`；CourseEnrollment `course()`、`user()`、`progress()`；CourseQuiz `lesson()`、`attempts()`；CourseRoleApplication `user()`、`reviewer()`。

### 5.3 服务 `app/Modules/Course/Services/`
1. `CourseCatalogService`
   - `meta(): array` — 启用类目、类型、售卖方式、`cross_campus_enabled`。
   - `paginate(array $filters, ?int $campusId): array` — `withoutGlobalScope('campus_context')` 后显式加 `status='published'` + 可见性 `(campus_id=$campusId OR visible_scope='all')`；支持 `type/sale_type/category_id/keyword/sort(latest|hot|price_asc)`；返回 `items/pagination`。
   - `findVisible(string $publicId, ?int $campusId, ?int $userId): array` — 显式可见性校验（失败抛 404），返回详情 + 大纲（未报名时非试看课时隐藏 `content/media_url` 并置 `locked=true`）+ 当前用户报名状态。
   - `presentCard(Course $c): array`、`presentDetail(Course $c, ?CourseEnrollment $e): array`。
2. `CourseEnrollmentService`
   - `enroll(User $user, Course $course, string $idempotencyKey): array` — 校验 `campus.bound`、课程 published、跨校可见、未重复报名；free → 直接 active；points → `AssetLedgerService::debitPoints($user, points_price, '课程报名', "course-enroll:{public_id}:{user->id}", null, 'course')`，不足返回 `COURSE_POINTS_INSUFFICIENT`；cash → 建 `pending_payment` 报名并返回支付参数（见 `pay`）。
   - `pay(User $user, CourseEnrollment $e, string $method, string $scene, string $key, PaymentService $payments, AssetLedgerService $ledger): array`
     - wallet：`$ledger->changeWallet($user, -price, '课程报名', "course-wallet:{public_id}:{$key}")` 后 `markPaid`；
     - wechat：`$payments->createCoursePayment($e, $user, $scene, $key)`。
   - `markPaidInTransaction(CourseEnrollment $e, string $channel, int $amount): CourseEnrollment` — 行锁、幂等、金额校验、置 active/paid_at、`courses.student_count+1`。
   - `cancel(User $user, CourseEnrollment $e): CourseEnrollment` — cash 已支付 → `COURSE_REFUND_NOT_SUPPORTED`；free/points 且 progress=0 → cancelled，积分课 `grantPoints` 退回。
   - `mine(User $user, ?string $status): array`
   - `present(CourseEnrollment $e): array`
3. `CourseLearningService`
   - `outline(User $user, CourseEnrollment $e): array` — 合并课程大纲、进度、测验是否通过。
   - `saveProgress(User $user, CourseEnrollment $e, string $lessonPublicId, int $position, int $duration): array` — upsert 进度；视频 `position >= 0.9*duration` 视为完成；图文传 `duration=0` 时直接完成；重算 `progress = 完成课时/总课时`，更新 `active/learning/completed`。
   - `submitQuiz(User $user, CourseEnrollment $e, string $quizPublicId, array $answers): array` — 服务端判分（`questions[].answer` 为正确项索引），限制 `max_attempts`，存 `course_quiz_attempts`，返回 `score/status/correct/explain`。
4. `CourseApplicationService`
   - `apply(User $user, string $role, array $data): CourseRoleApplication` — 前置：`real_name_status === 'verified'` 且有 `campus_id`；存在 pending 或有效 approved 则返回 `COURSE_APPLICATION_EXISTS`。
   - `mine(User $user): array`
   - `review(AdminUser $admin, CourseRoleApplication $app, string $decision, ?string $remark): CourseRoleApplication` — approved 时 `expires_at = now()+1y`；tutor 同时 upsert `course_tutor_profiles`。
5. `CourseAuthoringService`（导师）
   - `createDraft(User $user, array $data): Course` — 需 approved tutor。
   - `update(User $user, Course $course, array $data): Course` — 归属校验；published 编辑后回 `pending`。
   - `saveOutline(User $user, Course $course, array $chapters): Course` — 事务内重建 chapters/lessons/quizzes，写 `lesson_count`。
   - `submit(User $user, Course $course): Course` — 校验至少 1 章 1 课；`draft/rejected → pending`。
6. `CourseAdminService`
   - `list(array $filters): array`（按 status/type/keyword/校区，带 tutor/category）
   - `show(Course $course): array`
   - `review(AdminUser $admin, Course $course, string $decision, ?string $remark): Course` — approve → published/`published_at`；reject → rejected + `reject_reason`。
   - `changeStatus(AdminUser $admin, Course $course, string $status): Course` — 仅 published→suspended、suspended→published。
   - `categories(): array`、`storeCategory/updateCategory/destroyCategory`
   - `applications(array $filters): array`

### 5.4 控制器 `app/Modules/Course/Http/Controllers/`
- 用户端：`CourseController`（meta/index/show）、`CourseEnrollmentController`（store/index/show/pay/cancel）、`CourseLearningController`（outline/progress/quiz）、`CourseApplicationController`（store/index）、`CourseTutorController`（dashboard/courses/store/update/outline/submit/students）。
- 后台：`AdminCourseController`（index/show/review/status）、`AdminCourseCategoryController`（index/store/update/destroy）、`AdminCourseApplicationController`（index/review）。
- 统一：`extends App\Http\Controllers\Controller`，返回 `ApiResponse::success/error`；分页结构 `{items, pagination:{page,page_size,total}}`。

### 5.5 路由 `routes/api.php`
- 顶部 `use` 引入 8 个控制器。
- 公开（`auth.optional` + `module.gate:module_course`）：
  - `GET /courses/meta`、`GET /courses`、`GET /courses/{course}`
- 登录区（`auth.access` 内）：
  - `module.gate:module_course`：`POST /courses/{course}/enrollments`（`campus.bound`, `throttle:20,1`）、`GET /course-enrollments`、`GET /course-enrollments/{enrollment}`、`POST /course-enrollments/{enrollment}/payments`、`POST /course-enrollments/{enrollment}/cancel`、`GET /course-enrollments/{enrollment}/outline`、`PUT /course-enrollments/{enrollment}/lessons/{lesson}/progress`、`POST /course-enrollments/{enrollment}/quizzes/{quiz}/attempts`
  - `module.gate:module_course_apply`：`GET/POST /me/course-role-applications`
  - `module.gate:module_course_tutor`：`GET /course-tutor/dashboard`、`GET/POST /course-tutor/courses`、`PUT /course-tutor/courses/{course}`、`PUT /course-tutor/courses/{course}/outline`、`POST /course-tutor/courses/{course}/submit`、`GET /course-tutor/courses/{course}/students`
- 后台（`auth.admin`,`admin.campus` 内）：
  - `GET/POST /admin/course/categories`、`PUT/DELETE /admin/course/categories/{category}` → `admin.permission:course.category_manage`
  - `GET /admin/courses`、`GET /admin/courses/{course}` → `course.view`
  - `POST /admin/courses/{course}/review`、`POST /admin/courses/{course}/status` → `course.review`
  - `GET /admin/course-applications`、`POST /admin/course-applications/{application}/review` → `course.application_review`

### 5.6 支付链路改造
- `app/Modules/Payment/Models/Payment.php`：`$fillable` 加 `course_enrollment_id`；新增 `courseEnrollment(): BelongsTo`。
- `app/Modules/Payment/Services/PaymentService.php`：新增 `createCoursePayment(CourseEnrollment $e, User $user, string $method, string $scene, string $key): Payment`（wallet 走 `AssetLedgerService::changeWallet` + 报名服务 `markPaid`；wechat 复用 `wechat->prepare`）；`present()` 增 `course_enrollment_id`。
- `app/Modules/Payment/Services/WechatPayV3Gateway.php::description()`：新增 `course_enrollment_id` 分支，返回 `'课程报名 '.$payment->courseEnrollment->public_id`。
- `app/Modules/Payment/Services/PaymentNotificationService.php`：构造器注入 `CourseEnrollmentService`；成功分支新增 `elseif ($locked->course_enrollment_id)` → `markPaidInTransaction(...'wechat'...)`；关闭分支新增 course 空操作注释分支（保持待支付可重新发起）。

### 5.7 开关 / 权限 / 导航
- `app/Modules/Operations/Support/ModuleRegistry.php`：
  - `module_course`（在线课程，parent null，group `course`）
  - `module_course_apply`（parent `module_course`）
  - `module_course_tutor`（parent `module_course`）
  - `GROUPS` 增 `'course' => '在线课程'`
- `apps/user-app/src/platform/modules.ts`：`ModuleCode` 与 `MODULE_REGISTRY` 同步加 3 项；`HOME_LINK_MODULE.course = 'module_course'`。
- `database/seeders/RbacSeeder.php`：新增 4 个 course 权限；`operations_admin` / `campus_agent` / `region_agent` 授予；`super_admin` 自动全量。生产需手动执行该 Seeder。
- `app/Modules/Admin/Services/AdminNavigationService.php`：新增 `['code'=>'course','label'=>'课程中心','icon'=>'ReadOutlined','path'=>'/course','permissions'=>['course.view','course.review','course.category_manage','course.application_review']]`。

## 6. 用户端改动（apps/user-app）

### 6.1 新增页面（分包 `pages-course`）
| 文件 | 说明 |
|---|---|
| `src/pages-course/index.vue` | 课程广场：分类 Tab、筛选、卡片流、下拉刷新 |
| `src/pages-course/detail.vue` | 课程详情：封面、价格、导师卡、大纲（试看/锁）、底部报名栏 |
| `src/pages-course/learn.vue` | 学习页：视频/图文/测验三态、章节目录、进度上报 |
| `src/pages-course/my.vue` | 我的课程：学习中/已完成/已取消 |
| `src/pages-course/apply.vue` | 导师/班主任认证申请 |
| `src/pages-course/tutor-dashboard.vue` | 导师工作台：课程数、学员数、待办 |
| `src/pages-course/tutor-courses.vue` | 我的课程列表（含草稿/审核状态） |
| `src/pages-course/tutor-course-edit.vue` | 四步编辑：基本信息→大纲→定价→提交 |

### 6.2 注册与入口
- `src/pages.json`：`subPackages` 追加 `root: "pages-course"` 及上述 8 个 page（`navigationBarTitleText` 对应中文名；`index.vue` 可用 `navigationStyle: custom`）。
- `src/api/courses.ts`（新建）：`getCourseMeta/listCourses/getCourse/enrollCourse/payEnrollment/listMyEnrollments/getEnrollmentOutline/saveLessonProgress/submitQuiz/getMyCourseApplication/applyCourseRole` 及导师工作台 6 个方法；统一用 `apiRequest` + `toQueryString`。
- `src/pages/index/index.vue`：`createDefaultHome().modules.quick_entries` 增 `{ id: 'cat-course', label: '在线课程', link_type: 'course' }`；在现有 link 分发函数中新增 `course → /pages-course/index`。
- `src/pages/account/index.vue`：`baseServices` 增「我的课程」；`serviceModuleMap` 增 `course: 'module_course'`。
- 门禁：各页 `onLoad` 先 `await useModulesStore().ensureReady()`，未启用显示 `ModulePlaceholder`；报名/申请前校验 `auth.isAuthenticated` 与 `real_name_status === 'verified'`。
- 支付：`learn/detail` 报名后按 `payment.client_payload.kind` 条件编译 `uni.requestPayment`（`MP-WEIXIN`）/ `invokeWechatJsapiPayment`（H5），成功后轮询 `GET /course-enrollments/{id}`。

## 7. 管理后台改动（apps/admin-web）

- 新建 `src/api/course.ts`：`listCourseCategories/createCourseCategory/updateCourseCategory/deleteCourseCategory/listManagedCourses/getManagedCourse/reviewManagedCourse/changeCourseStatus/listCourseApplications/reviewCourseApplication`（复用 `adminRequest`）。
- 新建 `src/features/course/CourseManagementPage.tsx`：筛选 + 表格 + 详情抽屉 + 下架/恢复。
- 新建 `src/features/course/CourseReviewPage.tsx`：待审队列 + 大纲预览 + 通过/驳回（驳回必填原因）。
- 新建 `src/features/course/CourseCategoryPage.tsx`：类目 CRUD + 排序 + 启停。
- 新建 `src/features/course/CourseApplicationPage.tsx`：导师/班主任申请列表 + 材料查看 + 通过/驳回。
- `src/routes/index.tsx`：4 个 `lazyOf` 注册；`ADMIN_GROUPS` 新增一级分组 `{ key:'course', label:'课程中心', icon:<ReadOutlined/>, accent:'#8b5cf6', pages:[...] }`，4 个页面 `navCode: 'course'`。
- 复用 `components/xq` 的 `PageHead / Pill / Links` 与 `xq-card/xq-filter/xq-table` 样式。

## 8. 跨校规则落实（三处必须一致）
1. 可见：`CourseCatalogService::paginate/findVisible` 显式 `(campus_id = 当前校区 OR visible_scope='all')` 且 `status='published'`。
2. 下单：`CourseEnrollmentService::enroll` 再次调用可见性断言，禁止未发布/不可见课程报名。
3. 归属：`course_enrollments.campus_id = user.campus_id`；导师收益/统计按课程 `campus_id`，学员数据按报名 `campus_id`，两者不混用。

## 9. 测试
- `tests/Feature/Course/CourseCrossCampusTest.php`：A 校课程 `visible_scope=all` 在 B 校广场可见、可报名，报名 `campus_id` 为 B 校；`visible_scope=campus` 在 B 校不可见。
- `tests/Feature/Course/CourseEnrollmentTest.php`：免费直接 active；积分扣减幂等；现金创建 pending + 钱包支付后 active；重复报名被拒。
- `tests/Feature/Course/CourseLearningTest.php`：视频 90% 完成、图文完成、测验判分与次数限制、完课状态。
- `tests/Feature/Course/CourseAdminTest.php`：无 `course.review` 权限 403；approve 后 published；reject 必填原因；campus_agent 只能看到本校课程。
- 扩展 `tests/Unit/ModuleRegistryTest` 的自动一致性校验（若已有该测试，仅确认新 code 通过，不改断言）。

## 10. 验证步骤
> 当前工作区被标记为 untrusted，我无法执行仓库内脚本。以下命令由你在本地/CI 执行：
1. `cd apps/api && php artisan migrate --pretend` 检查 2 个迁移。
2. `php artisan migrate`（生产部署会自动 `migrate --force`）。
3. `php artisan db:seed --class=RbacSeeder`（生产需手动）。
4. `php artisan test --filter=Course`。
5. `cd apps/user-app && npm run build:mp-weixin`；`cd apps/admin-web && npm run build`。
6. 手工回归：后台新建类目 → 学员申请导师 → 后台审核 → 导师建课（选“允许跨校区”）→ 提交 → 后台通过 → B 校学员广场可见并报名（免费/积分/现金各一次）。

## 11. 风险与回滚
- 新增表与列均可安全回滚（`down()` 完整）。
- 支付新增 FK 列对既有支付无影响；`PaymentNotificationService` 仅在 `course_enrollment_id` 非空时走新分支。
- 生产 Seeder 不自动执行，未执行时课程后台菜单不显示（fail-close），不影响既有功能。
- 课程开关默认关闭（`module_course` 默认未开启），上线后可灰度到指定校区。

## 12. 审批
请确认：
1. D1–D7 决策，尤其 **D4 用 `course_enrollments` 代替复用 mall `orders`**。
2. P0 范围（不含线下课/退款/收益结算/评价问答）。
3. 是否同意在 `payments` 表新增 `course_enrollment_id`。
