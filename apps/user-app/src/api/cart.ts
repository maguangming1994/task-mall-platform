import { apiRequest } from '@/api/http'
import type { PurchaseMode } from './products'

export interface CartSelectedOption { type: 'attribute' | 'topping'; group_name: string; selection: 'single' | 'multi'; option: string; cash_amount: number }
export interface CartOptionSelection { name: string; options: string[] }
export interface CartItem { id: string; source?: 'platform' | 'store'; store?: { id: string; name: string; logo_url: string | null; support_pickup?: boolean } | null; product_id: string; product_name: string; image_url?: string | null; sku_id: string; sku_name: string; specs: Record<string, string>; fulfillment_type: string; purchase_mode: PurchaseMode; quantity: number; selected: boolean; unit_cash_amount: number | null; unit_points: number | null; base_cash_amount?: number; original_cash_amount?: number; packing_fee_amount?: number; options?: CartSelectedOption[]; options_text?: string; options_amount?: number; has_options?: boolean; available_quantity: number; valid: boolean; invalid_reason: string | null }
export interface Cart { items: CartItem[]; summary: { item_count: number; selected_quantity: number; all_valid: boolean } }
export interface ShippingQuote { shipping_cash_amount: number; cash_only: true; groups: Array<{ template_id: string; shipping_cash_amount: number; remote_surcharge_amount: number; free_rule: Record<string, unknown> | null }> }

export function getCart(token: string) { return apiRequest<Cart>({ path: '/cart', accessToken: token }) }
export function addCartItem(token: string, skuId: string, purchaseMode: PurchaseMode, quantity = 1, attributes: CartOptionSelection[] = [], toppings: CartOptionSelection[] = []) {
  return apiRequest<Cart>({ path: '/cart/items', method: 'POST', accessToken: token, data: { sku_id: skuId, purchase_mode: purchaseMode, quantity, attributes, toppings } })
}
export function optionSelections(item: CartItem, type: 'attribute' | 'topping'): CartOptionSelection[] {
  const groups: Record<string, string[]> = {}
  for (const option of item.options || []) {
    if (option.type !== type) continue
    ;(groups[option.group_name] ||= []).push(option.option)
  }
  return Object.entries(groups).map(([name, options]) => ({ name, options }))
}
export function updateCartItem(token: string, id: string, data: { quantity?: number; selected?: boolean; attributes?: CartOptionSelection[]; toppings?: CartOptionSelection[] }) { return apiRequest<Cart>({ path: `/cart/items/${id}`, method: 'PUT', accessToken: token, data }) }
export function deleteCartItem(token: string, id: string) { return apiRequest<void>({ path: `/cart/items/${id}`, method: 'DELETE', accessToken: token }) }
export function quoteShipping(token: string, addressId: string) { return apiRequest<ShippingQuote>({ path: '/shipping/quote', method: 'POST', accessToken: token, data: { address_id: addressId } }) }
