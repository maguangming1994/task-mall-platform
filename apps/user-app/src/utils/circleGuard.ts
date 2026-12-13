import { useCircleStore } from '@/stores/circle'

/**
 * 圈子壳入口守卫：没有 active circle 时统一回到口令入圈页。
 * 圈子壳不要求绑校，因此这里与 campusBindingGuard 分开处理。
 */
export function ensureCircleEntry(): boolean {
  const circle = useCircleStore()
  circle.hydrate()
  if (circle.circle) return true

  uni.reLaunch({ url: '/pages-circle/join/index' })
  return false
}
