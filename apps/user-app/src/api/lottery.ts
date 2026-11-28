import { apiRequest, toQueryString } from '@/api/http'

export type LotteryPrizeType = 'points' | 'coupon' | 'physical' | 'none'
export type LotteryActivityStatus = 'active' | 'not_started' | 'ended'
export type LotteryRecordStatus = 'issued' | 'pending_address' | 'pending_shipment' | 'shipped' | 'completed' | 'failed'

export interface LotteryPrize {
  public_id: string
  name: string
  prize_type: LotteryPrizeType
  points_amount: number | null
  coupon_template_id: number | null
  image: string | null
  icon: string | null
  weight: number
  sort: number
  is_enabled: boolean
  stock: number | null
}

export interface LotteryUserState {
  daily_free_times: number
  free_used: number
  free_remaining: number
  point_cost_per_spin: number
  points_available: number
}

export interface LotteryConfigResponse {
  daily_free_times: number
  point_cost_per_spin: number
  starts_at: string | null
  ends_at: string | null
  rule_text: string | null
  activity_status: LotteryActivityStatus
  prizes: LotteryPrize[]
  user_state: LotteryUserState | null
}

export interface LotteryShippingAddress {
  recipient: string
  phone: string
  region: string
  detail: string
}

export interface LotteryRecord {
  public_id: string
  prize_public_id: string | null
  prize_snapshot: {
    name: string
    prize_type: LotteryPrizeType
    points_amount: number | null
    image: string | null
    icon: string | null
  } | null
  prize_type: LotteryPrizeType
  cost_type: 'free' | 'points'
  cost_points: number
  status: LotteryRecordStatus
  shipping_address: LotteryShippingAddress | null
  logistics_company: string | null
  tracking_no: string | null
  shipped_at: string | null
  completed_at: string | null
  created_at: string | null
}

export interface LotterySpinResult {
  record: LotteryRecord
  user_state: LotteryUserState
}

export interface LotteryRecordsResponse {
  data: LotteryRecord[]
  current_page: number
  per_page: number
  total: number
  last_page: number
}

export function getLotteryConfig(token: string) {
  return apiRequest<LotteryConfigResponse>({ path: '/growth/lottery', accessToken: token })
}

export function spinLottery(token: string) {
  return apiRequest<LotterySpinResult>({ path: '/growth/lottery/spin', method: 'POST', accessToken: token })
}

export function getLotteryRecords(token: string, page = 1) {
  return apiRequest<LotteryRecordsResponse>({ path: `/growth/lottery/records?${toQueryString({ page })}`, accessToken: token })
}

export function submitLotteryAddress(token: string, recordId: string, payload: LotteryShippingAddress) {
  return apiRequest<LotteryRecord>({
    path: `/growth/lottery/records/${encodeURIComponent(recordId)}/address`,
    method: 'POST',
    data: payload as unknown as Record<string, unknown>,
    accessToken: token,
  })
}

export function confirmLotteryReceipt(token: string, recordId: string) {
  return apiRequest<LotteryRecord>({
    path: `/growth/lottery/records/${encodeURIComponent(recordId)}/confirm`,
    method: 'POST',
    accessToken: token,
  })
}
