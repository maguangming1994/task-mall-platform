import { ApiError, apiRequest, toQueryString } from '@/api/http'

export type DistributionProductType = 'platform' | 'store'
export type DistributionCommissionStatus = 'settled' | 'partially_reversed' | 'reversed'

export interface DistributionShareToken {
  share_token: string
  expires_at: string
  product_type: DistributionProductType
  product_id: string
}

export interface DistributionSummary {
  commission_amount: number
  level1_amount: number
  level2_amount: number
  reversal_amount: number
  net_amount: number
  unrecovered_amount: number
  wallet_credited_amount: number
}

export interface DistributionCommission {
  id: string
  order_id: string | null
  order_no: string | null
  product_type: DistributionProductType
  product_id: string | null
  product_name: string | null
  sku_name: string | null
  level: 1 | 2
  rate_bps: number
  basis_cash_amount: number
  commission_amount: number
  reversal_amount: number
  recovered_amount: number
  unrecovered_amount: number
  wallet_credited_amount: number
  status: DistributionCommissionStatus
  settled_at: string | null
}

export interface DistributionCommissionList {
  summary: DistributionSummary
  items: DistributionCommission[]
  pagination: { page: number; page_size: number; total: number; last_page: number }
}

export function createDistributionShareToken(token: string, productType: DistributionProductType, productId: string) {
  return apiRequest<DistributionShareToken>({
    path: '/me/distribution/share-tokens',
    method: 'POST',
    accessToken: token,
    data: { product_type: productType, product_id: productId },
  })
}

export function getDistributionOverview(token: string) {
  return apiRequest<{ summary: DistributionSummary }>({ path: '/me/distribution/overview', accessToken: token })
}

export function listDistributionCommissions(token: string, params: { level?: 1 | 2; status?: DistributionCommissionStatus; page?: number; pageSize?: number } = {}) {
  const query = toQueryString({ level: params.level, status: params.status, page: params.page ?? 1, page_size: params.pageSize ?? 20 })
  return apiRequest<DistributionCommissionList>({ path: `/me/distribution/commissions?${query}`, accessToken: token })
}

export type DistributionDistributorStatus = 'active' | 'disabled' | 'expired'
export type DistributionApplicationStatus = 'pending' | 'approved' | 'rejected'

export interface DistributionDistributorSummary {
  id: string
  level_code: string
  status: DistributionDistributorStatus
  invite_code: string
  parent_user_id: string | null
  approved_at: string | null
  expires_at: string | null
  total_commission_amount: number
  total_order_count: number
  user?: { id: string | null; nickname: string | null }
}

export interface DistributionApplicationSummary {
  id: string
  status: DistributionApplicationStatus
  real_name: string
  contact_phone: string
  invite_code: string | null
  message: string | null
  review_remark: string | null
  reviewed_at: string | null
  created_at: string | null
}

export interface DistributionLevel {
  code: string
  name: string
  coefficient: number
  min_commission_amount: number
  min_order_count: number
  sort_order: number
  status: string
}

export interface DistributionLevelProgress {
  level_code: string
  total_commission_amount: number
  total_order_count: number
  next_level: DistributionLevel | null
  levels: DistributionLevel[]
}

export interface DistributionProfile {
  enabled: boolean
  require_review: boolean
  levels_enabled: boolean
  invite_bind_required: boolean
  share_requires_distributor: boolean
  distributor: DistributionDistributorSummary | null
  pending_application: DistributionApplicationSummary | null
  level: DistributionLevelProgress
}

export interface DistributionTeam {
  distributor: DistributionDistributorSummary | null
  parent: { id: string | null; nickname: string | null } | null
  member_count: number
  members: DistributionDistributorSummary[]
}

export interface DistributionInvite {
  invite_code: string | null
  apply_path: string | null
}

export interface DistributionApplicationInput {
  real_name: string
  contact_phone: string
  message?: string
  invite_code?: string
}

export function getDistributionProfile(token: string) {
  return apiRequest<DistributionProfile>({ path: '/me/distribution/profile', accessToken: token })
}

export function listDistributionApplications(token: string) {
  return apiRequest<{ items: DistributionApplicationSummary[] }>({ path: '/me/distribution/applications', accessToken: token })
}

export function submitDistributionApplication(token: string, input: DistributionApplicationInput) {
  return apiRequest<{ application: { id: string; status: DistributionApplicationStatus; created_at: string | null } }>({
    path: '/me/distribution/applications',
    method: 'POST',
    accessToken: token,
    data: { ...input },
  })
}

export function getDistributionTeam(token: string) {
  return apiRequest<DistributionTeam>({ path: '/me/distribution/team', accessToken: token })
}

export function getDistributionLevels(token: string) {
  return apiRequest<DistributionLevelProgress>({ path: '/me/distribution/levels', accessToken: token })
}

export function getDistributionInvite(token: string) {
  return apiRequest<DistributionInvite>({ path: '/me/distribution/invite', accessToken: token })
}

export function distributionSharePath(path: string, shareToken: string) {
  if (!shareToken) return path
  return `${path}${path.includes('?') ? '&' : '?'}share_token=${encodeURIComponent(shareToken)}`
}

function pendingStorageKey(productType: DistributionProductType, productId: string) {
  return `task_mall_distribution_pending:${productType}:${productId}`
}

export function rememberDistributionShare(productType: DistributionProductType, productId: string, shareToken: string) {
  if (!productId || !shareToken) return
  uni.setStorageSync(pendingStorageKey(productType, productId), shareToken)
}

/** 登录后领取待处理分享；网络、鉴权或限流失败时保留参数，等待下次进入页面重试。 */
export async function claimPendingDistributionShare(token: string, productType: DistributionProductType, productId: string) {
  const storageKey = pendingStorageKey(productType, productId)
  const pending = uni.getStorageSync(storageKey)
  if (typeof pending !== 'string' || !pending) return true
  try {
    await apiRequest<{ claimed: boolean; reason?: string; expires_at?: string }>({
      path: '/me/distribution/attributions/claim',
      method: 'POST',
      accessToken: token,
      data: { share_token: pending, product_id: productId },
    })
    uni.removeStorageSync(storageKey)
    return true
  } catch (error) {
    if (error instanceof ApiError && error.statusCode >= 400 && error.statusCode < 500 && ![401, 403, 429].includes(error.statusCode)) {
      uni.removeStorageSync(storageKey)
    }
    return false
  }
}
