import { adminRequest, type RevealedSecrets } from './admin'
import type { RegionLevel } from './regionAgent'

export type DealerOrderStatus = 'pending_payment' | 'paid' | 'shipped' | 'cancelled'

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

export interface DealerPrintSummary {
  id: string
  status: 'pending' | 'printed' | 'failed'
  source: string
  attempts: number
  error_message: string | null
  printed_at: string | null
  created_at: string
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
  carrier_code: string | null
  carrier_name: string | null
  tracking_no: string | null
  shipped_at: string | null
  shipped_by: { id: string; display_name: string } | null
  print: DealerPrintSummary | null
  created_at: string
  items: Array<Omit<DealerQuoteItem, 'sku_id' | 'product_id'> & { id: string; dealer_level: RegionLevel; discount_bps: number }>
}

export interface DealerOrderSummary {
  total: number
  tab_counts: Record<string, number>
  pending_payment_amount_cents: number
}

export interface DealerOrderList {
  items: DealerOrder[]
  summary?: DealerOrderSummary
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

export function shipDealerOrder(id: string, input: {
  carrier_code?: string
  carrier_name: string
  tracking_no: string
  reason: string
}) {
  return adminRequest<DealerOrder>(`/admin/dealer-orders/${encodeURIComponent(id)}/ship`, {
    method: 'POST', body: JSON.stringify(input),
  })
}

export interface DealerPrinter {
  id: string
  name: string
  vendor: string
  vendor_label: string
  sn: string
  username: string | null
  secret_configured: boolean
  paper_width: number
  template: string | null
  is_default: boolean
  status: 'enabled' | 'disabled'
  last_test_at: string | null
  last_test_status: string | null
  last_test_message: string | null
  created_at: string
  updated_at: string
}

export interface DealerPrinterVendor {
  code: string
  label: string
  ready: boolean
}

export interface DealerPrinterList {
  items: DealerPrinter[]
  vendors: DealerPrinterVendor[]
  variables: Array<{ key: string; label: string }>
  default_template: string
}

export interface DealerPrinterInput {
  name: string
  vendor: string
  sn: string
  username?: string | null
  secret?: string | null
  clear_secret?: boolean
  paper_width?: number
  template?: string | null
  status?: 'enabled' | 'disabled'
  is_default?: boolean
}

export interface DealerPrintJob {
  id: string
  printer: { id: string; name: string } | null
  order_id: string | null
  order_no: string | null
  business_type: string
  source: string
  status: 'pending' | 'printed' | 'failed'
  attempts: number
  error_message: string | null
  content: string
  printed_at: string | null
  created_at: string
}

export interface DealerPrintJobList {
  items: DealerPrintJob[]
  pagination: { page: number; page_size: number; total: number; last_page: number }
}

export function listDealerPrinters() {
  return adminRequest<DealerPrinterList>('/admin/dealer-printers')
}

export function revealDealerPrinterSecret(id: string): Promise<RevealedSecrets> {
  return adminRequest<RevealedSecrets>(`/admin/dealer-printers/${encodeURIComponent(id)}/reveal`, {
    method: 'POST', body: JSON.stringify({}),
  })
}

export function createDealerPrinter(input: DealerPrinterInput) {
  return adminRequest<DealerPrinter>('/admin/dealer-printers', {
    method: 'POST', body: JSON.stringify(input),
  })
}

export function updateDealerPrinter(id: string, input: Partial<DealerPrinterInput>) {
  return adminRequest<DealerPrinter>(`/admin/dealer-printers/${encodeURIComponent(id)}`, {
    method: 'PUT', body: JSON.stringify(input),
  })
}

export function deleteDealerPrinter(id: string) {
  return adminRequest<{ id: string }>(`/admin/dealer-printers/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export function testDealerPrinter(id: string) {
  return adminRequest<{ ok: boolean; message: string; printer: DealerPrinter }>(`/admin/dealer-printers/${encodeURIComponent(id)}/test`, {
    method: 'POST', body: JSON.stringify({}),
  })
}

export function previewDealerPrinter(input: { template?: string | null; paper_width?: number }) {
  return adminRequest<{ content: string }>('/admin/dealer-printers/preview', {
    method: 'POST', body: JSON.stringify(input),
  })
}

export function listDealerPrintJobs(filters: { status?: string; order_no?: string; page?: number; page_size?: number } = {}) {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => { if (value) query.set(key, String(value)) })
  return adminRequest<DealerPrintJobList>(`/admin/dealer-print-jobs?${query}`)
}

export function reprintDealerPrintJob(id: string) {
  return adminRequest<DealerPrintJob>(`/admin/dealer-printer-jobs/${encodeURIComponent(id)}/reprint`, {
    method: 'POST', body: JSON.stringify({}),
  })
}

export function printDealerOrder(id: string) {
  return adminRequest<DealerPrintJob>(`/admin/dealer-orders/${encodeURIComponent(id)}/print`, {
    method: 'POST', body: JSON.stringify({}),
  })
}
