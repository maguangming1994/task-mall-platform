import { apiRequest } from '@/api/http'
import type { Pagination } from '@/api/stores'
import { buildQueryString } from '@/utils/query'

export type YunlabaMappingStatus = 'pending' | 'active' | 'revoked'
export type YunlabaDeliveryStatus =
  | 'awaiting_confirmation'
  | 'pending'
  | 'accepted'
  | 'arrived'
  | 'picked_up'
  | 'delivering'
  | 'delivered'
  | 'cancelled'
  | 'exception'
  | 'refunded'
  | 'timeout'

export interface YunlabaTimelineNode {
  status: YunlabaDeliveryStatus
  label: string
  at: string | null
  done: boolean
  current: boolean
}

export interface YunlabaMappingView {
  id: string
  status: YunlabaMappingStatus
  authorized_at: string | null
  authorization?: {
    status?: 'processing' | 'succeeded' | 'failed'
    error?: string
  } | null
}

export interface YunlabaAuthorizationStore {
  id: string
  name: string
  campus_name: string | null
  address: string | null
  mapping: YunlabaMappingView | null
}

export interface YunlabaAuthorizationContext {
  source_valid: boolean
  uuid: string
  stores: YunlabaAuthorizationStore[]
}

export interface YunlabaAuthorizationResult {
  id: string
  store_id: string
  status: YunlabaMappingStatus
  authorized_at: string | null
  already_authorized: boolean
  authorization?: YunlabaMappingView['authorization']
}

export interface YunlabaPushView {
  id: number
  action: 'create' | 'urge' | 'cancel'
  status: 'pending' | 'processing' | 'retrying' | 'succeeded' | 'failed'
  attempts: number
  next_retry_at: string | null
  last_error: string | null
  dispatched_at: string | null
  succeeded_at: string | null
  created_at: string | null
}

export interface YunlabaDeliveryView {
  id: string
  business_type: 'express_pickup' | 'store_order'
  status: YunlabaDeliveryStatus
  external_order_no: string | null
  order_no: string | null
  store: { id: string; name: string } | null
  campus: { id: string; name: string } | null
  mapping: { id: string; status: YunlabaMappingStatus; external_shop_id: string | null } | null
  items: Array<{ id?: string; name: string; sku_name?: string; quantity: number; amount?: number }>
  receiver: { name: string | null; phone: string | null; address: string }
  rider: { name: string | null; phone: string | null; latitude: string | null; longitude: string | null }
  last_event_at: string | null
  latest_push: YunlabaPushView | null
  created_at: string | null
  updated_at: string | null
  push_records?: YunlabaPushView[]
  timeline: YunlabaTimelineNode[]
}

export function getYunlabaAuthorizationContext(accessToken: string, source: string, uuid: string) {
  const query = buildQueryString({ source, uuid })
  return apiRequest<YunlabaAuthorizationContext>({ path: `/yunlaba/authorize/context?${query}`, accessToken })
}

export function authorizeYunlabaStore(accessToken: string, data: { source: string; uuid: string; state?: string; store_id: string }, idempotencyKey: string) {
  return apiRequest<YunlabaAuthorizationResult>({
    path: '/yunlaba/authorize',
    method: 'POST',
    data,
    accessToken,
    headers: { 'Idempotency-Key': idempotencyKey },
  })
}

export function listManagerYunlabaDeliveries(managerToken: string, params: { status?: string; keyword?: string; campus_id?: string; page?: number; page_size?: number }) {
  const query = buildQueryString(params)
  return apiRequest<{ items: YunlabaDeliveryView[]; pagination: Pagination }>({ path: `/store-manager/yunlaba/deliveries?${query}`, accessToken: managerToken })
}

export function getManagerYunlabaDelivery(managerToken: string, deliveryId: string) {
  return apiRequest<YunlabaDeliveryView>({ path: `/store-manager/yunlaba/deliveries/${deliveryId}`, accessToken: managerToken })
}

export function confirmManagerYunlabaDelivery(managerToken: string, deliveryId: string, idempotencyKey: string) {
  return apiRequest<{ delivery: YunlabaDeliveryView; push_record: YunlabaPushView; already_confirmed: boolean }>({
    path: `/store-manager/yunlaba/deliveries/${deliveryId}/confirm`,
    method: 'POST',
    accessToken: managerToken,
    headers: { 'Idempotency-Key': idempotencyKey },
  })
}

export function urgeDelivery(managerToken: string, deliveryId: string) {
  return apiRequest<{ delivery: YunlabaDeliveryView; push_record: YunlabaPushView }>({
    path: `/store-manager/yunlaba/deliveries/${deliveryId}/urge`,
    method: 'POST',
    accessToken: managerToken,
  })
}

export function fetchBuyerDeliveryByOrder(
  accessToken: string,
  businessType: 'express_pickup' | 'store_order',
  orderNo: string,
) {
  const query = buildQueryString({ business_type: businessType, order_no: orderNo })
  return apiRequest<YunlabaDeliveryView>({ path: `/yunlaba/deliveries/by-order?${query}`, accessToken })
}

export function yunlabaDeliveryStatusLabel(status: YunlabaDeliveryStatus) {
  const labels: Record<YunlabaDeliveryStatus, string> = {
    awaiting_confirmation: '待确认',
    pending: '待推送',
    accepted: '骑手已接单',
    arrived: '骑手已到店',
    picked_up: '骑手已取货',
    delivering: '配送中',
    delivered: '已送达',
    cancelled: '已取消',
    exception: '配送异常',
    refunded: '已退款',
    timeout: '配送超时',
  }
  return labels[status]
}

export function yunlabaPushStatusLabel(status: YunlabaPushView['status']) {
  const labels: Record<YunlabaPushView['status'], string> = {
    pending: '等待推送',
    processing: '推送中',
    retrying: '等待重试',
    succeeded: '推送成功',
    failed: '推送失败',
  }
  return labels[status]
}
