import {
  AccountBookOutlined,
  ApiOutlined,
  ApartmentOutlined,
  AppstoreOutlined,
  CoffeeOutlined,
  AuditOutlined,
  BankOutlined,
  BarChartOutlined,
  BgColorsOutlined,
  CarOutlined,
  CheckCircleOutlined,
  CalendarOutlined,
  CloudSyncOutlined,
  CommentOutlined,
  CustomerServiceOutlined,
  DashboardOutlined,
  DatabaseOutlined,
  EnvironmentOutlined,
  ExperimentOutlined,
  FileDoneOutlined,
  FileProtectOutlined,
  FileSearchOutlined,
  FileTextOutlined,
  FireOutlined,
  FolderOpenOutlined,
  FundProjectionScreenOutlined,
  GiftOutlined,
  HistoryOutlined,
  IdcardOutlined,
  LinkOutlined,
  LockOutlined,
  MessageOutlined,
  NodeIndexOutlined,
  NotificationOutlined,
  PercentageOutlined,
  PictureOutlined,
  PrinterOutlined,
  ProfileOutlined,
  QrcodeOutlined,
  ReadOutlined,
  RobotOutlined,
  RocketOutlined,
  SafetyCertificateOutlined,
  SettingOutlined,
  ShopOutlined,
  ShoppingCartOutlined,
  ShoppingOutlined,
  SnippetsOutlined,
  StarOutlined,
  TagOutlined,
  TeamOutlined,
  TrophyOutlined,
  UnorderedListOutlined,
  UsergroupAddOutlined,
  VideoCameraOutlined,
  WalletOutlined,
} from '@ant-design/icons'
import { lazy, useEffect, useState, type ComponentType, type LazyExoticComponent, type ReactNode } from 'react'
import type { NavigationItem } from '../api/admin'

export interface AdminPageDef {
  path: string
  title: string
  navCode: string
  /** 应用中心卡片上的说明文案 */
  description: string
  /** 应用中心卡片图标 */
  icon: ReactNode
  element: LazyExoticComponent<ComponentType>
  /** 不在侧边栏展示，但仍参与路由解析（如单店控制台）。 */
  hidden?: boolean
  /** 页面所需权限；未配置时按导航分组显示。 */
  permission?: string
}
export interface AdminGroupDef {
  key: string
  label: string
  icon: ReactNode
  /** 应用中心分组主色 */
  accent: string
  pages: AdminPageDef[]
}

const loaders = new WeakMap<object, () => Promise<unknown>>()

const lazyOf = <K extends string>(loader: () => Promise<Record<K, ComponentType>>, name: K) => {
  const component = lazy(() => loader().then((m) => ({ default: m[name] })))
  loaders.set(component as unknown as object, loader)
  return component
}

/** 悬停预加载：提前拉取页面代码块，减少首次点击的等待 */
export function preloadPage(path: string) {
  const clean = path.split('?')[0]
  for (const group of ADMIN_GROUPS) {
    const page = group.pages.find((item) => item.path === clean)
    if (!page) continue
    const loader = loaders.get(page.element as unknown as object)
    if (loader) void loader().catch(() => undefined)
    return
  }
}

const AppCenterPage = lazyOf(() => import('../features/app-center/AppCenterPage'), 'AppCenterPage')
const FavoritesPage = lazyOf(() => import('../features/favorites/FavoritesPage'), 'FavoritesPage')
const DashboardPage = lazyOf(() => import('../features/dashboard/DashboardPage'), 'DashboardPage')
const TaskAuditPage = lazyOf(() => import('../features/tasks/TaskAuditPage'), 'TaskAuditPage')
const TaskPublishApprovalPage = lazyOf(() => import('../features/tasks/TaskPublishApprovalPage'), 'TaskPublishApprovalPage')
const TalentPublisherApplicationPage = lazyOf(() => import('../features/tasks/TalentPublisherApplicationPage'), 'TalentPublisherApplicationPage')
const TaskManagementPage = lazyOf(() => import('../features/tasks/TaskManagementPage'), 'TaskManagementPage')
const TaskTemplateCenterPage = lazyOf(() => import('../features/tasks/TaskTemplateCenterPage'), 'TaskTemplateCenterPage')
const TaskPublishOptionPage = lazyOf(() => import('../features/tasks/TaskPublishOptionPage'), 'TaskPublishOptionPage')
const ExamManagementPage = lazyOf(() => import('../features/exam/ExamManagementPage'), 'ExamManagementPage')
const ProductsPage = lazyOf(() => import('../features/products/ProductsPage'), 'ProductsPage')
const ProductEditorPage = lazyOf(() => import('../features/products/ProductEditorPage'), 'ProductEditorPage')
const DistributionCommissionsPage = lazyOf(() => import('../features/products/DistributionCommissionsPage'), 'DistributionCommissionsPage')
const DistributionApplicationsPage = lazyOf(() => import('../features/products/DistributionApplicationsPage'), 'DistributionApplicationsPage')
const DistributionMembersPage = lazyOf(() => import('../features/products/DistributionMembersPage'), 'DistributionMembersPage')
const DistributionLevelsPage = lazyOf(() => import('../features/products/DistributionLevelsPage'), 'DistributionLevelsPage')
const DistributionSettingsPage = lazyOf(() => import('../features/products/DistributionSettingsPage'), 'DistributionSettingsPage')
const CategoriesPage = lazyOf(() => import('../features/products/CategoriesPage'), 'CategoriesPage')
const InventoryPage = lazyOf(() => import('../features/products/InventoryPage'), 'InventoryPage')
const CardKeysPage = lazyOf(() => import('../features/card-keys/CardKeysPage'), 'CardKeysPage')
const CouponsPage = lazyOf(() => import('../features/products/CouponsPage'), 'CouponsPage')
const DealerProcurementPage = lazyOf(() => import('../features/dealers/DealerProcurementPage'), 'DealerProcurementPage')
const DealerOrdersPage = lazyOf(() => import('../features/dealers/DealerOrdersPage'), 'DealerOrdersPage')
const DealerShippingPage = lazyOf(() => import('../features/dealers/DealerShippingPage'), 'DealerShippingPage')
const DealerPrintersPage = lazyOf(() => import('../features/dealers/DealerPrintersPage'), 'DealerPrintersPage')
const SecondHandAuditPage = lazyOf(() => import('../features/second-hand/SecondHandAuditPage'), 'SecondHandAuditPage')
const OrdersPage = lazyOf(() => import('../features/orders/OrdersPage'), 'OrdersPage')
const AfterSalesPage = lazyOf(() => import('../features/after-sales/AfterSalesPage'), 'AfterSalesPage')
const AssetManagementPage = lazyOf(() => import('../features/assets/AssetManagementPage'), 'AssetManagementPage')
const PointsPage = lazyOf(() => import('../features/assets/PointsPage'), 'PointsPage')
const UsersPage = lazyOf(() => import('../features/users/UsersPage'), 'UsersPage')
const CommunityManagementPage = lazyOf(() => import('../features/community/CommunityManagementPage'), 'CommunityManagementPage')
const CircleManagementPage = lazyOf(() => import('../features/circles/CircleManagementPage'), 'CircleManagementPage')
const CircleModerationLogsPage = lazyOf(() => import('../features/circles/CircleModerationLogsPage'), 'CircleModerationLogsPage')
const CommunityPromotionPage = lazyOf(() => import('../features/community/CommunityPromotionPage'), 'CommunityPromotionPage')
const CommunityTopicPage = lazyOf(() => import('../features/community/CommunityTopicPage'), 'CommunityTopicPage')
const SupportPage = lazyOf(() => import('../features/support/SupportPage'), 'SupportPage')
const CampaignsPage = lazyOf(() => import('../features/operations/CampaignsPage'), 'CampaignsPage')
const OperationsPage = lazyOf(() => import('../features/operations/OperationsPage'), 'OperationsPage')
const NotifyPage = lazyOf(() => import('../features/operations/NotifyPage'), 'NotifyPage')
const LotteryPage = lazyOf(() => import('../features/growth/LotteryPage'), 'LotteryPage')
const DataBoardPage = lazyOf(() => import('../features/dashboard/DataBoardPage'), 'DataBoardPage')
const DataScreenPage = lazyOf(() => import('../features/dashboard/DataScreenPage'), 'DataScreenPage')
const SettingsPage = lazyOf(() => import('../features/settings/SettingsPage'), 'SettingsPage')
const RolesPage = lazyOf(() => import('../features/security/RolesPage'), 'RolesPage')
const CampusManagementPage = lazyOf(() => import('../features/campuses/CampusManagementPage'), 'CampusManagementPage')
const CampusBackfillReportsPage = lazyOf(() => import('../features/campuses/CampusBackfillReportsPage'), 'CampusBackfillReportsPage')
const RegionAgentsPage = lazyOf(() => import('../features/campuses/RegionAgentsPage'), 'RegionAgentsPage')
const AuditLogsPage = lazyOf(() => import('../features/security/AuditLogsPage'), 'AuditLogsPage')
const IdentityReviewPage = lazyOf(() => import('../features/identity/IdentityReviewPage'), 'IdentityReviewPage')
const PrivacyPage = lazyOf(() => import('../features/privacy/PrivacyPage'), 'PrivacyPage')
const ReadinessPage = lazyOf(() => import('../features/readiness/ReadinessPage'), 'ReadinessPage')
const PushTeamsPage = lazyOf(() => import('../features/push/PushTeamsPage'), 'PushTeamsPage')
const PushAdminsPage = lazyOf(() => import('../features/push/PushAdminsPage'), 'PushAdminsPage')
const PushMembersPage = lazyOf(() => import('../features/push/PushMembersPage'), 'PushMembersPage')
const PushRulesPage = lazyOf(() => import('../features/push/PushRulesPage'), 'PushRulesPage')
const PushTasksPage = lazyOf(() => import('../features/push/PushTasksPage'), 'PushTasksPage')
const PushReviewsPage = lazyOf(() => import('../features/push/PushReviewsPage'), 'PushReviewsPage')
const PushSettlementsPage = lazyOf(() => import('../features/push/PushSettlementsPage'), 'PushSettlementsPage')
const MaterialAuditPage = lazyOf(() => import('../features/material/MaterialAuditPage'), 'MaterialAuditPage')
const MaterialCategoryPage = lazyOf(() => import('../features/material/MaterialCategoryPage'), 'MaterialCategoryPage')
const MaterialRequestPage = lazyOf(() => import('../features/material/MaterialRequestPage'), 'MaterialRequestPage')
const LiveCodePage = lazyOf(() => import('../features/live-code/LiveCodePage'), 'LiveCodePage')
const CourseManagementPage = lazyOf(() => import('../features/course/CourseManagementPage'), 'CourseManagementPage')
const CoursePackagePage = lazyOf(() => import('../features/course/CoursePackagePage'), 'CoursePackagePage')
const CourseReviewPage = lazyOf(() => import('../features/course/CourseReviewPage'), 'CourseReviewPage')
const CourseCategoryPage = lazyOf(() => import('../features/course/CourseCategoryPage'), 'CourseCategoryPage')
const CourseApplicationPage = lazyOf(() => import('../features/course/CourseApplicationPage'), 'CourseApplicationPage')
const TalentApplicationPage = lazyOf(() => import('../features/talent/TalentApplicationPage'), 'TalentApplicationPage')
const TalentTaskAuditPage = lazyOf(() => import('../features/talent/TalentTaskAuditPage'), 'TalentTaskAuditPage')
const TalentLibraryPage = lazyOf(() => import('../features/talent/TalentLibraryPage'), 'TalentLibraryPage')
const TalentProfileChangePage = lazyOf(() => import('../features/talent/TalentProfileChangePage'), 'TalentProfileChangePage')
const TalentBusinessPage = lazyOf(() => import('../features/talent/TalentBusinessPage'), 'TalentBusinessPage')
const TalentSettlementPage = lazyOf(() => import('../features/talent/TalentSettlementPage'), 'TalentSettlementPage')
const TalentLevelPage = lazyOf(() => import('../features/talent/TalentLevelPage'), 'TalentLevelPage')
const TalentTaskCategoryPage = lazyOf(() => import('../features/talent/TalentTaskCategoryPage'), 'TalentTaskCategoryPage')
const TalentPlatformPage = lazyOf(() => import('../features/talent/TalentPlatformPage'), 'TalentPlatformPage')
const TalentTypePage = lazyOf(() => import('../features/talent/TalentTypePage'), 'TalentTypePage')
const PosterTemplatePage = lazyOf(() => import('../features/settings/PosterTemplatePage'), 'PosterTemplatePage')
const CampusCalendarPage = lazyOf(() => import('../features/calendar/CampusCalendarPage'), 'CampusCalendarPage')
const CarpoolManagementPage = lazyOf(() => import('../features/carpool/CarpoolManagementPage'), 'CarpoolManagementPage')
const RiderReviewPage = lazyOf(() => import('../features/rider/RiderReviewPage'), 'RiderReviewPage')
const DecorationPage = lazyOf(() => import('../features/decoration/DecorationPage'), 'DecorationPage')
const CampusDecorationPage = lazyOf(() => import('../features/decoration/CampusDecorationPage'), 'CampusDecorationPage')
const RobotPage = lazyOf(() => import('../features/robot/RobotPage'), 'RobotPage')
const ExpressPickupPage = lazyOf(() => import('../features/express-pickup/ExpressPickupPage'), 'ExpressPickupPage')
const YunlabaDeliveryPage = lazyOf(() => import('../features/yunlaba/YunlabaDeliveryPage'), 'YunlabaDeliveryPage')
const StoresPage = lazyOf(() => import('../features/stores/StoresPage'), 'StoresPage')
const StoreConsolePage = lazyOf(() => import('../features/store-console/StoreConsolePage'), 'StoreConsolePage')
const StoreManagerWorkspace = lazyOf(() => import('../features/manager/StoreManagerWorkspace'), 'StoreManagerWorkspace')
const StoreOrdersPage = lazyOf(() => import('../features/stores/StoreOrdersPage'), 'StoreOrdersPage')
const StoreAnalyticsPage = lazyOf(() => import('../features/stores/StoreAnalyticsPage'), 'StoreAnalyticsPage')
const CloudProductsPage = lazyOf(() => import('../features/cloud-products/CloudProductsPage'), 'CloudProductsPage')
const ChainBrandsPage = lazyOf(() => import('../features/chain-brands/ChainBrandsPage'), 'ChainBrandsPage')
const CateringCompaniesPage = lazyOf(() => import('../features/catering-companies/CateringCompaniesPage'), 'CateringCompaniesPage')
const PostManagePage = lazyOf(() => import('../features/content-audit/PostManagePage'), 'PostManagePage')
const CommentManagePage = lazyOf(() => import('../features/content-audit/CommentManagePage'), 'CommentManagePage')
const AuditConfigPage = lazyOf(() => import('../features/content-audit/AuditConfigPage'), 'AuditConfigPage')
const AuditRecordPage = lazyOf(() => import('../features/content-audit/AuditRecordPage'), 'AuditRecordPage')
const CampusAgentBindingsPage = lazyOf(() => import('../features/campus-agent/CampusAgentBindingsPage'), 'CampusAgentBindingsPage')
const CampusAddressesPage = lazyOf(() => import('../features/campus-addresses/CampusAddressesPage'), 'CampusAddressesPage')
const PaymentCenterPage = lazyOf(() => import('../features/settings/PaymentCenterPage'), 'PaymentCenterPage')
const SaobeiSplitsPage = lazyOf(() => import('../features/finance/SaobeiSplitsPage'), 'SaobeiSplitsPage')
const CpsOverviewPage = lazyOf(() => import('../features/cps/CpsPages'), 'CpsOverviewPage')
const CpsSettingsPage = lazyOf(() => import('../features/cps/CpsPages'), 'CpsSettingsPage')
const CpsPromotionsPage = lazyOf(() => import('../features/cps/CpsPages'), 'CpsPromotionsPage')
const CpsOrdersPage = lazyOf(() => import('../features/cps/CpsPages'), 'CpsOrdersPage')
const CpsSettlementsPage = lazyOf(() => import('../features/cps/CpsPages'), 'CpsSettlementsPage')
const CpsProxyPage = lazyOf(() => import('../features/cps/CpsPages'), 'CpsProxyPage')
const CpsCallbacksPage = lazyOf(() => import('../features/cps/CpsPages'), 'CpsCallbacksPage')
const AiLabTasksPage = lazyOf(() => import('../features/ai-lab/AiLabPages'), 'AiLabTasksPage')
const AiLabTemplatesPage = lazyOf(() => import('../features/ai-lab/AiLabPages'), 'AiLabTemplatesPage')
const AiLabQuotasPage = lazyOf(() => import('../features/ai-lab/AiLabPages'), 'AiLabQuotasPage')
const AiLabReviewsPage = lazyOf(() => import('../features/ai-lab/AiLabPages'), 'AiLabReviewsPage')
const AiLabCreditsPage = lazyOf(() => import('../features/ai-lab/AiLabPages'), 'AiLabCreditsPage')
const ShortDramaPage = lazyOf(() => import('../features/short-drama/ShortDramaPage'), 'ShortDramaPage')
const ReviewCenterPage = lazyOf(() => import('../features/review-center/ReviewCenterPage'), 'ReviewCenterPage')
const DistributionCenterPage = lazyOf(() => import('../features/distribution/DistributionCenterPage'), 'DistributionCenterPage')
const CpsCenterPage = lazyOf(() => import('../features/cps/CpsCenterPage'), 'CpsCenterPage')

export const ADMIN_GROUPS: AdminGroupDef[] = [
  { key: 'manager', label: '店长工作台', icon: <ShopOutlined />, accent: '#22c55e', pages: [
    { path: '/manager', title: '店长工作台', navCode: 'manager', description: '店长/店主在电脑上处理订单、商品库存、门店资料、评价、活动与结算。', icon: <ShopOutlined />, element: StoreManagerWorkspace },
  ] },
  { key: 'workbench', label: '工作台', icon: <DashboardOutlined />, accent: '#22c55e', pages: [
    { path: '/workbench', title: '工作台', navCode: 'workbench', description: '按权限汇总审核待办，并展示运营关键指标。', icon: <DashboardOutlined />, element: DashboardPage },
    { path: '/apps', title: '应用中心', navCode: 'workbench', description: '全部模块与功能入口的集中导航。', icon: <AppstoreOutlined />, element: AppCenterPage },
    { path: '/favorites', title: '我的收藏', navCode: 'workbench', description: '集中查看已收藏的功能页，一键打开或取消收藏。', icon: <StarOutlined />, element: FavoritesPage, hidden: true },
  ] },
  { key: 'users', label: '用户中心', icon: <TeamOutlined />, accent: '#3b82f6', pages: [
    { path: '/users', title: '用户管理', navCode: 'users', description: '查询用户资料、校区归属与账号状态。', icon: <TeamOutlined />, element: UsersPage },
    { path: '/users/identity-review', title: '实名审核', navCode: 'identity_review', description: '审核学生实名认证材料。', icon: <IdcardOutlined />, element: IdentityReviewPage },
  ] },
  { key: 'tasks', label: '任务中心', icon: <ProfileOutlined />, accent: '#16a34a', pages: [
    { path: '/reviews', title: '审核中心', navCode: 'workbench', description: '聚合任务、内容、认证、达人等全部审核队列，一页处理。', icon: <AuditOutlined />, element: ReviewCenterPage },
    { path: '/tasks/audit', title: '任务审核', navCode: 'tasks', description: '审核新发布任务的合规性与内容。', icon: <AuditOutlined />, element: TaskAuditPage },
    { path: '/tasks/publish-approvals', title: '任务发布审核', navCode: 'task_publish_approvals', description: '财务复核高风险任务发布申请，批准后方可发布。', icon: <AuditOutlined />, element: TaskPublishApprovalPage },
    { path: '/tasks/talent-publishers', title: '达人发布人审核', navCode: 'talent_publisher_applications', description: '审核用户提交的达人任务付费发布人申请。', icon: <IdcardOutlined />, element: TalentPublisherApplicationPage },
    { path: '/tasks/list', title: '任务管理', navCode: 'tasks', description: '查询、下架与维护平台任务。', icon: <UnorderedListOutlined />, element: TaskManagementPage },
    { path: '/tasks/templates', title: '任务模板中心', navCode: 'task_templates', description: '维护可复用的任务发布模板。', icon: <SnippetsOutlined />, element: TaskTemplateCenterPage },
    { path: '/tasks/publish-options', title: '任务发布配置', navCode: 'task_publish_options', description: '维护任务类型与任务标签，控制小程序发布表单的可选配置。', icon: <SettingOutlined />, element: TaskPublishOptionPage },
    { path: '/exam', title: '培训考核', navCode: 'exam', description: '导入试题、组卷并配置任务分类的学习与考试规则。', icon: <ReadOutlined />, element: ExamManagementPage },
  ] },
  { key: 'mall', label: '商城中心', icon: <ShopOutlined />, accent: '#f59e0b', pages: [
    { path: '/mall/products', title: '商品管理', navCode: 'mall', description: '商品上下架、价格与 SKU 维护。', icon: <ShoppingOutlined />, element: ProductsPage },
    { path: '/distribution-center', title: '分销管理', navCode: 'distribution', description: '佣金明细、申请审核、分销员、级别与设置统一入口。', icon: <PercentageOutlined />, element: DistributionCenterPage },
    { path: '/mall/products/editor', title: '商品资料编辑', navCode: 'mall', description: '维护平台商品资料、图文详情、SKU 价格与履约规则。', icon: <ShoppingOutlined />, element: ProductEditorPage, hidden: true },
    { path: '/mall/distribution', title: '商品分销', navCode: 'distribution', description: '查询二级佣金、钱包入账与退款冲回明细。', icon: <PercentageOutlined />, element: DistributionCommissionsPage },
    { path: '/mall/distribution/applications', title: '分销申请审核', navCode: 'distribution_applications', description: '审核用户的分销员申请并绑定上级。', icon: <IdcardOutlined />, element: DistributionApplicationsPage },
    { path: '/mall/distribution/members', title: '分销员管理', navCode: 'distribution_members', description: '管理分销员状态、级别与上下级关系。', icon: <UsergroupAddOutlined />, element: DistributionMembersPage },
    { path: '/mall/distribution/levels', title: '分销级别', navCode: 'distribution_levels', description: '维护分销等级系数与升级门槛。', icon: <TrophyOutlined />, element: DistributionLevelsPage },
    { path: '/mall/distribution/settings', title: '分销设置', navCode: 'distribution_settings', description: '配置分销总开关、默认佣金比例与有效期。', icon: <SettingOutlined />, element: DistributionSettingsPage },
    { path: '/mall/second-hand', title: '闲置审核', navCode: 'second_hand', description: '审核校园闲置物品发布内容。', icon: <TagOutlined />, element: SecondHandAuditPage },
    { path: '/mall/categories', title: '商品分类', navCode: 'mall', description: '维护商城分类层级与排序。', icon: <AppstoreOutlined />, element: CategoriesPage },
    { path: '/mall/inventory', title: '库存管理', navCode: 'mall', description: '查看库存数量与变动记录。', icon: <DatabaseOutlined />, element: InventoryPage },
    { path: '/mall/card-keys', title: '卡密池管理', navCode: 'mall', permission: 'card_key.view', description: '管理卡密库存、批量导入、批次撤回与解密审计。', icon: <SafetyCertificateOutlined />, element: CardKeysPage },
    { path: '/mall/coupons', title: '优惠券', navCode: 'mall', description: '创建与发放商城优惠券。', icon: <GiftOutlined />, element: CouponsPage },
  ] },
  { key: 'orders', label: '订单与售后', icon: <ShoppingCartOutlined />, accent: '#6366f1', pages: [
    { path: '/orders', title: '订单管理', navCode: 'orders', description: '查询订单、处理发货与异常订单。', icon: <ShoppingCartOutlined />, element: OrdersPage },
    { path: '/after-sales', title: '售后管理', navCode: 'orders', description: '处理退款、换货与售后工单。', icon: <CustomerServiceOutlined />, element: AfterSalesPage },
    { path: '/support/tickets', title: '工单客服', navCode: 'support', permission: 'after_sale.review|privacy.manage', description: '处理用户咨询与售后工单。', icon: <CustomerServiceOutlined />, element: SupportPage },
  ] },
  { key: 'finance', label: '资产与财务', icon: <WalletOutlined />, accent: '#14b8a6', pages: [
    { path: '/finance/withdrawals', title: '资产与提现复核', navCode: 'finance', description: '复核提现申请并登记打款结果。', icon: <WalletOutlined />, element: AssetManagementPage },
    { path: '/finance/points', title: '积分管理', navCode: 'finance', description: '查看积分流水与人工调整积分。', icon: <TrophyOutlined />, element: PointsPage },
    { path: '/finance/saobei-splits', title: '扫呗分账', navCode: 'finance', description: '查看 CBK 分账计划、冻结与结算状态，维护收款账户。', icon: <WalletOutlined />, element: SaobeiSplitsPage },
  ] },
  { key: 'community', label: '社区内容', icon: <MessageOutlined />, accent: '#ec4899', pages: [
    { path: '/community', title: '社区运营', navCode: 'community', description: '社区分类、话题与举报处理。', icon: <MessageOutlined />, element: CommunityManagementPage },
    { path: '/community/topics', title: '今日话题', navCode: 'community', description: '维护首页「今日话题」横幅使用的话题内容。', icon: <FireOutlined />, element: CommunityTopicPage },
    { path: '/content-audit/posts', title: '帖子管理', navCode: 'community', description: '管理社区帖子与审核状态。', icon: <FileTextOutlined />, element: PostManagePage },
    { path: '/content-audit/comments', title: '评论管理', navCode: 'community', description: '处理评论审核与违规内容。', icon: <CommentOutlined />, element: CommentManagePage },
    { path: '/content-audit/records', title: '审核记录', navCode: 'community', description: '查询机器审核与人工复核记录。', icon: <HistoryOutlined />, element: AuditRecordPage },
    { path: '/community/promotion', title: '社区推广', navCode: 'community', description: '配置帖子置顶与社区广告套餐，审核置顶申请与广告投放。', icon: <RocketOutlined />, element: CommunityPromotionPage },
    { path: '/community/circles', title: '校园圈子', navCode: 'community', description: '维护校园圈子的分类、校区归属与成员规模。', icon: <UsergroupAddOutlined />, element: CircleManagementPage },
    { path: '/community/circle-logs', title: '圈子操作日志', navCode: 'community', description: '查询圈主与管理员对圈子动态的置顶、精华、排序及圈主变更记录。', icon: <HistoryOutlined />, element: CircleModerationLogsPage },
  ] },
  { key: 'library', label: '资料与课程', icon: <ReadOutlined />, accent: '#8b5cf6', pages: [
    { path: '/material/audit', title: '资料审核', navCode: 'material', description: '审核用户上传的学习资料。', icon: <ReadOutlined />, element: MaterialAuditPage },
    { path: '/material/categories', title: '资料分类', navCode: 'material', description: '维护资料库分类与展示顺序。', icon: <FolderOpenOutlined />, element: MaterialCategoryPage },
    { path: '/material/requests', title: '求资料与举报', navCode: 'material', description: '处理资料求助与违规举报。', icon: <FileSearchOutlined />, element: MaterialRequestPage },
    { path: '/course/list', title: '课程管理', navCode: 'course', description: '查询课程、查看大纲与上下架课程。', icon: <UnorderedListOutlined />, element: CourseManagementPage },
    { path: '/course/packages', title: '课程包管理', navCode: 'course', description: '组合多门课程打包售卖，配置定价与准入条件。', icon: <AppstoreOutlined />, element: CoursePackagePage },
    { path: '/course/review', title: '课程审核', navCode: 'course', description: '审核导师提交的课程内容与大纲。', icon: <AuditOutlined />, element: CourseReviewPage },
    { path: '/course/categories', title: '课程分类', navCode: 'course', description: '维护课程分类与展示排序。', icon: <FolderOpenOutlined />, element: CourseCategoryPage },
    { path: '/course/applications', title: '认证审核', navCode: 'course', description: '审核导师与班主任认证申请。', icon: <IdcardOutlined />, element: CourseApplicationPage },
  ] },
  { key: 'talent', label: '达人合作', icon: <UsergroupAddOutlined />, accent: '#a855f7', pages: [
    { path: '/talent/applications', title: '达人入驻审核', navCode: 'talent_applications', description: '审核达人入驻申请，查看平台账号与资质材料。', icon: <IdcardOutlined />, element: TalentApplicationPage },
    { path: '/talent/task-audit', title: '达人任务审核', navCode: 'talent_task_audit', description: '独立审核达人专属任务的提交内容，与普通任务审核队列分开。', icon: <AuditOutlined />, element: TalentTaskAuditPage },
    { path: '/talent/library', title: '达人库', navCode: 'talent_library', description: '查询达人资料、平台账号与粉丝数据，管理达人状态。', icon: <TeamOutlined />, element: TalentLibraryPage },
    { path: '/talent/levels', title: '等级规则', navCode: 'talent_levels', description: '维护达人成长等级门槛、权益与启停状态。', icon: <TrophyOutlined />, element: TalentLevelPage },
    { path: '/talent/platforms', title: '平台分类', navCode: 'talent_platforms', description: '维护达人主营平台字典，供入驻申请、账号绑定与达人库筛选使用。', icon: <AppstoreOutlined />, element: TalentPlatformPage },
    { path: '/talent/types', title: '达人类型', navCode: 'talent_types', description: '维护达人类型字典，供入驻申请必填项、达人库筛选与任务发布使用。', icon: <ProfileOutlined />, element: TalentTypePage },
    { path: '/talent/task-categories', title: '任务类目', navCode: 'talent_task_categories', description: '维护达人专属任务类目，供发布方选择与任务大厅筛选。', icon: <TagOutlined />, element: TalentTaskCategoryPage },
    { path: '/talent/profile-changes', title: '资料变更复核', navCode: 'talent_profile_changes', description: '复核达人昵称、性别、联系方式等关键资料变更，通过后写入主档。', icon: <AuditOutlined />, element: TalentProfileChangePage },
    { path: '/talent/business', title: '商务合作', navCode: 'talent_business', description: '维护达人的商务合作记录、阶段与结算条件。', icon: <FileDoneOutlined />, element: TalentBusinessPage },
    { path: '/talent/settlements', title: '达人结算', navCode: 'talent_settlements', description: '创建结算单、复核并入账到达人钱包。', icon: <AccountBookOutlined />, element: TalentSettlementPage },
  ] },
  { key: 'operations', label: '运营与消息', icon: <NotificationOutlined />, accent: '#f97316', pages: [
    { path: '/operations/campaigns', title: '活动运营', navCode: 'operations', description: '配置平台活动与推广位。', icon: <FireOutlined />, element: CampaignsPage },
    { path: '/operations/lottery', title: '幸运大转盘', navCode: 'operations', description: '配置抽奖奖项、活动参数与中奖记录发货。', icon: <GiftOutlined />, element: LotteryPage },
    { path: '/operations/release-control', title: '功能灰度发布', navCode: 'operations', description: '按端与校区控制模块开关。', icon: <ExperimentOutlined />, element: OperationsPage },
    { path: '/operations/data-board', title: '数据看板', navCode: 'data_board', description: '业务核心数据的汇总视图。', icon: <BarChartOutlined />, element: DataBoardPage },
    { path: '/operations/data-screen', title: '数字大屏', navCode: 'data_screen', description: '实时运营数据大屏，覆盖达人、任务、浏览与内容互动。', icon: <FundProjectionScreenOutlined />, element: DataScreenPage },
    { path: '/operations/notify', title: '消息通知', navCode: 'operations', description: '发送站内与订阅消息通知。', icon: <NotificationOutlined />, element: NotifyPage },
    { path: '/operations/carpool', title: '校园拼车', navCode: 'operations', description: '查看拼车行程、座位与报名情况，关闭异常行程。', icon: <CarOutlined />, element: CarpoolManagementPage },
    { path: '/operations/live-codes', title: '活码管理', navCode: 'live_code', description: '自定义活码标题与目标二维码，扫码展示上传的二维码。', icon: <QrcodeOutlined />, element: LiveCodePage },
    { path: '/robot', title: 'XP 机器人', navCode: 'robot', description: '配置机器人转发与校区开放范围。', icon: <RobotOutlined />, element: RobotPage },
  ] },
  { key: 'push', label: '地推运营', icon: <RocketOutlined />, accent: '#ef4444', pages: [
    { path: '/push/teams', title: '团队管理', navCode: 'push', description: '管理地推团队与负责校区。', icon: <RocketOutlined />, element: PushTeamsPage, permission: 'push.view' },
    { path: '/push/admins', title: '地推运营账号', navCode: 'push', description: '为权限范围内的学校创建与维护地推运营账号。', icon: <UsergroupAddOutlined />, element: PushAdminsPage, permission: 'push.admin_manage' },
    { path: '/push/members', title: '成员与等级', navCode: 'push', description: '维护团队成员与等级晋升。', icon: <UsergroupAddOutlined />, element: PushMembersPage, permission: 'push.view' },
    { path: '/push/rules', title: '等级佣金规则', navCode: 'push', description: '配置等级佣金与阶梯奖励。', icon: <PercentageOutlined />, element: PushRulesPage, permission: 'push.rule_manage' },
    { path: '/push/tasks', title: '推广任务配置', navCode: 'push', description: '配置推广任务与考核指标。', icon: <NodeIndexOutlined />, element: PushTasksPage, permission: 'push.task_manage' },
    { path: '/push/reviews', title: '申请与交单审核', navCode: 'push', description: '审核入团申请与推广交单。', icon: <FileDoneOutlined />, element: PushReviewsPage, permission: 'push.view' },
    { path: '/push/settlements', title: '结算批次', navCode: 'push', description: '生成与核对佣金结算批次。', icon: <AccountBookOutlined />, element: PushSettlementsPage, permission: 'push.settle' },
  ] },
  { key: 'channel', label: '渠道与门店', icon: <ShopOutlined />, accent: '#06b6d4', pages: [
    { path: '/dealer/procurement', title: '经销商进货', navCode: 'dealer_procurement', description: '按省、市、区县经销商折扣向平台采购经销商商品。', icon: <ShoppingCartOutlined />, element: DealerProcurementPage },
    { path: '/dealer/orders', title: '经销商订单', navCode: 'dealer_orders', description: '查询经销商进货单、确认线下收款并补打发货小票。', icon: <FileDoneOutlined />, element: DealerOrdersPage },
    { path: '/dealer/shipping', title: '经销商发货', navCode: 'dealer_shipping', description: '为已付款的经销商进货单录入物流并标记发货。', icon: <CarOutlined />, element: DealerShippingPage },
    { path: '/dealer/printers', title: '经销商小票机', navCode: 'dealer_printers', description: '配置平台仓库经销商发货小票机与打印记录。', icon: <PrinterOutlined />, element: DealerPrintersPage },
    { path: '/security/region-agents', title: '省市区经销商', navCode: 'region_agents', description: '创建省市区经销商、分配负责区域并配置进货折扣。', icon: <EnvironmentOutlined />, element: RegionAgentsPage },
    { path: '/stores', title: '门店管理', navCode: 'stores', description: '维护合作门店资料与营业状态。', icon: <ShopOutlined />, element: StoresPage },
    { path: '/stores/analytics', title: '营业统计', navCode: 'store_analytics', description: '按校区查看门店营业额、订单、配送、会员与排行榜。', icon: <BarChartOutlined />, element: StoreAnalyticsPage },
    { path: '/store-console', title: '门店管理控制台', navCode: 'stores', description: '单店商品、库存、订单、评价、活动与结算管理。', icon: <SettingOutlined />, element: StoreConsolePage, hidden: true },
    { path: '/stores/orders', title: '门店订单', navCode: 'stores', description: '跨门店查询订单、金额与商品明细。', icon: <FileTextOutlined />, element: StoreOrdersPage },
    { path: '/stores/cloud-products', title: '云商品库', navCode: 'cloud_products', description: '维护可被门店一键导入的商品资料模板。', icon: <DatabaseOutlined />, element: CloudProductsPage },
    { path: '/chain-brands', title: '连锁品牌', navCode: 'chain_brands', description: '管理跨校区连锁品牌，一键复制门店到新校区并汇总各校区结算。', icon: <ApartmentOutlined />, element: ChainBrandsPage },
    { path: '/catering-companies', title: '餐饮公司', navCode: 'catering_companies', description: '按校区归组餐饮档口，统一查看档口结算与财务汇总。', icon: <CoffeeOutlined />, element: CateringCompaniesPage },
    { path: '/express-pickup', title: '快递代取', navCode: 'express_pickup', description: '管理代取订单与配送状态。', icon: <CarOutlined />, element: ExpressPickupPage },
    { path: '/express-pickup/riders', title: '校园骑手认证', navCode: 'express_pickup', description: '审核学生骑手申请，核验证件与接单资格。', icon: <IdcardOutlined />, element: RiderReviewPage },
    { path: '/yunlaba/deliveries', title: '云喇叭配送', navCode: 'yunlaba', description: '查询店铺授权映射、配送单与推送回调记录。', icon: <CarOutlined />, element: YunlabaDeliveryPage },
  ] },
  { key: 'cps', label: 'CPS/代购', icon: <ApiOutlined />, accent: '#0ea5e9', pages: [
    { path: '/cps/center', title: 'CPS 工作台', navCode: 'cps', description: '概览、配置、推广位、订单、结算、代购与回调日志统一入口。', icon: <ApiOutlined />, element: CpsCenterPage },
    { path: '/cps', title: '运营概览', navCode: 'cps', description: 'CPS 推广与代购的核心指标、功能规划与接入状态。', icon: <ApiOutlined />, element: CpsOverviewPage },
    { path: '/cps/settings', title: '对接配置', navCode: 'cps_settings', description: '配置云瞻 app_key、签名密钥、推广位与回调地址。', icon: <SettingOutlined />, element: CpsSettingsPage },
    { path: '/cps/promotions', title: '推广位与业务', navCode: 'cps_promotions', description: '维护 CPS 推广位，查看可接入的业务平台列表。', icon: <LinkOutlined />, element: CpsPromotionsPage },
    { path: '/cps/orders', title: 'CPS 订单', navCode: 'cps_orders', description: '同步与查询 CPS 推广订单、预估佣金与结算状态。', icon: <ShoppingCartOutlined />, element: CpsOrdersPage },
    { path: '/cps/settlements', title: '佣金结算', navCode: 'cps_settlements', description: '同步结算单、核对佣金入账与退款冲回。', icon: <AccountBookOutlined />, element: CpsSettlementsPage },
    { path: '/cps/proxy', title: '代购中心', navCode: 'cps_proxy', description: '维护代购商品与代购订单，管理服务费与履约状态。', icon: <ShopOutlined />, element: CpsProxyPage },
    { path: '/cps/callbacks', title: '回调日志', navCode: 'cps_callbacks', description: '查看云瞻业务回调事件、处理结果与重试记录。', icon: <HistoryOutlined />, element: CpsCallbacksPage },
  ] },
  { key: 'campus-decoration', label: '页面装修', icon: <BgColorsOutlined />, accent: '#0ea5e9', pages: [
    { path: '/campus-decoration', title: '本校装修', navCode: 'campus_decoration', description: '装修本校首页、社区、商城与个人中心页面。', icon: <BgColorsOutlined />, element: CampusDecorationPage },
  ] },
  { key: 'ai-lab', label: 'AI 实验室', icon: <ExperimentOutlined />, accent: '#7c3aed', pages: [
    { path: '/short-drama', title: '短剧工场', navCode: 'short_drama', permission: 'short_drama.view', description: '从故事到分镜、视频、审核与成片交付，统一管理租户、额度、模型供应商和生成任务。', icon: <VideoCameraOutlined />, element: ShortDramaPage },
    { path: '/ai-lab/tasks', title: 'AI 生成任务', navCode: 'ai_lab_tasks', description: '查看文案、图片、视频生成任务、上游状态、成本与失败原因，支持重试与取消。', icon: <ExperimentOutlined />, element: AiLabTasksPage },
    { path: '/ai-lab/templates', title: '模板与提示词', navCode: 'ai_lab_templates', description: '维护各能力的提示词模板、变量、尺寸与状态，保存即递增版本。', icon: <SnippetsOutlined />, element: AiLabTemplatesPage },
    { path: '/ai-lab/quotas', title: '额度与成本', navCode: 'ai_lab_quotas', description: '按用户/门店调整月度额度与加赠，查看今日、本月成本与流水。', icon: <WalletOutlined />, element: AiLabQuotasPage },
    { path: '/ai-lab/reviews', title: '内容审核', navCode: 'ai_lab_reviews', description: '审核 AI 生成的文案、图片与视频，通过后才可对外使用。', icon: <AuditOutlined />, element: AiLabReviewsPage },
    { path: '/ai-lab/credits', title: 'AI 创作点', navCode: 'ai_lab_credits', description: '购买创作点套餐、确认代理收款、分配门店与查看账户流水。', icon: <WalletOutlined />, element: AiLabCreditsPage },
  ] },
  { key: 'config', label: '配置中心', icon: <SettingOutlined />, accent: '#64748b', pages: [
    { path: '/config', title: '配置中心', navCode: 'settings', description: '平台参数、支付与三方服务配置。', icon: <SettingOutlined />, element: SettingsPage },
    { path: '/config/payment', title: '支付中心', navCode: 'settings', description: '统一配置支付场景、收银台、微信与扫呗支付及分账比例。', icon: <WalletOutlined />, element: PaymentCenterPage },
    { path: '/decoration', title: '装修中心', navCode: 'settings', description: '配置小程序首页与频道装修。', icon: <BgColorsOutlined />, element: DecorationPage },
    { path: '/config/poster-templates', title: '海报模板管理', navCode: 'poster_templates', description: '维护分享海报模板与文案。', icon: <PictureOutlined />, element: PosterTemplatePage },
    { path: '/config/campus-calendar', title: '校历管理', navCode: 'settings', description: '维护学期周次、假期、考试与校园活动日历。', icon: <CalendarOutlined />, element: CampusCalendarPage },
    { path: '/content-audit/config', title: '审核配置', navCode: 'settings', description: '配置内容安全服务与审核策略。', icon: <SafetyCertificateOutlined />, element: AuditConfigPage },
    { path: '/config/privacy', title: '隐私与合规', navCode: 'privacy', description: '维护协议文本与隐私合规配置。', icon: <FileProtectOutlined />, element: PrivacyPage },
    { path: '/config/readiness', title: '上线检查', navCode: 'readiness', description: '上线前的配置与依赖自检清单。', icon: <CheckCircleOutlined />, element: ReadinessPage },
  ] },
  { key: 'security', label: '权限与审计', icon: <SafetyCertificateOutlined />, accent: '#475569', pages: [
    { path: '/security/roles', title: '角色权限', navCode: 'security_roles', description: '配置角色、功能权限、全局/本校范围与管理员账号。', icon: <LockOutlined />, element: RolesPage },
    { path: '/security/campuses', title: '学校与校园代理', navCode: 'campuses', description: '维护学校信息与单校校园代理归属。', icon: <BankOutlined />, element: CampusManagementPage },
    { path: '/security/campus-backfill', title: '校区归属回填', navCode: 'campuses', description: '查看强隔离存量数据回填报告、校验结果与回滚映射。', icon: <CloudSyncOutlined />, element: CampusBackfillReportsPage },
    { path: '/security/campus-addresses', title: '特定地址与费用', navCode: 'campus_addresses', description: '按校区维护楼栋、点位、配送费与跑腿费。', icon: <EnvironmentOutlined />, element: CampusAddressesPage },
    { path: '/security/campus-agent-bindings', title: '校园代理绑定', navCode: 'campus_agent_bindings', description: '管理校园代理微信 openid 绑定与交流板帖子。', icon: <TeamOutlined />, element: CampusAgentBindingsPage },
    { path: '/security/logs', title: '操作日志', navCode: 'security', description: '查询后台敏感操作的审计记录。', icon: <AuditOutlined />, element: AuditLogsPage },
  ] },
]

export interface SidebarSectionDef {
  key: string
  label: string
  icon: ReactNode
  accent: string
  /** 常驻侧栏的页面路径；未列出的页面仍可通过应用中心与收藏进入 */
  paths: string[]
}

/** 侧栏精简后的 8 个业务域（店长工作台单独一段，仅店长可见） */
export const SIDEBAR_SECTIONS: SidebarSectionDef[] = [
  { key: 'overview', label: '概览', icon: <DashboardOutlined />, accent: '#22c55e', paths: ['/workbench', '/apps', '/reviews'] },
  { key: 'trade', label: '交易', icon: <ShoppingCartOutlined />, accent: '#6366f1', paths: ['/orders', '/after-sales', '/support/tickets'] },
  { key: 'content', label: '内容与审核', icon: <AuditOutlined />, accent: '#16a34a', paths: ['/tasks/list', '/tasks/templates', '/community', '/course/list', '/short-drama'] },
  { key: 'goods', label: '商品与营销', icon: <ShoppingOutlined />, accent: '#f59e0b', paths: ['/mall/products', '/mall/categories', '/mall/coupons', '/mall/inventory', '/mall/card-keys', '/distribution-center', '/cps/center', '/operations/campaigns'] },
  { key: 'talent', label: '达人', icon: <UsergroupAddOutlined />, accent: '#a855f7', paths: ['/talent/library', '/talent/levels', '/talent/business', '/talent/settlements'] },
  { key: 'channel', label: '渠道与门店', icon: <ShopOutlined />, accent: '#06b6d4', paths: ['/stores', '/stores/analytics', '/chain-brands', '/express-pickup', '/push/teams'] },
  { key: 'finance', label: '财务', icon: <WalletOutlined />, accent: '#14b8a6', paths: ['/finance/withdrawals', '/finance/saobei-splits', '/cps/settlements', '/push/settlements'] },
  { key: 'system', label: '系统', icon: <SettingOutlined />, accent: '#64748b', paths: ['/config', '/config/payment', '/operations/release-control', '/decoration', '/security/roles', '/security/logs', '/robot'] },
  { key: 'manager', label: '店长工作台', icon: <ShopOutlined />, accent: '#22c55e', paths: ['/manager'] },
]

/** 把可见页面按精简后的业务域重新编排，供左侧导航使用 */
export function sidebarGroups(groups: AdminGroupDef[]): AdminGroupDef[] {
  const byPath = new Map(groups.flatMap((group) => group.pages.map((page) => [page.path, page] as const)))
  return SIDEBAR_SECTIONS
    .map((section) => ({
      key: section.key,
      label: section.label,
      icon: section.icon,
      accent: section.accent,
      pages: section.paths
        .map((path) => byPath.get(path))
        .filter((page): page is AdminPageDef => Boolean(page)),
    }))
    .filter((group) => group.pages.length > 0)
}

export function visibleGroups(navigation: NavigationItem[], permissions: string[] = []): AdminGroupDef[] {
  const codes = new Set(navigation.map((n) => n.code))
  return ADMIN_GROUPS
    .map((g) => ({
      ...g,
      pages: g.pages.filter((p) => codes.has(p.navCode) && hasRoutePermission(p.permission, permissions)),
    }))
    .filter((g) => g.pages.length > 0)
}

/** 路由权限码支持用「|」书写「任一满足」的多权限，与后端 admin.permission 中间件同口径。 */
function hasRoutePermission(required: string | undefined, permissions: string[]): boolean {
  if (!required) return true
  return required.split('|').some((code) => permissions.includes(code.trim()))
}

export function findRoute(path: string, groups: AdminGroupDef[]): { group: AdminGroupDef; page: AdminPageDef } | null {
  const clean = path.split('?')[0]
  for (const g of groups) {
    const p = g.pages.find((pg) => pg.path === clean)
    if (p) return { group: g, page: p }
  }
  return null
}

export function useHashPath(): string {
  const read = () => window.location.hash.replace(/^#/, '') || '/workbench'
  const [path, setPath] = useState(read)
  useEffect(() => {
    const on = () => setPath(read())
    window.addEventListener('hashchange', on)
    return () => window.removeEventListener('hashchange', on)
  }, [])
  return path
}

export function navigate(path: string) {
  window.location.hash = path
}
