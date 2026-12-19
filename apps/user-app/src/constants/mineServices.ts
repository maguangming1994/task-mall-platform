import type { ModuleCode } from '@/platform/modules'

/**
 * 「我的」模块服务入口定义。
 *
 * 落地页全部取自原 account 页的真实跳转地址，禁止在此凭空编造路由；
 * 模块开关（isEnabled / isLaunched）与个性化条件集中在 MineService 上声明，
 * account（我的）与 services（全部服务）两个页面共用同一份数据。
 */

export type MineServiceTone = 'green' | 'blue' | 'orange' | 'red' | 'violet' | 'slate'

export type MineServiceNav = 'navigateTo' | 'reLaunch'

/** 额外展示条件：不满足时入口整体隐藏 */
export type MineServiceRequirement =
  | 'phone_bound'
  | 'logged_in'
  | 'not_reviewing'
  | 'campus_agent'

export interface MineService {
  /** 与后台图标配置沿用同一套 id，保持 accountAppearance 覆盖生效 */
  code: string
  label: string
  /** account 列表行右侧的副标题；为空则不展示 */
  note: string
  tone: MineServiceTone
  icon: string
  /** 真实落地页 */
  url: string
  /** 未满足主体身份时的兜底落地页（如管理员未登录先进登录页） */
  guestUrl?: string
  /** 默认 navigateTo */
  nav?: MineServiceNav
  /** 需全部开启（fail-open，未下发视为开启） */
  enabledModules?: ModuleCode[]
  /** 需全部明确上线（fail-close，未下发视为关闭） */
  launchedModules?: ModuleCode[]
  requires?: MineServiceRequirement[]
}

export interface MineServiceGroup {
  code: 'community' | 'campus' | 'growth' | 'account'
  title: string
  icon: string
  items: MineService[]
}

/** 社区互动 */
const communityGroup: MineServiceGroup = {
  code: 'community',
  title: '社区互动',
  icon: '/static/mine/group-community.svg',
  items: [
    { code: 'community-post', label: '发布帖子', note: '分享校园生活', tone: 'green', icon: '/static/icons/community-post.svg', url: '/pages/community-compose/index?category=experience', enabledModules: ['module_community_post'] },
    { code: 'community-group', label: '校园组团', note: '自习运动拼车', tone: 'orange', icon: '/static/icons/community-group.svg', url: '/pages/community-activities/index', enabledModules: ['module_community'] },
    { code: 'community-help', label: '有偿求助', note: '发布校园需求', tone: 'red', icon: '/static/icons/community-help.svg', url: '/pages/community-compose/index?category=question', enabledModules: ['module_community_post'] },
    { code: 'community-study', label: '学习交流', note: '经验与攻略', tone: 'blue', icon: '/static/icons/community-study.svg', url: '/pages/community/index?category=guide', nav: 'reLaunch', enabledModules: ['module_community'] },
    { code: 'community-showcase', label: '成果展示', note: '作品与成长', tone: 'violet', icon: '/static/icons/community-showcase.svg', url: '/pages/community/index?category=showcase', nav: 'reLaunch', enabledModules: ['module_community'] },
    { code: 'community-qa', label: '互助问答', note: '同学来解答', tone: 'slate', icon: '/static/icons/community-qa.svg', url: '/pages/community/index?category=question', nav: 'reLaunch', enabledModules: ['module_community'] },
    { code: 'chat', label: '消息聊天', note: '与同学沟通', tone: 'blue', icon: '/static/icons/service-messages.svg', url: '/pages/chat/index', enabledModules: ['module_second_hand'] },
    { code: 'notifications', label: '消息中心', note: '通知与提醒', tone: 'violet', icon: '/static/icons/service-messages.svg', url: '/pages/notifications/index' },
    { code: 'circles', label: '校园圈子', note: '找到同频同学', tone: 'violet', icon: '/static/icons/service-circle.svg', url: '/pages/circles/index', enabledModules: ['module_circle'] },
  ],
}

/** 校园生活 */
const campusGroup: MineServiceGroup = {
  code: 'campus',
  title: '校园生活',
  icon: '/static/mine/group-campus.svg',
  items: [
    { code: 'stores', label: '校园门店', note: '逛校园实体店', tone: 'blue', icon: '/static/icons/module-mall.svg', url: '/pages-store/stores', enabledModules: ['module_store'] },
    { code: 'addresses', label: '收货地址', note: '', tone: 'green', icon: '/static/icons/service-address.svg', url: '/pages/addresses/index' },
    { code: 'campus_calendar', label: '校园校历', note: '学期 · 假期 · 考试', tone: 'blue', icon: '/static/icons/service-calendar.svg', url: '/pages/campus-calendar/index', enabledModules: ['module_campus_calendar'] },
    { code: 'carpool', label: '校园拼车', note: '同路拼车出行', tone: 'blue', icon: '/static/icons/service-carpool.svg', url: '/pages/carpool/index', enabledModules: ['module_carpool'] },
    { code: 'rider', label: '骑手认证', note: '认证后接配送单', tone: 'orange', icon: '/static/icons/service-verify.svg', url: '/pages/rider-verification/index', enabledModules: ['module_rider'] },
    { code: 'material', label: '资料共享', note: '真题 · 笔记 · 网盘', tone: 'blue', icon: '/static/icons/service-material.svg', url: '/pages/material/index', launchedModules: ['module_material'] },
    { code: 'course', label: '我的课程', note: '学习中 · 已完成', tone: 'green', icon: '/static/icons/service-course.svg', url: '/pages-course/my', enabledModules: ['module_course'] },
    { code: 'exam', label: '培训考核', note: '学习 · 考试 · 接单资格', tone: 'blue', icon: '/static/icons/service-verify.svg', url: '/pages-exam/index', enabledModules: ['module_exam'] },
    { code: 'ai_lab', label: 'AI 实验室', note: '文案 · 图片 · 视频', tone: 'violet', icon: '/static/icons/module-ai-lab.svg', url: '/pages-ai-lab/index?scope=user&source=profile', launchedModules: ['module_ai_lab'], requires: ['logged_in'] },
  ],
}

/** 成长与收益 */
const growthGroup: MineServiceGroup = {
  code: 'growth',
  title: '成长与收益',
  icon: '/static/mine/group-growth.svg',
  items: [
    { code: 'my_stores', label: '我的店铺', note: '开店与门店工作台', tone: 'violet', icon: '/static/icons/module-mall-trade.svg', url: '/pages-store/index', enabledModules: ['module_store_apply'] },
    { code: 'talent', label: '达人中心', note: '入驻 · 合作 · 收益', tone: 'violet', icon: '/static/icons/service-talent.svg', url: '/pages-talent/center', enabledModules: ['module_talent'] },
    { code: 'talent_hub', label: '达人专区', note: '全部达人页面入口', tone: 'violet', icon: '/static/icons/service-talent.svg', url: '/pages-talent/hub', enabledModules: ['module_talent_hub'] },
    { code: 'talent_publisher', label: '达人任务发布', note: '申请 · 保证金账户', tone: 'violet', icon: '/static/icons/module-task-publish.svg', url: '/pages/talent-publisher/index', enabledModules: ['module_talent'] },
    { code: 'campus_agent', label: '校区代理交流板', note: '', tone: 'blue', icon: '/static/icons/service-circle.svg', url: '/pages/campus-agent/index', requires: ['campus_agent'] },
    { code: 'push_team', label: '地推中心', note: '团队 · 推广位 · 佣金', tone: 'green', icon: '/static/icons/service-push.svg', url: '/pages/push-center/index', enabledModules: ['module_referrals'] },
    { code: 'distribution', label: '分销中心', note: '', tone: 'green', icon: '/static/icons/module-referrals.svg', url: '/pages/distribution/index', launchedModules: ['module_distribution'] },
    { code: 'referrals', label: '邀请好友', note: '奖励与记录', tone: 'green', icon: '/static/icons/service-invite.svg', url: '/pages/referrals/index', enabledModules: ['module_referrals'] },
    { code: 'check_in', label: '每日签到', note: '连续签到领积分', tone: 'orange', icon: '/static/icons/service-checkin.svg', url: '/pages/check-in/index', enabledModules: ['module_checkin'] },
    { code: 'lottery', label: '幸运大转盘', note: '', tone: 'orange', icon: '/static/icons/module-lottery.svg', url: '/pages/lottery/index', launchedModules: ['module_lottery'] },
  ],
}

/** 账户服务 */
const accountGroup: MineServiceGroup = {
  code: 'account',
  title: '账户服务',
  icon: '/static/mine/group-account.svg',
  items: [
    { code: 'assets', label: '我的资产', note: '', tone: 'green', icon: '/static/icons/module-wallet.svg', url: '/pages/assets/index', enabledModules: ['module_wallet'] },
    { code: 'recharge', label: '余额充值', note: '', tone: 'orange', icon: '/static/icons/module-wallet-recharge.svg', url: '/pages/wallet-recharge/index', enabledModules: ['module_wallet_recharge'], requires: ['not_reviewing'] },
    { code: 'phone', label: '手机号', note: '', tone: 'green', icon: '/static/icons/service-security.svg', url: '/pages/phone-change/index', requires: ['phone_bound'] },
    { code: 'identity', label: '实名认证', note: '身份二要素核验', tone: 'green', icon: '/static/icons/service-verify.svg', url: '/pages/identity-verification/index', launchedModules: ['module_identity_verification'] },
    { code: 'support', label: '帮助与反馈', note: '', tone: 'blue', icon: '/static/icons/service-support.svg', url: '/pages/support/index' },
    { code: 'privacy', label: '隐私与账号', note: '', tone: 'slate', icon: '/static/icons/service-privacy.svg', url: '/pages/privacy/index' },
    { code: 'legal', label: '协议与隐私', note: '授权与版本', tone: 'slate', icon: '/static/icons/service-privacy.svg', url: '/pages/legal/index' },
    { code: 'admin_workbench', label: '审核工作台', note: '', tone: 'green', icon: '/static/icons/service-security.svg', url: '/pages/admin/review/index', guestUrl: '/pages/admin/login/index' },
    { code: 'after_sales', label: '售后服务', note: '退款与换货', tone: 'red', icon: '/static/icons/service-aftersale.svg', url: '/pages/after-sales/index', enabledModules: ['module_after_sale'] },
  ],
}

/** 「全部服务」页按此顺序渲染四组卡片 */
export const mineServiceGroups: MineServiceGroup[] = [communityGroup, campusGroup, growthGroup, accountGroup]

function buildServiceIndex(): Record<string, MineService> {
  const index: Record<string, MineService> = {}
  const push = (item: MineService) => { index[item.code] = item }
  mineServiceGroups.forEach((group) => group.items.forEach(push))
  return index
}

export const mineServiceIndex: Record<string, MineService> = buildServiceIndex()

// 先按原权限过滤，再取两行。关闭的模块由后面的可用服务补位。
export const accountQuickServiceCodes = [
  'chat', 'addresses', 'stores', 'my_stores',
  'course', 'identity', 'support', 'legal',
  'campus_calendar', 'circles', 'referrals', 'material', 'carpool', 'privacy',
]

/** 「我的」页「校园社区」卡片展示的入口顺序 */
export const accountCommunityCodes: string[] = [
  'community-post',
  'community-group',
  'community-help',
  'community-study',
  'community-showcase',
  'community-qa',
]

export interface MineServiceContext {
  isEnabled(code: ModuleCode): boolean
  isLaunched(code: ModuleCode): boolean
  /** 小程序审核期：钱包相关入口按积分呈现或隐藏 */
  reviewing: boolean
  phoneBound: boolean
  loggedIn: boolean
  campusAgent: boolean
}

/** 单个入口是否可见：模块开关 fail-open / fail-close 与个性化条件统一在此判断 */
export function isMineServiceVisible(item: MineService, context: MineServiceContext): boolean {
  if (item.enabledModules?.some((code) => !context.isEnabled(code))) return false
  if (item.launchedModules?.some((code) => !context.isLaunched(code))) return false
  return (item.requires ?? []).every((requirement) => {
    if (requirement === 'phone_bound') return context.phoneBound
    if (requirement === 'logged_in') return context.loggedIn
    if (requirement === 'not_reviewing') return !context.reviewing
    return context.campusAgent
  })
}

/** 按 code 顺序取入口定义，未知 code 直接跳过 */
export function pickMineServices(codes: string[]): MineService[] {
  const items: MineService[] = []
  codes.forEach((code) => {
    const item = mineServiceIndex[code]
    if (item) items.push(item)
  })
  return items
}

/** 取入口并按当前上下文过滤 */
export function visibleMineServices(codes: string[], context: MineServiceContext): MineService[] {
  return pickMineServices(codes).filter((item) => isMineServiceVisible(item, context))
}

/** 过滤分组内入口，用于「全部服务」页 */
export function filterMineServices(items: MineService[], context: MineServiceContext): MineService[] {
  return items.filter((item) => isMineServiceVisible(item, context))
}
