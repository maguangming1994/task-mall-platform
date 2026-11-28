# 课程板块 P0 · 任务拆解

> 依赖：`docs/specs/course-module/spec.md`（已审批）
> 状态标记：`[ ]` 待做 / `[x]` 完成

## A. 后端数据层
- [x] A1 新建迁移 `2026_11_28_120000_create_course_module_tables.php`（10 表）
- [x] A2 新建迁移 `2026_11_28_120100_add_course_enrollment_id_to_payments.php`
- [x] A3 新建 10 个模型（Course 覆盖 `applyCampusScope`）
- [x] A4 `Payment` 模型加 `course_enrollment_id` 与关系

## B. 后端服务层
- [x] B1 `CourseCatalogService`（meta/paginate/findVisible/present）
- [x] B2 `CourseEnrollmentService`（enroll/pay/markPaid/cancel/mine）
- [x] B3 `CourseLearningService`（outline/progress/quiz）
- [x] B4 `CourseApplicationService`（apply/mine/review）
- [x] B5 `CourseAuthoringService`（createDraft/update/saveOutline/submit/detail）
- [x] B6 `CourseAdminService`（list/show/review/changeStatus/categories/applications）

## C. 后端接口层
- [x] C1 `CourseController`、`CourseEnrollmentController`、`CourseLearningController`、`CourseApplicationController`、`CourseTutorController`
- [x] C2 `AdminCourseController`、`AdminCourseCategoryController`、`AdminCourseApplicationController`
- [x] C3 `routes/api.php` 引入控制器并挂载全部路由（含 module.gate / 权限中间件）
- [x] C4 `PaymentService::createCoursePayment` + `present`
- [x] C5 `WechatPayV3Gateway::description` 加课程分支
- [x] C6 `PaymentNotificationService` 支付成功/关闭分支接入课程

## D. 配置与权限
- [x] D1 `ModuleRegistry` 新增 3 个模块 + group `course`
- [x] D2 `RbacSeeder` 新增 4 个 course 权限并授权
- [x] D3 `AdminNavigationService` 新增「课程中心」导航项

## E. 用户端（apps/user-app）
- [x] E1 `src/api/courses.ts`
- [x] E2 `src/platform/modules.ts` 同步 3 个模块 + HOME_LINK_MODULE
- [x] E3 `src/pages.json` 注册分包 `pages-course` 8 页
- [x] E4 课程广场 `index.vue`
- [x] E5 课程详情 `detail.vue`（含报名与支付唤起）
- [x] E6 学习页 `learn.vue`（视频/图文/测验）
- [x] E7 我的课程 `my.vue`
- [x] E8 认证申请 `apply.vue`
- [x] E9 导师工作台/课程列表/课程编辑 3 页
- [x] E10 首页金刚区与「我的」入口

## F. 管理后台（apps/admin-web）
- [x] F1 `src/api/course.ts`
- [x] F2 课程管理页
- [x] F3 课程审核页
- [x] F4 类目管理页
- [x] F5 认证审核页
- [x] F6 `routes/index.tsx` 注册「课程中心」分组

## G. 测试与验证
- [x] G1 跨校区 Feature 测试
- [x] G2 报名与支付 Feature 测试
- [x] G3 学习与测验 Feature 测试
- [x] G4 后台权限与审核 Feature 测试
- [x] G5 输出构建与迁移验证命令（见 spec 第 10 节；当前工作区为 untrusted，需在本地/CI 执行）
- [x] G6 输出手工回归路径（见 spec 第 10 节）
