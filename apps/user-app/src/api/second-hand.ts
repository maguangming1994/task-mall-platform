import { apiRequest, toQueryString } from '@/api/http'
import type { Payment } from '@/api/orders'

export type SecondHandCondition = 'new' | 'like_new' | 'very_good' | 'good' | 'fair'
export type SecondHandTradeType = 'meetup' | 'mail' | 'both'
export type SecondHandItemStatus = 'on_sale' | 'reserved' | 'sold' | 'off_shelf'

export interface SecondHandCategory { id: string; name: string; icon: string | null; sort_order: number }
export interface SecondHandUser { id: string; nickname: string; avatar: string | null }

export interface SecondHandItem {
  id: string
  title: string
  price: number
  price_fen: number
  shipping_fee: number
  shipping_fee_fen: number
  condition: SecondHandCondition
  condition_label: string
  cover: string | null
  cover_url?: string | null
  photo_urls?: Record<string, string | null>
  images: string[]
  status: SecondHandItemStatus
  audit_status: 'pending' | 'approved' | 'rejected'
  rejected_reason?: string | null
  trade_type: SecondHandTradeType
  location: string | null
  view_count: number
  created_at: string
  category: { id: string; name: string } | null
  seller: SecondHandUser | null
  description?: string
  favorite_count?: number
  favorited_by_me?: boolean
  is_owner?: boolean
  /** 发布时所属学校（换校后用于跨校标识） */
  campus_name?: string | null
}

export interface SecondHandSellerProfile {
  id: string
  nickname: string
  avatar: string | null
  campus_name: string | null
  identity_verified: boolean
  on_sale_count: number
  sold_count: number
  rating_average: number | null
  rating_count: number
  good_rate_percent: number | null
}

export interface SecondHandOrder {
  id: string
  order_no: string
  role: 'buyer' | 'seller'
  status: string
  title: string
  cover: string | null
  cover_url?: string | null
  price: number
  shipping_fee: number
  total_amount: number
  trade_type: string
  logistics_company: string | null
  tracking_no: string | null
  item_id: string | null
  counterparty: SecondHandUser | null
  created_at: string
  paid_at: string | null
  shipped_at: string | null
  completed_at: string | null
  address?: Record<string, unknown> | null
  buyer_message?: string | null
  buyer?: SecondHandUser | null
  seller?: SecondHandUser | null
  has_refund?: boolean
  has_rated?: boolean
  /** 订单详情回读商品的成色与交易地点 */
  item_condition?: string | null
  item_condition_label?: string | null
  location?: string | null
  campus_name?: string | null
}

export interface SecondHandRating {
  id: string
  order_id: string | null
  score: number
  content: string | null
  images: string[]
  reply_content: string | null
  replied_at: string | null
  rater: SecondHandUser | null
  ratee: SecondHandUser | null
  created_at: string
}

export type SecondHandRefundStatus = 'pending' | 'seller_approved' | 'seller_rejected' | 'arbitrating' | 'arbitrated_approved' | 'arbitrated_rejected' | 'cancelled'

export interface SecondHandRefund {
  id: string
  order_id: string | null
  amount: number
  reason: string
  images: string[]
  status: SecondHandRefundStatus
  seller_note: string | null
  seller_responded_at: string | null
  admin_note: string | null
  arbitrated_at: string | null
  auto_approve_at: string | null
  buyer: SecondHandUser | null
  seller: SecondHandUser | null
  created_at: string
}

// 分类（公开浏览接口，游客可不传 token）
export function listSecondHandCategories(token?: string) {
  return apiRequest<{ items: SecondHandCategory[]; conditions: Record<string, string> }>({ path: '/second-hand/categories', accessToken: token || undefined })
}

// 列表（公开浏览接口，游客可不传 token；收藏态等个性化字段仅登录后返回）
export function listSecondHandItems(token: string | undefined, params: { page?: number; page_size?: number; category_id?: string; seller?: string; keyword?: string; condition?: SecondHandCondition; trade_type?: SecondHandTradeType; sort?: 'latest' | 'price_asc' | 'price_desc' }) {
  const qs = toQueryString(params)
  return apiRequest<{ items: SecondHandItem[]; pagination: { page: number; page_size: number; total: number } }>({ path: `/second-hand/items${qs ? `?${qs}` : ''}`, accessToken: token || undefined })
}

// 详情（公开浏览接口，游客可不传 token）
export function getSecondHandItem(token: string | undefined, id: string) {
  return apiRequest<SecondHandItem>({ path: `/second-hand/items/${id}`, accessToken: token || undefined })
}

// 发布
export function createSecondHandItem(token: string, data: Record<string, unknown>, idempotencyKey: string) {
  return apiRequest<SecondHandItem>({ path: '/second-hand/items', method: 'POST', accessToken: token, data, headers: { 'Idempotency-Key': idempotencyKey } })
}

// 编辑
export function updateSecondHandItem(token: string, id: string, data: Record<string, unknown>) {
  return apiRequest<SecondHandItem>({ path: `/second-hand/items/${id}`, method: 'PUT', accessToken: token, data })
}

// 下架
export function deleteSecondHandItem(token: string, id: string) {
  return apiRequest<{ id: string; status: string }>({ path: `/second-hand/items/${id}`, method: 'DELETE', accessToken: token })
}

// 重新上架
export function relistSecondHandItem(token: string, id: string) {
  return apiRequest<SecondHandItem>({ path: `/second-hand/items/${id}/relist`, method: 'POST', accessToken: token })
}

// 卖家公开资料
export function getSecondHandSellerProfile(sellerId: string, token?: string) {
  return apiRequest<SecondHandSellerProfile>({ path: `/second-hand/sellers/${sellerId}`, accessToken: token })
}

// 某用户收到的闲置评价
export function listUserSecondHandRatings(token: string, userId: string, params: { page?: number; page_size?: number; role?: 'buyer' | 'seller' } = {}) {
  const qs = toQueryString(params)
  return apiRequest<{ items: SecondHandRating[]; pagination: { page: number; page_size: number; total: number }; average_score: number | null; total_count: number }>({ path: `/users/${userId}/second-hand-ratings${qs ? `?${qs}` : ''}`, accessToken: token })
}

// 我发布的
export function mySecondHandItems(token: string, params: { page?: number; page_size?: number; status?: SecondHandItemStatus }) {
  const qs = toQueryString(params)
  return apiRequest<{ items: SecondHandItem[]; pagination: { page: number; page_size: number; total: number } }>({ path: `/second-hand/my-items${qs ? `?${qs}` : ''}`, accessToken: token })
}

// 下单
export function createSecondHandOrder(token: string, data: { item_id: string; trade_type?: 'meetup' | 'mail'; address_id?: string; address?: Record<string, unknown>; buyer_message?: string }, idempotencyKey: string) {
  return apiRequest<SecondHandOrder>({ path: '/second-hand/orders', method: 'POST', accessToken: token, data: data as unknown as Record<string, unknown>, headers: { 'Idempotency-Key': idempotencyKey } })
}

// 订单列表
export function listSecondHandOrders(token: string, params: { role: 'buyer' | 'seller'; counterparty_id?: string; status?: string; page?: number; page_size?: number }) {
  const qs = toQueryString(params)
  return apiRequest<{ items: SecondHandOrder[]; pagination: { page: number; page_size: number; total: number } }>({ path: `/second-hand/orders${qs ? `?${qs}` : ''}`, accessToken: token })
}

// 订单详情
export function getSecondHandOrder(token: string, id: string) {
  return apiRequest<SecondHandOrder>({ path: `/second-hand/orders/${id}`, accessToken: token })
}

// 支付
export type SecondHandPaymentMethod = 'wallet' | 'wechat' | 'saobei'
export interface SecondHandExternalPaymentResult {
  payment: Payment | null
  order: SecondHandOrder
}
export function paySecondHandOrder(
  token: string,
  id: string,
  paymentMethod: SecondHandPaymentMethod = 'wallet',
  idempotencyKey?: string,
) {
  return apiRequest<SecondHandOrder | SecondHandExternalPaymentResult>({
    path: `/second-hand/orders/${id}/pay`,
    method: 'POST',
    accessToken: token,
    data: { payment_method: paymentMethod },
    ...(idempotencyKey ? { headers: { 'Idempotency-Key': idempotencyKey } } : {}),
  })
}

// 发货
export function shipSecondHandOrder(token: string, id: string, data: { logistics_company?: string; tracking_no?: string } = {}) {
  return apiRequest<SecondHandOrder>({ path: `/second-hand/orders/${id}/ship`, method: 'POST', accessToken: token, data })
}

// 确认收货
export function completeSecondHandOrder(token: string, id: string) {
  return apiRequest<SecondHandOrder>({ path: `/second-hand/orders/${id}/complete`, method: 'POST', accessToken: token })
}

// 取消
export function cancelSecondHandOrder(token: string, id: string) {
  return apiRequest<SecondHandOrder>({ path: `/second-hand/orders/${id}/cancel`, method: 'POST', accessToken: token })
}

// 评价
export function rateSecondHandOrder(token: string, orderId: string, data: { score: number; content?: string; images?: string[] }) {
  return apiRequest<SecondHandRating>({ path: `/second-hand/orders/${orderId}/rate`, method: 'POST', accessToken: token, data: data as unknown as Record<string, unknown> })
}

// 订单评价列表
export function listSecondHandOrderRatings(token: string, orderId: string) {
  return apiRequest<{ items: SecondHandRating[] }>({ path: `/second-hand/orders/${orderId}/ratings`, accessToken: token })
}

// 回复评价
export function replySecondHandRating(token: string, ratingId: string, replyContent: string) {
  return apiRequest<SecondHandRating>({ path: `/second-hand/ratings/${ratingId}/reply`, method: 'PUT', accessToken: token, data: { reply_content: replyContent } })
}

// 申请退款
export function requestSecondHandRefund(token: string, orderId: string, data: { reason: string; images?: string[] }) {
  return apiRequest<SecondHandRefund>({ path: `/second-hand/orders/${orderId}/refund`, method: 'POST', accessToken: token, data: data as unknown as Record<string, unknown> })
}

// 退款详情（无退款时后端返回 404）
export function getSecondHandRefund(token: string, orderId: string) {
  return apiRequest<SecondHandRefund>({ path: `/second-hand/orders/${orderId}/refund`, accessToken: token })
}

// 卖家响应退款
export function respondSecondHandRefund(token: string, orderId: string, data: { action: 'approve' | 'reject'; seller_note?: string }) {
  return apiRequest<SecondHandRefund>({ path: `/second-hand/orders/${orderId}/refund/respond`, method: 'POST', accessToken: token, data: data as unknown as Record<string, unknown> })
}

// 买家申请平台介入
export function escalateSecondHandRefund(token: string, orderId: string) {
  return apiRequest<SecondHandRefund>({ path: `/second-hand/orders/${orderId}/refund/escalate`, method: 'POST', accessToken: token })
}

// 买家撤销退款申请（卖家处理前）
export function cancelSecondHandRefund(token: string, orderId: string) {
  return apiRequest<SecondHandRefund>({ path: `/second-hand/orders/${orderId}/refund/cancel`, method: 'POST', accessToken: token })
}
