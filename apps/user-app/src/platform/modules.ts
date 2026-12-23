import type { HomeLinkType } from '@/api/home'

export type ModuleCode =
  | 'module_tasks'
  | 'module_task_publish'
  | 'module_exam'
  | 'module_mall'
  | 'module_mall_trade'
  | 'module_distribution'
  | 'module_after_sale'
  | 'module_store'
  | 'module_store_apply'
  | 'module_community'
  | 'module_community_post'
  | 'module_community_ad'
  | 'module_circle'
  | 'module_wallet'
  | 'module_wallet_recharge'
  | 'module_withdraw'
  | 'module_referrals'
  | 'module_checkin'
  | 'module_lottery'
  | 'module_meal_draw'
  | 'module_second_hand'
  | 'module_chat'
  | 'module_express_pickup'
  | 'module_rider'
  | 'module_carpool'
  | 'module_campus_calendar'
  | 'module_material'
  | 'module_material_post'
  | 'module_material_request'
  | 'module_course'
  | 'module_course_apply'
  | 'module_course_tutor'
  | 'module_membership'
  | 'module_follow'
  | 'module_identity_verification'
  | 'module_feedback'
  | 'module_talent'
  | 'module_talent_hub'
  | 'module_ai_lab'

export interface ModuleDefinition {
  code: ModuleCode
  /** 占位页文案用名，如「任务大厅」 */
  name: string
  /** 父级开关；父级关闭时本模块视为关闭 */
  parent: ModuleCode | null
  /** 占位页 SVG 图标路径 */
  icon: string
}

export const MODULE_REGISTRY: Record<ModuleCode, ModuleDefinition> = {
  module_tasks: { code: 'module_tasks', name: '任务大厅', parent: null, icon: '/static/icons/module-tasks.svg' },
  module_task_publish: { code: 'module_task_publish', name: '任务发布中心', parent: 'module_tasks', icon: '/static/icons/module-task-publish.svg' },
  module_exam: { code: 'module_exam', name: '培训考核', parent: 'module_tasks', icon: '/static/icons/service-verify.svg' },
  module_mall: { code: 'module_mall', name: '积分商城', parent: null, icon: '/static/icons/module-mall.svg' },
  module_mall_trade: { code: 'module_mall_trade', name: '商城交易', parent: 'module_mall', icon: '/static/icons/module-mall-trade.svg' },
  module_distribution: { code: 'module_distribution', name: '商品分销', parent: 'module_mall_trade', icon: '/static/icons/module-mall-trade.svg' },
  module_after_sale: { code: 'module_after_sale', name: '售后服务', parent: 'module_mall_trade', icon: '/static/icons/module-after-sale.svg' },
  module_store: { code: 'module_store', name: '校园门店', parent: null, icon: '/static/icons/module-mall.svg' },
  module_store_apply: { code: 'module_store_apply', name: '门店入驻', parent: 'module_store', icon: '/static/icons/module-mall-trade.svg' },
  module_community: { code: 'module_community', name: '校园社区', parent: null, icon: '/static/icons/module-community.svg' },
  module_community_post: { code: 'module_community_post', name: '社区发帖', parent: 'module_community', icon: '/static/icons/module-community-post.svg' },
  module_community_ad: { code: 'module_community_ad', name: '社区广告投放', parent: 'module_community', icon: '/static/icons/publish/ad.svg' },
  module_circle: { code: 'module_circle', name: '校园圈子', parent: null, icon: '/static/icons/service-messages.svg' },
  module_wallet: { code: 'module_wallet', name: '钱包资产', parent: null, icon: '/static/icons/module-wallet.svg' },
  module_wallet_recharge: { code: 'module_wallet_recharge', name: '余额充值', parent: 'module_wallet', icon: '/static/icons/module-wallet-recharge.svg' },
  module_withdraw: { code: 'module_withdraw', name: '提现', parent: 'module_wallet', icon: '/static/icons/module-withdraw.svg' },
  module_referrals: { code: 'module_referrals', name: '邀请推荐', parent: null, icon: '/static/icons/module-referrals.svg' },
  module_checkin: { code: 'module_checkin', name: '每日签到', parent: null, icon: '/static/icons/module-check-in.svg' },
  module_lottery: { code: 'module_lottery', name: '幸运大转盘', parent: null, icon: '/static/icons/module-lottery.svg' },
  module_meal_draw: { code: 'module_meal_draw', name: '霸王餐抽奖', parent: 'module_tasks', icon: '/static/icons/module-lottery.svg' },
  module_second_hand: { code: 'module_second_hand', name: '校园闲置', parent: null, icon: '/static/icons/module-mall-trade.svg' },
  module_chat: { code: 'module_chat', name: '即时聊天', parent: null, icon: '/static/icons/service-tasks.svg' },
  module_express_pickup: { code: 'module_express_pickup', name: '快递代取', parent: null, icon: '/static/icons/service-tasks.svg' },
  module_rider: { code: 'module_rider', name: '骑手认证', parent: null, icon: '/static/icons/service-verify.svg' },
  module_carpool: { code: 'module_carpool', name: '校园拼车', parent: null, icon: '/static/icons/service-tasks.svg' },
  module_campus_calendar: { code: 'module_campus_calendar', name: '校园校历', parent: null, icon: '/static/icons/service-tasks.svg' },
  module_material: { code: 'module_material', name: '资料共享', parent: null, icon: '/static/icons/service-tasks.svg' },
  module_material_post: { code: 'module_material_post', name: '投喂资料', parent: 'module_material', icon: '/static/icons/module-community-post.svg' },
  module_material_request: { code: 'module_material_request', name: '求资料', parent: 'module_material', icon: '/static/icons/service-support.svg' },
  module_course: { code: 'module_course', name: '在线课程', parent: null, icon: '/static/icons/service-tasks.svg' },
  module_course_apply: { code: 'module_course_apply', name: '导师与班主任认证', parent: 'module_course', icon: '/static/icons/service-verify.svg' },
  module_course_tutor: { code: 'module_course_tutor', name: '导师工作台', parent: 'module_course', icon: '/static/icons/service-tasks.svg' },
  module_membership: { code: 'module_membership', name: '校园 PLUS 会员', parent: null, icon: '/static/icons/module-referrals.svg' },
  module_follow: { code: 'module_follow', name: '关注作者', parent: 'module_community', icon: '/static/icons/module-community.svg' },
  module_identity_verification: { code: 'module_identity_verification', name: '实名认证', parent: null, icon: '/static/icons/service-verify.svg' },
  module_feedback: { code: 'module_feedback', name: '意见反馈', parent: null, icon: '/static/icons/service-support.svg' },
  module_talent: { code: 'module_talent', name: '达人中心', parent: null, icon: '/static/icons/service-verify.svg' },
  module_talent_hub: { code: 'module_talent_hub', name: '达人专区', parent: 'module_talent', icon: '/static/icons/service-verify.svg' },
  module_ai_lab: { code: 'module_ai_lab', name: 'AI 实验室', parent: null, icon: '/static/icons/module-ai-lab.svg' },
}

export const MODULE_CODES = Object.keys(MODULE_REGISTRY) as ModuleCode[]

/** 运行时判断字符串是否为合法模块 code（如后端 MODULE_DISABLED 详情） */
export function isModuleCode(code: unknown): code is ModuleCode {
  return typeof code === 'string' && Object.prototype.hasOwnProperty.call(MODULE_REGISTRY, code)
}

/** 首页 link_type → 模块映射（notifications / none 不受控） */
export const HOME_LINK_MODULE: Partial<Record<HomeLinkType, ModuleCode>> = {
  tasks: 'module_tasks',
  products: 'module_mall',
  community: 'module_community',
  orders: 'module_mall_trade',
  assets: 'module_wallet',
  second_hand: 'module_second_hand',
  material: 'module_material',
  course: 'module_course',
  express_pickup: 'module_express_pickup',
  lottery: 'module_lottery',
  push: 'module_referrals', // 地推与邀请推荐同属增长工具，审核期统一关闭
  ai_lab: 'module_ai_lab',
}
