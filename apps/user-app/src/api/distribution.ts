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
