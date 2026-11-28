import { adminRequest } from './admin'
import type { RegionLevel } from './regionAgent'

export type DealerOrderStatus = 'pending_payment' | 'paid' | 'cancelled'

export interface DealerCatalogItem {
  product_id: string
  product_name: string
  sku_id: string
  sku_name: string
  specs: Record<string, string>
  retail_amount: number
  purchase_amount: number
  available_quantity: number
}

export interface DealerQuoteItem {
  sku_id: string
  product_id: string
  product_name: string
  sku_name: string
  specs: Record<string, string>
  quantity: number
  retail_unit_amount: number
  purchase_unit_amount: number
  retail_subtotal: number
  purchase_subtotal: number
}

export interface DealerQuote {
  dealer_level: RegionLevel
  discount_bps: number
  region_label?: string
  items: DealerQuoteItem[]
  retail_amount: number
  purchase_amount: number
}

export interface DealerCatalog {
  dealer_level: RegionLevel
  discount_bps: number
  region_label: string
  discounts: { province_bps: number; city_bps: number; district_bps: number }
  items: DealerCatalogItem[]
}

export interface DealerOrder {
  id: string
  order_no: string
  status: DealerOrderStatus
  dealer: { id: string; account: string; display_name: string }
  dealer_level: RegionLevel
  discount_bps: number
  retail_amount: number
  purchase_amount: number
  recipient_name: string
  recipient_phone: string
  shipping_address: string
  remark: string | null
  payment_reference: string | null
  paid_at: string | null
  cancelled_at: string | null
  created_at: string
  items: Array<Omit<DealerQuoteItem, 'sku_id' | 'product_id'> & { id: string; dealer_level: RegionLevel; discount_bps: number }>
}

export interface DealerOrderList {
  items: DealerOrder[]
  pagination: { page: number; page_size: number; total: number; last_page: number }
}

export function getDealerCatalog() {
  return adminRequest<DealerCatalog>('/admin/dealer-procurement/catalog')
}

export function previewDealerOrder(items: Array<{ sku_id: string; quantity: number }>) {
  return adminRequest<DealerQuote>('/admin/dealer-procurement/preview', {
    method: 'POST', body: JSON.stringify({ items }),
  })
}

export function createDealerOrder(input: {
  items: Array<{ sku_id: string; quantity: number }>
  recipient_name: string
  recipient_phone: string
  shipping_address: string
  remark?: string
}) {
  return adminRequest<DealerOrder>('/admin/dealer-procurement/orders', {
    method: 'POST',
    headers: { 'Idempotency-Key': `dealer-order-${Date.now()}-${crypto.randomUUID()}` },
    body: JSON.stringify(input),
  })
}

export function listDealerOrders(filters: { status?: string; page?: number; page_size?: number } = {}) {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => { if (value) query.set(key, String(value)) })
  return adminRequest<DealerOrderList>(`/admin/dealer-procurement/orders?${query}`)
}

export function cancelDealerOrder(id: string, reason: string) {
  return adminRequest<DealerOrder>(`/admin/dealer-procurement/orders/${encodeURIComponent(id)}/cancel`, {
    method: 'POST', body: JSON.stringify({ reason }),
  })
}

export function listPlatformDealerOrders(filters: { keyword?: string; status?: string; page?: number; page_size?: number } = {}) {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => { if (value) query.set(key, String(value)) })
  return adminRequest<DealerOrderList>(`/admin/dealer-orders?${query}`)
}

export function confirmDealerOrderPayment(id: string, input: { payment_reference: string; reason: string }) {
  return adminRequest<DealerOrder>(`/admin/dealer-orders/${encodeURIComponent(id)}/confirm-payment`, {
    method: 'POST', body: JSON.stringify(input),
  })
}
