import { apiRequest, toQueryString } from '@/api/http'
import type { PurchaseMode } from '@/api/products'

export interface CardKeyZoneOption {
  purchase_mode: PurchaseMode
  cash_amount: number
  points: number
}

export interface CardKeyZoneItem {
  product_id: string
  product_name: string
  category_name: string | null
  cover_url: string | null
  sku_id: string
  sku_name: string
  specs: Record<string, string>
  image_file_public_id: string | null
  delivery_note: string | null
  available_count: number
  sold_out: boolean
  purchase_options: CardKeyZoneOption[]
}

export interface CardKeyZonePagination {
  page: number
  page_size: number
  total: number
  has_more: boolean
}

export function getCardKeyZone(params: { keyword?: string; page?: number; page_size?: number } = {}) {
  const qs = toQueryString({ keyword: params.keyword, page: params.page, page_size: params.page_size })
  return apiRequest<{ items: CardKeyZoneItem[]; pagination: CardKeyZonePagination }>({ path: `/card-key-zone${qs ? `?${qs}` : ''}` })
}
