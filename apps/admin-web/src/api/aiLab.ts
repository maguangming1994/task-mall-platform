import { adminRequest } from './admin'

export type AiLabCapabilityCode = 'copy' | 'image' | 'video'
export type AiLabCapabilityState = 'ready' | 'not_configured' | 'disabled'
export type AiLabTaskStatus = 'queued' | 'running' | 'finalizing' | 'succeeded' | 'failed' | 'canceled'
export type AiLabReviewStatus = 'none' | 'pending' | 'approved' | 'rejected'

export interface AiLabQuotaSnapshot {
  period: string
  limit: number
  bonus: number
  used: number
  reserved: number
  available: number
}

export interface AiLabTemplate {
  id: string
  capability: AiLabCapabilityCode
  code: string
  name: string
  description: string | null
  cover_url: string | null
  options: Record<string, unknown> | null
  version: number
  status: 'draft' | 'active' | 'archived'
  sort_weight: number
  system_prompt?: string | null
  prompt_template?: string
  negative_prompt?: string | null
  variables?: string[] | null
}

export interface AiLabCapability {
  code: AiLabCapabilityCode
  label: string
  status: AiLabCapabilityState
  enabled: boolean
  configured: boolean
  reason: string | null
  templates: AiLabTemplate[]
  quota: AiLabQuotaSnapshot
  limits: { max_prompt_chars: number; max_active: number }
}

export interface AiLabAsset {
  id: string
  kind: 'image' | 'video'
  mime_type: string
  size_bytes: number
  width: number | null
  height: number | null
  duration_ms: number | null
  review_status: AiLabReviewStatus
  ai_generated: boolean
  url: string
  expires_at: string | null
}

export interface AiLabTask {
  id: string
  capability: AiLabCapabilityCode
  stage: string | null
  status: AiLabTaskStatus
  progress: number
  title: string
  review_status: AiLabReviewStatus
  ai_generated: boolean
  quota_units: number
  estimated_cost_micros: number
  actual_cost_micros: number
  error_code: string | null
  error_message: string | null
  input: Record<string, unknown>
  result: {
    type: string
    content?: string
    disclosure?: string
    asset?: AiLabAsset | null
  } | null
  created_at: string | null
  finished_at: string | null
  prompt_snapshot?: string | null
  provider?: string | null
  provider_model?: string | null
  provider_task_id?: string | null
  assets?: AiLabAsset[]
  events?: Array<{
    from_status: string | null
    to_status: string
    source: string
    message: string
    created_at: string | null
  }>
}

export interface Pagination {
  page: number
  page_size: number
  total: number
  last_page: number
}

export interface Paginated<T> {
  items: T[]
  pagination: Pagination
}

export interface AiLabTaskFilters {
  capability?: string
  status?: string
  review_status?: string
  scope_type?: string
  store_id?: number
  owner_user_id?: number
  keyword?: string
  date_from?: string
  date_to?: string
  page?: number
  page_size?: number
}

const queryString = (params: Record<string, unknown>): string => {
  const query = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') query.set(key, String(value))
  })
  const suffix = query.toString()
  return suffix ? `?${suffix}` : ''
}

export async function getAiLabCapabilities() {
  return adminRequest<{
    ffmpeg_available: boolean
    capabilities: Array<Omit<AiLabCapability, 'templates' | 'quota' | 'limits'>>
  }>('/admin/ai-lab/capabilities')
}

export async function listAiLabTasks(filters: AiLabTaskFilters = {}) {
  return adminRequest<Paginated<AiLabTask>>(`/admin/ai-lab/tasks${queryString(filters as Record<string, unknown>)}`)
}

export async function getAiLabTask(id: string) {
  return adminRequest<AiLabTask>(`/admin/ai-lab/tasks/${encodeURIComponent(id)}`)
}

export async function retryAiLabTask(id: string) {
  return adminRequest<AiLabTask>(`/admin/ai-lab/tasks/${encodeURIComponent(id)}/retry`, { method: 'POST' })
}

export async function cancelAiLabTask(id: string) {
  return adminRequest<AiLabTask>(`/admin/ai-lab/tasks/${encodeURIComponent(id)}/cancel`, { method: 'POST' })
}

export async function listAiLabTemplates(filters: { capability?: string; status?: string } = {}) {
  return adminRequest<Paginated<AiLabTemplate>>(`/admin/ai-lab/templates${queryString(filters)}`)
}

export async function createAiLabTemplate(input: Partial<AiLabTemplate>) {
  return adminRequest<AiLabTemplate>('/admin/ai-lab/templates', {
    method: 'POST',
    body: JSON.stringify(input),
  })
}

export async function updateAiLabTemplate(id: string, input: Partial<AiLabTemplate>) {
  return adminRequest<AiLabTemplate>(`/admin/ai-lab/templates/${encodeURIComponent(id)}`, {
    method: 'PUT',
    body: JSON.stringify(input),
  })
}

export interface AiLabQuotaRow extends AiLabQuotaSnapshot {
  id: string
  scope_type: 'user' | 'store'
  scope_id: number
  capability: AiLabCapabilityCode
}

export async function listAiLabQuotas(filters: {
  scope_type?: string
  scope_id?: number
  capability?: string
  period?: string
  page?: number
  page_size?: number
} = {}) {
  return adminRequest<Paginated<AiLabQuotaRow>>(`/admin/ai-lab/quotas${queryString(filters)}`)
}

export async function updateAiLabQuota(
  id: string,
  input: { monthly_limit: number; bonus_units?: number; reason?: string },
) {
  return adminRequest<AiLabQuotaSnapshot>(`/admin/ai-lab/quotas/${encodeURIComponent(id)}`, {
    method: 'PUT',
    body: JSON.stringify(input),
  })
}

export interface AiLabUsageSummary {
  today_cost_micros: number
  month_cost_micros: number
  by_capability: Array<{ capability: string; tasks: number; cost_micros: number }>
}

export async function getAiLabUsage(params: { type?: string; page?: number; page_size?: number } = {}) {
  return adminRequest<
    {
      summary: AiLabUsageSummary
    } & Paginated<{
      id: string
      scope_type: string
      scope_id: number
      capability: string
      type: string
      units: number
      cost_micros: number
      reason: string | null
      created_at: string | null
    }>
  >(`/admin/ai-lab/usage${queryString(params)}`)
}

export interface AiLabReview {
  id: string
  status: AiLabReviewStatus
  risk_level: string
  rule_hits: string[]
  decision_reason: string | null
  reviewed_at: string | null
  created_at: string | null
  task: AiLabTask | null
  asset: AiLabAsset | null
}

export async function listAiLabReviews(filters: { status?: string; capability?: string } = {}) {
  return adminRequest<Paginated<AiLabReview>>(`/admin/ai-lab/reviews${queryString(filters)}`)
}

export async function decideAiLabReview(id: string, decision: 'approve' | 'reject', reason?: string) {
  return adminRequest<{ id: string; status: AiLabReviewStatus }>(
    `/admin/ai-lab/reviews/${encodeURIComponent(id)}/decision`,
    {
      method: 'POST',
      body: JSON.stringify({ decision, reason }),
    },
  )
}

export interface AiLabCreditPackage {
  id: string
  code: string
  name: string
  description: string | null
  price_cents: number
  credits: number
  bonus_credits: number
  total_credits: number
  validity_days: number
  status: 'active' | 'inactive'
  sort_weight: number
}

export interface AiLabCreditOrder {
  id: string
  buyer_scope_type: 'agent' | 'user'
  buyer_scope_id: number
  buyer_admin_id: number | null
  buyer: { scope_type: string; id: string; account: string | null; display_name: string | null; phone: string | null } | null
  package_code: string
  package_name: string
  price_cents: number
  credits: number
  bonus_credits: number
  total_credits: number
  status: 'pending_payment' | 'paid' | 'credited' | 'canceled' | 'refunded'
  payment_method: string
  payment_reference: string | null
  remark: string | null
  paid_at: string | null
  credited_at: string | null
  canceled_at: string | null
  created_at: string | null
}

export interface AiLabCreditAccount {
  id: string
  scope_type: 'agent' | 'store'
  scope_id: number
  balance: number
  reserved: number
  available: number
  total_purchased: number
  total_allocated_in: number
  total_allocated_out: number
  total_consumed: number
  updated_at: string | null
}

export interface AiLabCreditLedger {
  id: string
  scope_type: string
  scope_id: number
  type: string
  units: number
  balance_after: number
  task_id: number | null
  order_id: number | null
  allocation_id: number | null
  reason: string | null
  created_at: string | null
}

export async function listAiLabCreditPackages() {
  return adminRequest<{ items: AiLabCreditPackage[] }>('/admin/ai-lab/credit/packages')
}

export async function createAiLabCreditPackage(input: Partial<AiLabCreditPackage>) {
  return adminRequest<AiLabCreditPackage>('/admin/ai-lab/credit/packages', {
    method: 'POST',
    body: JSON.stringify(input),
  })
}

export async function updateAiLabCreditPackage(id: string, input: Partial<AiLabCreditPackage>) {
  return adminRequest<AiLabCreditPackage>(`/admin/ai-lab/credit/packages/${encodeURIComponent(id)}`, {
    method: 'PUT',
    body: JSON.stringify(input),
  })
}

export async function listAiLabCreditOrders(filters: { status?: string; keyword?: string; page?: number; page_size?: number } = {}) {
  return adminRequest<Paginated<AiLabCreditOrder>>(`/admin/ai-lab/credit/orders${queryString(filters)}`)
}

export async function createAiLabCreditOrder(packageCode: string, idempotencyKey: string, remark?: string) {
  return adminRequest<AiLabCreditOrder>('/admin/ai-lab/credit/orders', {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify({ package_code: packageCode, remark }),
  })
}

export async function cancelAiLabCreditOrder(id: string) {
  return adminRequest<AiLabCreditOrder>(`/admin/ai-lab/credit/orders/${encodeURIComponent(id)}/cancel`, {
    method: 'POST',
  })
}

export async function markAiLabCreditOrderPaid(id: string, input: { payment_reference?: string; remark?: string } = {}) {
  return adminRequest<AiLabCreditOrder>(`/admin/ai-lab/credit/orders/${encodeURIComponent(id)}/mark-paid`, {
    method: 'POST',
    body: JSON.stringify(input),
  })
}

export async function refundAiLabCreditOrder(id: string, reason: string) {
  return adminRequest<AiLabCreditOrder>(`/admin/ai-lab/credit/orders/${encodeURIComponent(id)}/refund`, {
    method: 'POST',
    body: JSON.stringify({ reason }),
  })
}

export async function listAiLabCreditAccounts(filters: { scope_type?: string; page?: number; page_size?: number } = {}) {
  return adminRequest<Paginated<AiLabCreditAccount>>(`/admin/ai-lab/credit/accounts${queryString(filters)}`)
}

export async function allocateAiLabCredits(input: {
  to_store_id: number
  units: number
  remark?: string
  from_admin_id?: number
}, idempotencyKey: string) {
  return adminRequest<{ id: string; from_admin_id: number; to_store_id: number; units: number; created_at: string | null }>(
    '/admin/ai-lab/credit/allocations',
    {
      method: 'POST',
      headers: { 'Idempotency-Key': idempotencyKey },
      body: JSON.stringify(input),
    },
  )
}

export async function listAiLabCreditLedger(filters: { type?: string; scope_type?: string; page?: number; page_size?: number } = {}) {
  return adminRequest<Paginated<AiLabCreditLedger>>(`/admin/ai-lab/credit/ledger${queryString(filters)}`)
}

export async function adjustAiLabCreditAccount(id: string, input: { units: number; reason: string }) {
  return adminRequest<AiLabCreditAccount>(`/admin/ai-lab/credit/accounts/${encodeURIComponent(id)}/adjust`, {
    method: 'POST',
    body: JSON.stringify(input),
  })
}

export async function listAiLabCreditStores() {
  return adminRequest<{ items: Array<{ id: number; public_id: string; name: string }> }>('/admin/ai-lab/credit/stores')
}

export const creditOrderStatusLabels: Record<string, string> = {
  pending_payment: '待支付',
  paid: '已支付',
  credited: '已入账',
  canceled: '已取消',
  refunded: '已退款',
}

export const creditLedgerTypeLabels: Record<string, string> = {
  purchase: '购买入账',
  reserve: '预占',
  consume: '生成消耗',
  refund: '失败退回',
  allocate_in: '分配转入',
  allocate_out: '分配转出',
  refund_order: '订单退款',
  adjust: '后台调整',
}

export const capabilityLabels: Record<string, string> = {
  copy: 'AI 文案',
  image: 'AI 图片',
  video: 'AI 视频',
}

export const taskStatusLabels: Record<string, string> = {
  queued: '排队中',
  running: '生成中',
  finalizing: '处理中',
  succeeded: '已完成',
  failed: '失败',
  canceled: '已取消',
}

export const reviewStatusLabels: Record<string, string> = {
  none: '未送审',
  pending: '待审核',
  approved: '已通过',
  rejected: '已驳回',
}

export const formatMicros = (micros: number): string => `¥${(micros / 1_000_000).toFixed(2)}`