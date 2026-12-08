import { navigationRoutes, type NavigationTarget } from '@/api/navigation'

const routes: Record<string, string> = {
  tasks: '/pages/tasks/index',
  products: '/pages/products/index',
  community: '/pages/community/index',
  notifications: '/pages/notifications/index?category=community',
  orders: '/pages/orders/index',
  assets: '/pages/assets/index',
  push: '/pages/push-center/index',
  second_hand: '/pages/second-hand/index',
  secondhand: '/pages/second-hand/index',
  material: '/pages/material/index',
  express_pickup: '/pages/express/index',
  referrals: '/pages/referrals/index',
  identity: '/pages/identity-verification/index',
  address: '/pages/addresses/index',
  invite: '/pages/distribution/invite',
  mall: '/pages/products/index',
}

export const publishRoutes: Record<string, string> = {
  community_publish: '/pages/community-compose/index',
  task_publish: '/pages/publisher/index',
  second_hand_publish: '/pages/second-hand-publish/index',
  activity_publish: '/pages/community-activity-compose/index',
}

export function decorationPublishPath(link: string): string {
  const pagePath = publishRoutes[link]?.trim() || ''
  return /^\/pages\/[a-z0-9-]+\/index$/.test(pagePath) ? pagePath : ''
}

/** 返回 true 表示这是发布直达链接，无论校验或跳转是否成功都不再交给其他路由处理。 */
export function openDecorationPublishPage(link: string): boolean {
  if (!link.endsWith('_publish')) return false
  const pagePath = decorationPublishPath(link)
  if (!pagePath) {
    uni.showToast({ title: '发布入口暂不可用，请检查装修配置', icon: 'none' })
    return true
  }
  uni.navigateTo({
    url: pagePath,
    fail: () => uni.showToast({ title: '发布页面打开失败，请稍后重试', icon: 'none' }),
  })
  return true
}

const primaryTargets: NavigationTarget[] = ['home', 'tasks', 'products', 'community', 'discover', 'message', 'account']

/** 装修模块里的跳转统一入口，供发现 / 消息等纯装修页面复用。 */
export function openDecorationLink(link: string) {
  if (!link || link === 'none') return
  if (openDecorationPublishPage(link)) return
  if (link.startsWith('tasks:')) {
    const categoryValue = link.slice('tasks:'.length)
    if (categoryValue) uni.setStorageSync('task_mall_hall_category', categoryValue)
    return uni.navigateTo({ url: '/pages/tasks/index' })
  }
  if (primaryTargets.includes(link as NavigationTarget)) {
    const url = navigationRoutes[link as NavigationTarget]
    if (link === 'tasks' || link === 'products') {
      uni.navigateTo({ url })
      return
    }
    uni.reLaunch({ url })
    return
  }
  const url = routes[link]
  if (url) uni.navigateTo({ url })
}
