import { apiRequest, apiUrl } from '@/api/http'
import { buildQueryString } from '@/utils/query'

export type StoreStatus = 'pending' | 'active' | 'rejected' | 'suspended' | 'closed'
export type StoreProductStatus = 'draft' | 'on_sale' | 'off_shelf'
export type StoreSettlementStatus = 'pending' | 'confirmed' | 'paid'

export interface Pagination {
  page: number
  page_size: number
  total: number
  last_page: number
}

export interface StoreCredentialDocument {
  type: 'business_license' | 'food_license'
  url: string | null
  number: string | null
  expire_at: string | null
  expiring_soon: boolean
}

export interface StoreCredentials {
  business_license: StoreCredentialDocument
  food_license: StoreCredentialDocument
  environment_images: string[]
  has_business_license: boolean
  has_food_license: boolean
  has_environment: boolean
  is_complete: boolean
  expiring_soon: boolean
  updated_at: string | null
}

export interface StoreCredentialPayload {
  business_license_url?: string | null
  food_license_url?: string | null
  environment_images?: string[]
  license_no?: string | null
  license_expire_at?: string | null
  food_license_no?: string | null
  food_license_expire_at?: string | null
}

export interface StoreSummary {
  id: string
  name: string
  logo_url: string | null
  description: string | null
  tags: string[]
  is_recommended: boolean
  is_pinned: boolean
  is_good_store: boolean
  business_status: 'open' | 'resting'
  announcement: string | null
  contact_phone: string
  service_phone: string | null
  address: string | null
  business_hours: string | null
  is_open_now: boolean
  next_open_at: string | null
  preorder_available: boolean
  min_order_amount: number
  package_fee_amount: number
  delivery_fee_amount: number
  free_shipping_threshold: number | null
  delivery_minutes: number
  delivery_radius_meters: number
  support_delivery: boolean
  support_pickup: boolean
  rating_avg: number
  rating_count: number
  monthly_sales: number
  heat: number
  license_expiring: boolean
  product_count: number
  home_sections?: StoreHomeSection[]
  created_at: string | null
}

export interface StoreHomeSection {
  type: 'banner' | 'notice'
  title: string | null
  image_url: string | null
  link_url: string | null
  enabled: boolean
}

export interface StoreReview {
  id: string
  rating: number
  content: string | null
  images: string[]
  is_anonymous: boolean
  nickname: string
  avatar_url: string | null
  order_no: string | null
  reply_content: string | null
  replied_at: string | null
  status: 'visible' | 'hidden'
  created_at: string | null
}

export interface StoreActivity {
  id: string
  type: 'full_reduction' | 'new_customer' | 'pickup_discount'
  title: string
  threshold_amount: number
  discount_amount: number
  enabled?: boolean
  running?: boolean
  starts_at: string | null
  ends_at: string | null
}

export interface StoreCategoryRef {
  id: string
  name: string
}

export interface StoreProductCard {
  id: string
  name: string
  subtitle: string | null
  cover_url: string | null
  category: StoreCategoryRef | null
  price_from: number | null
  price_to: number | null
  original_price_from: number | null
  sku_count: number
  has_options: boolean
  default_sku_id: string | null
  sold_count: number
  available_quantity: number
}

export interface StoreSpecialProduct {
  id: string
  name: string
  subtitle: string | null
  cover_url: string | null
  special_price_amount: number
  original_price_amount: number | null
  sold_count: number
  available_quantity: number
  store: {
    id: string
    name: string
    logo_url: string | null
    business_status: 'open' | 'resting'
  } | null
}

export interface StoreSku {
  id: string
  name: string
  specs: Record<string, string>
  image_url: string | null
  fulfillment_type: 'logistics' | 'no_logistics' | 'virtual_delivery'
  card_key_enabled?: boolean
  card_key_copy_template?: string | null
  card_key_delivery_note?: string | null
  weight_grams: number | null
  cash_amount: number
  sale_cash_amount: number
  limit_per_order: number | null
  status: 'active' | 'inactive'
  version: number
  available_quantity: number
  on_hand_quantity: number
  reserved_quantity: number
  inventory_version: number
}

export interface StoreProductOption {
  name: string
  cash_amount: number
}

export interface StoreProductOptionGroup {
  name: string
  selection: 'single' | 'multi'
  min: number
  max: number
  options: StoreProductOption[]
}

export interface StoreProductDetail {
  id: string
  store: {
    id: string
    name: string
    logo_url: string | null
    contact_phone: string | null
    address: string | null
    business_hours: string | null
    rating_avg: number
    rating_count: number
    business_status: 'open' | 'resting'
    is_open_now: boolean
    next_open_at: string | null
    preorder_available: boolean
  } | null
  category: StoreCategoryRef | null
  name: string
  subtitle: string | null
  unit?: string | null
  package_fee_amount?: number
  tags?: string[]
  attributes?: StoreProductOptionGroup[]
  toppings?: StoreProductOptionGroup[]
  product_type?: number
  external_code?: string | null
  original_price_amount?: number | null
  member_price_amount?: number | null
  purchase_price_amount?: number | null
  markup_amount?: number
  is_hot?: boolean
  sort_weight?: number
  description: string | null
  cover_url: string | null
  gallery_images: string[]
  status: StoreProductStatus
  sold_count: number
  admin_off_shelf_reason: string | null
  version: number
  distribution_l1_bps: number
  distribution_l2_bps: number
  published_at: string | null
  off_shelf_at: string | null
  created_at: string | null
  skus: StoreSku[]
}

export interface StoreProductImportError {
  row: number
  message: string
}

export interface StoreProductImportResult {
  created_count: number
  updated_count: number
  failed_count: number
  errors: StoreProductImportError[]
  items: Array<{ id: string; name: string; action: 'created' | 'updated' }>
}

export interface StoreProductBatchPayload {
  operation: 'add_toppings' | 'add_attributes' | 'update_price'
  group?: StoreProductOptionGroup
  price_mode?: 'set' | 'delta' | 'percent'
  price_direction?: 'increase' | 'decrease'
  price_value?: number
}

export interface StoreProductBatchResult {
  updated_count: number
  updated_sku_count: number
  operation: string
}

export interface MyStore {
  id: string
  name: string
  logo_url: string | null
  description: string | null
  status: StoreStatus
  role: 'owner' | 'manager' | 'staff' | 'cashier' | 'finance'
  role_label: string
  is_owner: boolean
  reject_reason: string | null
  contact_phone: string
  address: string | null
  business_hours: string | null
  applied_at: string | null
  reviewed_at: string | null
  created_at: string | null
}

export interface StoreCampus {
  campus_id: string
  campus_name: string
  status: 'active' | 'disabled'
  is_primary: boolean
}

export interface StoreProfile {
  id: string
  name: string
  logo_url: string | null
  description: string | null
  contact_phone: string
  address: string | null
  business_hours: string | null
  status: StoreStatus
  reject_reason: string | null
  commission_rate_bps: number
  shipping_fee_amount: number
  package_fee_amount: number
  free_shipping_threshold: number | null
  delivery_radius_meters?: number
  low_stock_threshold?: number
  latitude?: number | null
  longitude?: number | null
  license_no?: string | null
  license_expire_at?: string | null
  food_license_no?: string | null
  food_license_expire_at?: string | null
  business_license_url?: string | null
  food_license_url?: string | null
  environment_images?: string[]
  credentials_updated_at?: string | null
  applied_at: string | null
  reviewed_at: string | null
  created_at: string | null
  campuses: StoreCampus[]
}

export interface StoreManagerProfile {
  store: StoreProfile
  member: {
    id: string
    role: 'owner' | 'manager' | 'staff' | 'cashier' | 'finance'
    role_label: string
    can_manage: boolean
    nickname: string | null
    avatar_url: string | null
    joined_at: string | null
  }
}

export interface StoreManagerSession {
  access_token: string
  token_type: string
  expires_in: number
  expires_at: string
  store: StoreProfile
  member: StoreManagerProfile['member']
}

export interface StoreOverview {
  store: { id: string; name: string; logo_url: string | null; status: StoreStatus; commission_rate_bps: number }
  today: { paid_order_count: number; revenue_amount: number }
  pending_fulfillment_count: number
  product_counts: { total: number; on_sale: number; draft: number; off_shelf: number }
  low_stock_sku_count: number
  low_stock_items?: Array<{ sku_id: string | null; product_name: string | null; available_quantity: number }>
  trend_7d?: Array<{ date: string; paid_order_count: number; revenue_amount: number }>
  top_products?: Array<{ product_name: string; quantity: number; cash_amount: number }>
  pending_refund_count?: number
  awaiting_pickup_count?: number
  unbilled: { item_count: number; goods_amount: number; package_fee_amount: number; packing_fee_amount: number; fee_discount_amount: number; fee_refunded_amount: number; gross_amount: number; refunded_amount: number; commission_amount: number; distribution_amount: number; net_amount: number }
}

export interface StoreInventoryItem {
  sku_id: string
  sku_name: string
  specs: Record<string, string>
  product_id: string
  product_name: string
  on_hand_quantity: number
  reserved_quantity: number
  available_quantity: number
  version: number
  low_stock: boolean
}

export interface StoreOrderItemView {
  id: string
  product_name: string
  sku_name: string
  sku_description: string
  options?: Array<{ type: 'attribute' | 'topping'; group_name: string; selection: 'single' | 'multi'; option: string; cash_amount: number }>
  image_file_public_id: string | null
  quantity: number
  unit_cash_amount: number
  packing_fee_amount: number
  package_fee_amount: number
  paid_cash_amount: number
  refunded_cash_amount: number
  refunded_quantity: number
  fulfillment_type: string
}

export interface StoreOrderDeliveryView {
  id: string
  status: string
  status_label: string
  rider_name: string | null
  rider_phone: string | null
  last_event_at: string | null
}

export interface StoreOrderView {
  id: string
  order_no: string
  status: string
  status_label?: string
  fulfillment_stage?: { code: string; label: string }
  delivery?: StoreOrderDeliveryView | null
  fulfillment_type: string
  store_fulfillment_mode: string | null
  pickup_code: string | null
  pickup_verified_at: string | null
  is_preorder: boolean
  preorder_ready_at: string | null
  created_at: string | null
  paid_at: string | null
  shipped_at: string | null
  completed_at: string | null
  store_gross_amount: number
  store_refunded_amount: number
  package_fee_amount: number
  packing_fee_amount: number
  shipping_amount: number
  items: StoreOrderItemView[]
}

export interface StoreSettlementView {
  id: string
  batch_no: string
  store: { id: string; name: string } | null
  campus_id: string | null
  campus_name: string | null
  period_start: string
  period_end: string
  goods_amount: number
  package_fee_amount: number
  packing_fee_amount: number
  fee_discount_amount: number
  fee_refunded_amount: number
  gross_amount: number
  refunded_amount: number
  commission_amount: number
  distribution_amount: number
  net_amount: number
  item_count: number
  status: StoreSettlementStatus
  remark: string | null
  confirmed_at: string | null
  paid_at: string | null
  payment_reminded_at?: string | null
  created_at: string | null
}

export interface StoreMemberView {
  id: string
  role: 'owner' | 'manager' | 'staff' | 'cashier' | 'finance'
  role_label: string
  status: 'active' | 'disabled'
  nickname: string | null
  avatar_url: string | null
  phone_masked: string | null
  joined_at: string | null
}

export interface StoreProductInput {
  name: string
  subtitle?: string | null
  description?: string | null
  cover_url?: string | null
  gallery_images?: string[]
  category_id?: string | null
  status?: StoreProductStatus
  version?: number
  distribution_l1_bps?: number
  distribution_l2_bps?: number
  skus: Array<{
    id?: string
    name: string
    specs?: Record<string, string>
    image_url?: string | null
    fulfillment_type: 'logistics' | 'no_logistics' | 'virtual_delivery'
    card_key_enabled?: boolean
    card_key_copy_template?: string | null
    card_key_delivery_note?: string | null
    weight_grams?: number | null
    cash_amount: number
    limit_per_order?: number | null
    stock_quantity?: number | null
    status?: 'active' | 'inactive'
  }>
}

export function listStores(params: { keyword?: string; recommended?: boolean; sort?: 'default' | 'sales' | 'rating'; page?: number; page_size?: number } = {}) {
  return apiRequest<{ items: StoreSummary[]; pagination: Pagination }>({ path: `/stores?${buildQueryString(params)}` })
}

export function getStore(storeId: string) {
  return apiRequest<StoreSummary & { categories: StoreCategoryRef[]; products: StoreProductCard[]; reviews: StoreReview[]; activities: StoreActivity[]; credentials: StoreCredentials }>({ path: `/stores/${storeId}` })
}

export function listSpecialProducts(params: { limit?: number; keyword?: string } = {}) {
  return apiRequest<{ items: StoreSpecialProduct[] }>({ path: `/store-specials?${buildQueryString(params)}` })
}

export function listStoreReviews(storeId: string, params: { rating?: number; page?: number; page_size?: number } = {}) {
  return apiRequest<{ items: StoreReview[]; summary: { rating_avg: number; rating_count: number }; pagination: Pagination }>({ path: `/stores/${storeId}/reviews?${buildQueryString(params)}` })
}

export function getManagerHomeSections(managerToken: string) {
  return apiRequest<{ sections: StoreHomeSection[]; types: Array<{ value: string; label: string }> }>({
    path: '/store-manager/home-sections',
    accessToken: managerToken,
  })
}

export function saveManagerHomeSections(managerToken: string, sections: StoreHomeSection[]) {
  return apiRequest<{ sections: StoreHomeSection[] }>({
    path: '/store-manager/home-sections',
    method: 'PUT',
    data: { sections },
    accessToken: managerToken,
  })
}

export function listManagerReviews(managerToken: string, params: { status?: string; rating?: number; page?: number; page_size?: number } = {}) {
  return apiRequest<{ items: StoreReview[]; summary: { rating_avg: number; rating_count: number }; pagination: Pagination }>({
    path: `/store-manager/reviews?${buildQueryString(params)}`,
    accessToken: managerToken,
  })
}

export function replyManagerReview(managerToken: string, reviewId: string, content: string) {
  return apiRequest<StoreReview>({
    path: `/store-manager/reviews/${reviewId}/reply`,
    method: 'POST',
    data: { content },
    accessToken: managerToken,
  })
}

export interface StorePrinterView {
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
  created_at: string | null
}

export interface StorePrinterPayload {
  [key: string]: unknown
  name: string
  vendor: string
  sn: string
  username?: string | null
  secret?: string | null
  paper_width?: number
  template?: string | null
  is_default?: boolean
  status?: 'enabled' | 'disabled'
}

export function listManagerPrinters(managerToken: string) {
  return apiRequest<{ items: StorePrinterView[]; vendors: Array<{ code: string; label: string; ready: boolean }>; default_template: string }>({
    path: '/store-manager/printers',
    accessToken: managerToken,
  })
}

export function createManagerPrinter(managerToken: string, payload: StorePrinterPayload) {
  return apiRequest<StorePrinterView>({ path: '/store-manager/printers', method: 'POST', data: payload, accessToken: managerToken })
}

export function updateManagerPrinter(managerToken: string, printerId: string, payload: Partial<StorePrinterPayload> & { clear_secret?: boolean }) {
  return apiRequest<StorePrinterView>({ path: `/store-manager/printers/${printerId}`, method: 'PUT', data: payload, accessToken: managerToken })
}

export function deleteManagerPrinter(managerToken: string, printerId: string) {
  return apiRequest<null>({ path: `/store-manager/printers/${printerId}`, method: 'DELETE', accessToken: managerToken })
}

export function testManagerPrinter(managerToken: string, printerId: string) {
  return apiRequest<{ ok: boolean; message: string; printer: StorePrinterView }>({
    path: `/store-manager/printers/${printerId}/test`,
    method: 'POST',
    accessToken: managerToken,
  })
}

export function printManagerOrder(managerToken: string, orderId: string) {
  return apiRequest<{ id: string; status: string; content: string }>({
    path: `/store-manager/orders/${orderId}/print`,
    method: 'POST',
    accessToken: managerToken,
  })
}

export interface StorePrintJobView {
  id: string
  printer: { id: string; name: string } | null
  order_id: string | null
  order_no: string | null
  status: 'pending' | 'printed' | 'failed'
  attempts: number
  error_message: string | null
  content: string
  printed_at: string | null
  created_at: string | null
}

export function listManagerPrintJobs(managerToken: string, params: { status?: string; page?: number; page_size?: number } = {}) {
  return apiRequest<{ items: StorePrintJobView[]; pagination: Pagination }>({
    path: `/store-manager/print-jobs?${buildQueryString(params)}`,
    accessToken: managerToken,
  })
}

export function retryManagerPrintJob(managerToken: string, jobId: string) {
  return apiRequest<StorePrintJobView>({
    path: `/store-manager/print-jobs/${jobId}/retry`,
    method: 'POST',
    accessToken: managerToken,
  })
}

export interface StoreActivityPayload {
  [key: string]: unknown
  type: 'full_reduction' | 'new_customer' | 'pickup_discount'
  title: string
  threshold_amount?: number
  discount_amount: number
  enabled?: boolean
  starts_at?: string | null
  ends_at?: string | null
}

export function listManagerActivities(managerToken: string) {
  return apiRequest<{ items: StoreActivity[] }>({ path: '/store-manager/activities', accessToken: managerToken })
}

export function createManagerActivity(managerToken: string, payload: StoreActivityPayload) {
  return apiRequest<StoreActivity>({ path: '/store-manager/activities', method: 'POST', data: payload, accessToken: managerToken })
}

export function updateManagerActivity(managerToken: string, activityId: string, payload: StoreActivityPayload) {
  return apiRequest<StoreActivity>({ path: `/store-manager/activities/${activityId}`, method: 'PUT', data: payload, accessToken: managerToken })
}

export function deleteManagerActivity(managerToken: string, activityId: string) {
  return apiRequest<null>({ path: `/store-manager/activities/${activityId}`, method: 'DELETE', accessToken: managerToken })
}

export function listStoreActivities(storeId: string) {
  return apiRequest<{ items: StoreActivity[] }>({ path: `/stores/${storeId}/activities` })
}

export function createStoreReview(accessToken: string, payload: { store_id: string; order_item_id: string; rating: number; content?: string; images?: string[]; is_anonymous?: boolean }) {
  return apiRequest<StoreReview>({ path: '/store-reviews', method: 'POST', data: payload, accessToken })
}

export function uploadStoreReviewImage(accessToken: string, filePath: string) {
  return new Promise<{ url: string }>((resolve, reject) => {
    uni.uploadFile({
      url: apiUrl('/store-reviews/images'),
      filePath,
      name: 'file',
      header: { Authorization: `Bearer ${accessToken}` },
      success(response) {
        try {
          const payload = JSON.parse(response.data) as { data?: { url?: string }; message?: string }
          if (response.statusCode >= 200 && response.statusCode < 300 && payload.data?.url) {
            resolve({ url: payload.data.url })
            return
          }
          reject(new Error(payload.message || '图片上传失败'))
        } catch {
          reject(new Error('图片上传失败'))
        }
      },
      fail(error) {
        reject(new Error(error.errMsg || '图片上传失败'))
      },
    })
  })
}

export function listStoreProducts(storeId: string, params: { category_id?: string; keyword?: string; page?: number; page_size?: number } = {}) {
  return apiRequest<{ items: StoreProductCard[]; pagination: Pagination }>({ path: `/stores/${storeId}/products?${buildQueryString(params)}` })
}

export function getStoreProduct(productId: string) {
  return apiRequest<StoreProductDetail>({ path: `/store-products/${productId}` })
}

export function listMyStores(token: string) {
  return apiRequest<{ items: MyStore[]; owner_store_limit: number }>({ path: '/me/stores', accessToken: token })
}

export function applyStore(token: string, payload: {
  name: string
  contact_phone: string
  description?: string
  address?: string
  business_hours?: string
  logo_url?: string | null
}) {
  return apiRequest<MyStore>({ path: '/me/stores', method: 'POST', data: payload, accessToken: token })
}

export function updateMyStore(token: string, storeId: string, payload: Record<string, unknown>) {
  return apiRequest<MyStore>({ path: `/me/stores/${storeId}`, method: 'PUT', data: payload, accessToken: token })
}

export function resubmitStore(token: string, storeId: string) {
  return apiRequest<MyStore>({ path: `/me/stores/${storeId}/resubmit`, method: 'POST', accessToken: token })
}

export function openStoreManagerSession(token: string, storeId: string) {
  return apiRequest<StoreManagerSession>({ path: `/me/stores/${storeId}/manager-session`, method: 'POST', accessToken: token })
}

export function getStoreManagerProfile(managerToken: string) {
  return apiRequest<StoreManagerProfile>({ path: '/store-manager/profile', accessToken: managerToken })
}

export function closeStoreManagerSession(managerToken: string) {
  return apiRequest<{ revoked: boolean }>({ path: '/store-manager/session', method: 'DELETE', accessToken: managerToken })
}

export function getStoreOverview(managerToken: string, campusId?: string) {
  return apiRequest<StoreOverview>({
    path: `/store-manager/overview?${buildQueryString({ campus_id: campusId })}`,
    accessToken: managerToken,
  })
}

export function listStoreCategories(managerToken: string) {
  return apiRequest<{ items: Array<StoreCategoryRef & { sort_order: number; product_count: number }> }>({
    path: '/store-manager/categories', accessToken: managerToken,
  })
}

export function createStoreCategory(managerToken: string, payload: { name: string; sort_order?: number }) {
  return apiRequest<StoreCategoryRef>({ path: '/store-manager/categories', method: 'POST', data: payload, accessToken: managerToken })
}

export function deleteStoreCategory(managerToken: string, categoryId: string) {
  return apiRequest<null>({ path: `/store-manager/categories/${categoryId}`, method: 'DELETE', accessToken: managerToken })
}

export interface CloudProductSku {
  id: string
  name: string
  specs: Record<string, string>
  image_url: string | null
  fulfillment_type: 'logistics' | 'no_logistics'
  weight_grams: number | null
  suggested_cash_amount: number
  status: 'active' | 'inactive'
}

export interface CloudProductItem {
  id: string
  name: string
  subtitle: string | null
  description: string | null
  category: string | null
  cover_url: string | null
  gallery_images: string[]
  status: 'draft' | 'published' | 'archived'
  sort_weight: number
  version: number
  skus: CloudProductSku[]
  imported_product_id?: string | null
  imported_at?: string | null
}

export function listManagerCloudProducts(managerToken: string, params: { keyword?: string; category?: string; page?: number; page_size?: number } = {}) {
  return apiRequest<{ items: CloudProductItem[]; pagination: Pagination }>({
    path: `/store-manager/cloud-products?${buildQueryString(params)}`, accessToken: managerToken,
  })
}

export function importManagerCloudProduct(managerToken: string, cloudProductId: string, campusId?: string) {
  return apiRequest<StoreProductDetail>({
    path: `/store-manager/cloud-products/${cloudProductId}/import`,
    method: 'POST',
    data: campusId ? { campus_id: campusId } : {},
    accessToken: managerToken,
  })
}

export function listManagerProducts(managerToken: string, params: { status?: string; keyword?: string; campus_id?: string; page?: number; page_size?: number } = {}) {
  return apiRequest<{ items: StoreProductDetail[]; pagination: Pagination }>({
    path: `/store-manager/products?${buildQueryString(params)}`, accessToken: managerToken,
  })
}

export function getManagerProduct(managerToken: string, productId: string, campusId?: string) {
  return apiRequest<StoreProductDetail>({
    path: `/store-manager/products/${productId}?${buildQueryString({ campus_id: campusId })}`,
    accessToken: managerToken,
  })
}

export function createManagerProduct(managerToken: string, payload: StoreProductInput, campusId?: string) {
  return apiRequest<StoreProductDetail>({
    path: '/store-manager/products',
    method: 'POST',
    data: { ...payload, ...(campusId ? { campus_id: campusId } : {}) },
    accessToken: managerToken,
  })
}

export function updateManagerProduct(managerToken: string, productId: string, payload: StoreProductInput, campusId?: string) {
  return apiRequest<StoreProductDetail>({
    path: `/store-manager/products/${productId}`,
    method: 'PUT',
    data: { ...payload, ...(campusId ? { campus_id: campusId } : {}) },
    accessToken: managerToken,
  })
}

export function updateManagerProductStatus(managerToken: string, productId: string, action: 'publish' | 'off_shelf', campusId?: string) {
  return apiRequest<StoreProductDetail>({
    path: `/store-manager/products/${productId}/status`,
    method: 'POST',
    data: { action, ...(campusId ? { campus_id: campusId } : {}) },
    accessToken: managerToken,
  })
}

export function deleteManagerProduct(managerToken: string, productId: string, campusId?: string) {
  return apiRequest<{ deleted: boolean }>({
    path: `/store-manager/products/${productId}`,
    method: 'DELETE',
    accessToken: managerToken,
    ...(campusId ? { data: { campus_id: campusId } } : {}),
  })
}

export function managerProductImportTemplateUrl(format: 'xlsx' | 'csv' = 'xlsx') {
  return apiUrl(`/store-manager/products/import-template?format=${format}`)
}

export function importManagerProducts(
  managerToken: string,
  filePath: string,
  options: { campusId?: string; publish?: boolean } = {},
) {
  return new Promise<StoreProductImportResult>((resolve, reject) => {
    uni.uploadFile({
      url: apiUrl('/store-manager/products/import'),
      filePath,
      name: 'file',
      header: { Authorization: `Bearer ${managerToken}` },
      formData: {
        publish: options.publish ? '1' : '0',
        ...(options.campusId ? { campus_id: options.campusId } : {}),
      },
      success(response) {
        try {
          const payload = JSON.parse(response.data) as { data?: StoreProductImportResult; message?: string }
          if (response.statusCode >= 200 && response.statusCode < 300 && payload.data) {
            resolve(payload.data)
            return
          }
          reject(new Error(payload.message || '商品导入失败'))
        } catch {
          reject(new Error('商品导入失败'))
        }
      },
      fail(error) {
        reject(new Error(error.errMsg || '商品导入失败'))
      },
    })
  })
}

export function batchManagerProducts(managerToken: string, productIds: string[], payload: StoreProductBatchPayload, campusId?: string) {
  return apiRequest<StoreProductBatchResult>({
    path: '/store-manager/products/batch',
    method: 'POST',
    data: { product_ids: productIds, ...payload, ...(campusId ? { campus_id: campusId } : {}) },
    accessToken: managerToken,
  })
}

export function listManagerInventory(managerToken: string, params: { keyword?: string; low_stock?: boolean; campus_id?: string; page?: number; page_size?: number } = {}) {
  return apiRequest<{ items: StoreInventoryItem[]; pagination: Pagination }>({
    path: `/store-manager/inventory?${buildQueryString(params)}`, accessToken: managerToken,
  })
}

export function adjustManagerInventory(
  managerToken: string,
  skuId: string,
  payload: { action: 'increase' | 'decrease' | 'set'; quantity: number; version: number; reason?: string },
  campusId?: string,
) {
  return apiRequest<StoreInventoryItem>({
    path: `/store-manager/inventory/${skuId}/adjust`,
    method: 'POST',
    data: { ...payload, ...(campusId ? { campus_id: campusId } : {}) },
    accessToken: managerToken,
    headers: { 'Idempotency-Key': `store-inventory-${skuId}-${campusId ? `${campusId}-` : ''}${payload.action}-${payload.quantity}-${payload.version}` },
  })
}

export function listManagerOrders(managerToken: string, params: { status?: string; keyword?: string; preorder?: boolean; campus_id?: string; page?: number; page_size?: number } = {}) {
  return apiRequest<{ items: StoreOrderView[]; pagination: Pagination }>({
    path: `/store-manager/orders?${buildQueryString(params)}`, accessToken: managerToken,
  })
}

export function cancelManagerOrder(managerToken: string, orderId: string, reason: string, campusId?: string) {
  return apiRequest<StoreOrderView>({
    path: `/store-manager/orders/${orderId}/cancel?${buildQueryString({ campus_id: campusId })}`,
    method: 'POST',
    data: { reason },
    accessToken: managerToken,
  })
}

export function verifyManagerPickup(managerToken: string, orderId: string, pickupCode: string, campusId?: string) {
  return apiRequest<StoreOrderView>({
    path: `/store-manager/orders/${orderId}/verify-pickup?${buildQueryString({ campus_id: campusId })}`,
    method: 'POST',
    data: { pickup_code: pickupCode },
    accessToken: managerToken,
  })
}

export function getManagerOrder(managerToken: string, orderId: string, campusId?: string) {
  return apiRequest<StoreOrderView>({
    path: `/store-manager/orders/${orderId}?${buildQueryString({ campus_id: campusId })}`,
    accessToken: managerToken,
  })
}

export interface StoreRefundView {
  id: string
  refund_no: string
  order_id: string | null
  order_no: string | null
  service_type: string
  status: string
  description: string | null
  review_note: string | null
  store_refund_cash_amount: number
  store_refund_quantity: number
  store_items: Array<{ product_name: string; sku_name: string; quantity: number }>
  created_at: string | null
  completed_at: string | null
}

export function listManagerRefunds(managerToken: string, params: { status?: string; campus_id?: string; page?: number; page_size?: number } = {}) {
  return apiRequest<{ items: StoreRefundView[]; pagination: Pagination }>({
    path: `/store-manager/refunds?${buildQueryString(params)}`,
    accessToken: managerToken,
  })
}

export function listManagerSettlements(managerToken: string, params: { status?: string; campus_id?: string; page?: number; page_size?: number } = {}) {
  return apiRequest<{
    items: StoreSettlementView[]
    unbilled: { item_count: number; goods_amount: number; package_fee_amount: number; packing_fee_amount: number; fee_discount_amount: number; fee_refunded_amount: number; gross_amount: number; refunded_amount: number; commission_amount: number; distribution_amount: number; net_amount: number }
    pagination: Pagination
  }>({ path: `/store-manager/settlements?${buildQueryString(params)}`, accessToken: managerToken })
}

export function getManagerSettlement(managerToken: string, settlementId: string) {
  return apiRequest<StoreSettlementView & { items: Array<{ order_item_id: number; order_id: number; order_no: string | null; product_name: string | null; sku_name: string | null; quantity: number; goods_amount: number; package_fee_amount: number; packing_fee_amount: number; fee_discount_amount: number; fee_refunded_amount: number; gross_amount: number; refunded_amount: number; commission_amount: number; distribution_amount: number; net_amount: number }> }>(
    { path: `/store-manager/settlements/${settlementId}`, accessToken: managerToken },
  )
}

export function remindManagerSettlement(managerToken: string, settlementId: string) {
  return apiRequest<StoreSettlementView>({ path: `/store-manager/settlements/${settlementId}/remind`, method: 'POST', accessToken: managerToken })
}

export function listStoreMembers(managerToken: string) {
  return apiRequest<{ items: StoreMemberView[] }>({ path: '/store-manager/members', accessToken: managerToken })
}

export function addStoreMember(managerToken: string, payload: { phone: string; role?: 'manager' | 'staff' | 'cashier' | 'finance' }) {
  return apiRequest<StoreMemberView>({ path: '/store-manager/members', method: 'POST', data: payload, accessToken: managerToken })
}

export function removeStoreMember(managerToken: string, memberId: string) {
  return apiRequest<null>({ path: `/store-manager/members/${memberId}`, method: 'DELETE', accessToken: managerToken })
}

export function updateManagerStore(managerToken: string, payload: Record<string, unknown>) {
  return apiRequest<StoreProfile>({ path: '/store-manager/store', method: 'PUT', data: payload, accessToken: managerToken })
}

export function updateManagerStoreCredentials(managerToken: string, payload: StoreCredentialPayload) {
  return apiRequest<StoreCredentials>({ path: '/store-manager/store/credentials', method: 'PUT', data: { ...payload }, accessToken: managerToken })
}

export function uploadStoreImage(managerToken: string, filePath: string) {
  return new Promise<{ url: string }>((resolve, reject) => {
    uni.uploadFile({
      url: apiUrl('/store-manager/media/assets/upload'),
      filePath,
      name: 'file',
      header: { Authorization: `Bearer ${managerToken}` },
      success(response) {
        try {
          const payload = JSON.parse(response.data) as { data?: { url?: string }; message?: string }
          if (response.statusCode >= 200 && response.statusCode < 300 && payload.data?.url) {
            resolve({ url: payload.data.url })
            return
          }
          reject(new Error(payload.message || '图片上传失败'))
        } catch {
          reject(new Error('图片上传失败'))
        }
      },
      fail(error) {
        reject(new Error(error.errMsg || '图片上传失败'))
      },
    })
  })
}

export const storeStatusLabel = (status: StoreStatus | string) => {
  switch (status) {
    case 'pending': return '待审核'
    case 'active': return '营业中'
    case 'rejected': return '已驳回'
    case 'suspended': return '已暂停'
    case 'closed': return '已关闭'
    default: return status
  }
}

export const storeProductStatusLabel = (status: StoreProductStatus | string) => {
  switch (status) {
    case 'draft': return '草稿'
    case 'on_sale': return '在售'
    case 'off_shelf': return '已下架'
    default: return status
  }
}

export const storeOrderStatusLabel = (status: string) => {
  switch (status) {
    case 'pending_payment': return '待支付'
    case 'pending_fulfillment': return '待发货/待履约'
    case 'fulfilled': return '已交付'
    case 'partially_refunded': return '部分退款'
    case 'refund_processing': return '退款处理中'
    case 'completed': return '已完成'
    case 'cancelled': return '已取消'
    case 'refunded': return '已退款'
    default: return status
  }
}

export const storeSettlementStatusLabel = (status: StoreSettlementStatus | string) => {
  switch (status) {
    case 'pending': return '待确认'
    case 'confirmed': return '已确认'
    case 'paid': return '已打款'
    default: return status
  }
}
