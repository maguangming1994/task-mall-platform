import type { CommunityAdScene } from '../../api/admin'
import { businessLabel, paymentMethodLabels } from '../../constants/businessLabels'

export const sceneOptions: Array<{ value: CommunityAdScene; label: string }> = [
  { value: 'post_pin', label: '帖子置顶' },
  { value: 'community_ad', label: '社区广告投放' },
]

export const pinStatusMeta: Record<string, { label: string; color: string }> = {
  pending_review: { label: '待审核', color: 'gold' },
  active: { label: '生效中', color: 'green' },
  rejected: { label: '已驳回', color: 'red' },
  expired: { label: '已过期', color: 'default' },
}

export const campaignStatusMeta: Record<string, { label: string; color: string }> = {
  pending_review: { label: '待审核', color: 'gold' },
  queued: { label: '待投放', color: 'blue' },
  running: { label: '投放中', color: 'green' },
  finished: { label: '已结束', color: 'default' },
  rejected: { label: '已驳回', color: 'red' },
}

export function formatMoney(cents?: number | null) {
  return `¥${((cents ?? 0) / 100).toFixed(2)}`
}

export function formatPromotionTime(value?: string | null) {
  return value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—'
}

export function paymentMethodLabel(value?: string | null) {
  return businessLabel(paymentMethodLabels, value)
}
