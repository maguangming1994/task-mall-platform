import type { Campus } from '@/api/campuses'
import type { CommunityAdCampaignStatus } from '@/api/community-promotion'
import type { CommunityPostPinSummary } from '@/api/community'

export interface SelectedAdSchool {
  id: string
  name: string
  city: string | null
  campusId: string
  days: number
}

export type PromotionTone = 'success' | 'pending' | 'warning' | 'danger'

export const COMMUNITY_AD_SCHOOLS_KEY = 'tm-community-ad-selected-schools'

const campaignStatusMeta: Record<CommunityAdCampaignStatus, { label: string; tone: PromotionTone }> = {
  pending_payment: { label: '待支付', tone: 'warning' },
  pending_review: { label: '待审核', tone: 'pending' },
  queued: { label: '排队中', tone: 'pending' },
  running: { label: '投放中', tone: 'success' },
  finished: { label: '已结束', tone: 'danger' },
  rejected: { label: '已驳回', tone: 'danger' },
  cancelled: { label: '已取消', tone: 'danger' },
}

export function campaignStatusMetaOf(status: CommunityAdCampaignStatus) {
  return campaignStatusMeta[status] || { label: '处理中', tone: 'pending' as PromotionTone }
}

export function pinBadgeMeta(pin: CommunityPostPinSummary | null | undefined, now = Date.now()) {
  if (!pin) return null
  if (pin.status === 'active') {
    const endsAt = pin.ends_at ? new Date(pin.ends_at).getTime() : NaN
    const remain = endsAt - now
    if (!Number.isFinite(endsAt) || remain <= 0) return { label: '置顶中', tone: 'success' as PromotionTone }
    const hours = Math.max(1, Math.ceil(remain / 3_600_000))
    return {
      label: hours >= 24 ? `置顶中 · 剩 ${Math.ceil(hours / 24)} 天` : `置顶中 · 剩 ${hours} 小时`,
      tone: 'success' as PromotionTone,
    }
  }
  const labels: Record<CommunityPostPinSummary['status'], string> = {
    pending_payment: '待支付',
    pending_review: '待审核',
    active: '置顶中',
    rejected: '已驳回',
    expired: '已结束',
    cancelled: '已取消',
  }
  const tone: PromotionTone = pin.status === 'pending_review'
    ? 'pending'
    : pin.status === 'pending_payment'
      ? 'warning'
      : 'danger'
  return { label: labels[pin.status], tone }
}

export function formatYuan(cents: number) {
  return (Math.max(0, Math.round(cents)) / 100).toFixed(2)
}

/** 选校页的 /campuses 返回校区 public_id，后端会按 public_id 或学校代码解析投放学校。 */
export function resolveCampusKey(campus: Campus): string {
  return String(campus.id)
}

export function readSelectedAdSchools(): SelectedAdSchool[] {
  const stored = uni.getStorageSync(COMMUNITY_AD_SCHOOLS_KEY)
  if (!Array.isArray(stored)) return []
  return stored.filter((item): item is SelectedAdSchool => {
    if (!item || typeof item !== 'object') return false
    const row = item as SelectedAdSchool
    return typeof row.id === 'string' && typeof row.name === 'string' && typeof row.days === 'number'
  })
}

export function writeSelectedAdSchools(schools: SelectedAdSchool[]) {
  uni.setStorageSync(COMMUNITY_AD_SCHOOLS_KEY, schools)
}

export function clearSelectedAdSchools() {
  uni.removeStorageSync(COMMUNITY_AD_SCHOOLS_KEY)
}
