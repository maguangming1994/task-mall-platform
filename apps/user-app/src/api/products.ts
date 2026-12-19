import { apiRequest, toQueryString } from '@/api/http'

export type PurchaseMode = 'cash' | 'points' | 'cash_points'
export interface PurchaseOption { id: string; purchase_mode: PurchaseMode; cash_amount: number; points: number; enabled: boolean; channels: string[] }
export interface CardKeyFieldPreview { key: string; label: string; is_sensitive: boolean }
export interface ProductSku { id: string; sku_code: string; name: string; specs: Record<string, string>; fulfillment_type: 'logistics' | 'no_logistics' | 'virtual_delivery'; stock: number; purchase_options: PurchaseOption[]; card_key_enabled?: boolean; card_key_delivery_note?: string | null; card_key_fields?: CardKeyFieldPreview[] | null }
export interface ProductCategory { id: string; name: string; slug: string; sort_order: number; product_count: number }
export interface MallProduct { sales_count?: number; id: string; name: string; subtitle: string | null; description: string; description_text?: string; cover_file_id: string | null; gallery_images: Array<{ url: string; alt?: string | null; sort_order: number }>; category: Pick<ProductCategory, 'id' | 'name'> | null; status: string; distribution_l1_bps: number; distribution_l2_bps: number; skus: ProductSku[]; favorited_by_me?: boolean }

export function listProductCategories() { return apiRequest<{ items: ProductCategory[] }>({ path: '/product-categories' }) }
export function listProducts(categoryId?: string, keyword?: string, sort?: 'hot') {
  const qs = toQueryString({ category_id: categoryId, keyword, sort })
  return apiRequest<{ items: MallProduct[] }>({ path: `/products${qs ? `?${qs}` : ''}` })
}
export function getProduct(id: string, token?: string) { return apiRequest<MallProduct>({ path: `/products/${id}`, accessToken: token }) }
