import { adminRequest } from './admin'

export type LotteryPrizeType = 'points' | 'coupon' | 'physical' | 'none'
export type LotteryRecordStatus = 'issued' | 'pending_address' | 'pending_shipment' | 'shipped' | 'completed' | 'failed'

export interface LotteryPrize {
  public_id: string
  name: string
  prize_type: LotteryPrizeType
  points_amount: number | null
  coupon_template_id: number | null
  coupon_template: { public_id: string; name: string; status: string } | null
  image: string | null
  icon: string | null
  weight: number
  sort: number
  is_enabled: boolean
  stock: number | null
  created_at: string | null
}

export interface LotteryCouponTemplateOption {
  id: number
  public_id: string
  name: string
}

export interface LotteryConfig {
  daily_free_times: number
  point_cost_per_spin: number
  starts_at: string | null
  ends_at: string | null
  rule_text: string | null
}

export interface LotteryRecord {
  public_id: string
  user: { id: string; public_id: string; nickname: string | null } | null
  prize: { public_id: string; name: string } | null
  prize_snapshot: Record<string, unknown> | null
  prize_type: LotteryPrizeType
  cost_type: string
  cost_points: number | null
  status: LotteryRecordStatus
  shipping_address: Record<string, unknown> | null
  logistics_company: string | null
  tracking_no: string | null
  shipped_at: string | null
  completed_at: string | null
  created_at: string | null
}

export interface LotteryRecordListResult {
  data: LotteryRecord[]
  current_page: number
  per_page: number
  total: number
  last_page: number
}

export interface LotteryPrizeInput {
  name: string
  prize_type: LotteryPrizeType
  points_amount?: number | null
  coupon_template_id?: number | null
  image?: string | null
  icon?: string | null
  weight: number
  sort?: number | null
  is_enabled: boolean
  stock?: number | null
}

export interface LotteryRecordFilters {
  q?: string
  prize_type?: LotteryPrizeType
  status?: LotteryRecordStatus
  date_from?: string
  date_to?: string
  page?: number
}

export async function listLotteryCouponTemplates(): Promise<{ items: LotteryCouponTemplateOption[] }> {
  return adminRequest('/admin/lottery/coupon-templates')
}

export async function listLotteryPrizes(): Promise<{ items: LotteryPrize[] }> {
  return adminRequest('/admin/lottery/prizes')
}

export async function createLotteryPrize(input: LotteryPrizeInput): Promise<LotteryPrize> {
  return adminRequest('/admin/lottery/prizes', { method: 'POST', body: JSON.stringify(input) })
}

export async function updateLotteryPrize(publicId: string, input: LotteryPrizeInput): Promise<LotteryPrize> {
  return adminRequest(`/admin/lottery/prizes/${encodeURIComponent(publicId)}`, {
    method: 'PUT',
    body: JSON.stringify(input),
  })
}

export async function toggleLotteryPrize(publicId: string, isEnabled: boolean): Promise<LotteryPrize> {
  return adminRequest(`/admin/lottery/prizes/${encodeURIComponent(publicId)}/toggle`, {
    method: 'PATCH',
    body: JSON.stringify({ is_enabled: isEnabled }),
  })
}

export async function deleteLotteryPrize(publicId: string): Promise<void> {
  return adminRequest(`/admin/lottery/prizes/${encodeURIComponent(publicId)}`, { method: 'DELETE' })
}

export async function getLotteryConfig(): Promise<LotteryConfig> {
  return adminRequest('/admin/lottery/config')
}

export async function updateLotteryConfig(input: {
  daily_free_times: number
  point_cost_per_spin: number
  starts_at: string | null
  ends_at: string | null
  rule_text: string | null
}): Promise<LotteryConfig> {
  return adminRequest('/admin/lottery/config', { method: 'PUT', body: JSON.stringify(input) })
}

export async function listLotteryRecords(filters: LotteryRecordFilters = {}): Promise<LotteryRecordListResult> {
  const query = new URLSearchParams()
  if (filters.q) query.set('q', filters.q)
  if (filters.prize_type) query.set('prize_type', filters.prize_type)
  if (filters.status) query.set('status', filters.status)
  if (filters.date_from) query.set('date_from', filters.date_from)
  if (filters.date_to) query.set('date_to', filters.date_to)
  if (filters.page) query.set('page', String(filters.page))
  const suffix = query.toString()
  return adminRequest(`/admin/lottery/records${suffix ? `?${suffix}` : ''}`)
}

export async function shipLotteryRecord(
  publicId: string,
  input: { logistics_company: string; tracking_no: string },
): Promise<LotteryRecord> {
  return adminRequest(`/admin/lottery/records/${encodeURIComponent(publicId)}/ship`, {
    method: 'POST',
    body: JSON.stringify(input),
  })
}
