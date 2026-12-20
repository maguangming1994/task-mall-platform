import { apiRequest, apiUrl } from './http'
import { useAuthStore } from '@/stores/auth'
import { getStoreSession } from '@/utils/storeSession'

export type AiLabScope = 'user' | 'store'
export type AiLabCapability = 'copy' | 'image' | 'video'
export type AiLabTaskStatus = 'queued' | 'running' | 'finalizing' | 'succeeded' | 'failed' | 'canceled'

export interface AiLabQuota {
  period: string
  limit: number
  bonus: number
  used: number
  reserved: number
  available: number
}

export interface AiLabTemplate {
  id: string
  capability: AiLabCapability
  code: string
  name: string
  description: string | null
  cover_url: string | null
  options: Record<string, unknown> | null
  version: number
  status: string
  sort_weight: number
}

export interface AiLabCapabilityItem {
  code: AiLabCapability
  label: string
  status: 'ready' | 'not_configured' | 'disabled'
  enabled: boolean
  configured: boolean
  reason: string | null
  templates: AiLabTemplate[]
  quota: AiLabQuota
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
  review_status: string
  ai_generated: boolean
  url: string
}

export interface AiLabTask {
  id: string
  capability: AiLabCapability
  stage: string | null
  status: AiLabTaskStatus
  progress: number
  title: string
  review_status: string
  ai_generated: boolean
  quota_units: number
  billing_refunded?: boolean
  billing_mode?: 'free_quota' | 'credit' | 'admin_free'
  credit_units?: number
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
  assets?: AiLabAsset[]
  events?: Array<{ to_status: string; source: string; message: string; created_at: string | null }>
}

export interface AiLabCatalog {
  scope: { type: AiLabScope; id: number }
  capabilities: AiLabCapabilityItem[]
  credits: { balance: number; reserved: number; available: number } | null
  credit_prices: {
    copy: number
    image: number
    video_base_5s: number
    resolution_multiplier: Record<string, number>
  }
  recent_tasks: AiLabTask[]
  active_task: AiLabTask | null
}

function context(scope: AiLabScope): { prefix: string; token: string } {
  if (scope === 'store') {
    const session = getStoreSession()
    if (!session?.token) throw new Error('门店登录已失效，请重新进入门店工作台。')
    return { prefix: '/store-manager/ai-lab', token: session.token }
  }
  const auth = useAuthStore()
  if (!auth.accessToken) throw new Error('请先登录后再使用 AI 实验室。')
  return { prefix: '/ai-lab', token: auth.accessToken }
}

function request<T>(scope: AiLabScope, path: string, method: 'GET' | 'POST' = 'GET', data?: Record<string, unknown>, headers?: Record<string, string>) {
  const ctx = context(scope)
  return apiRequest<T>({
    path: `${ctx.prefix}${path}`,
    method,
    data,
    accessToken: ctx.token,
    headers,
  })
}

const newIdempotencyKey = () => `ai-lab-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`

export function getAiLabCatalog(scope: AiLabScope) {
  return request<AiLabCatalog>(scope, '/catalog')
}

export interface AiLabCopyInput {
  template_id?: number
  template_code?: string
  topic: string
  keywords?: string
  tone?: string
}

export function createAiLabCopy(scope: AiLabScope, input: AiLabCopyInput) {
  return request<AiLabTask>(scope, '/copy/tasks', 'POST', { ...input }, { 'Idempotency-Key': newIdempotencyKey() })
}

export function createAiLabImage(scope: AiLabScope, input: { template_id?: number; template_code?: string; topic: string; keywords?: string; size?: string }) {
  return request<AiLabTask>(scope, '/image/tasks', 'POST', { ...input }, { 'Idempotency-Key': newIdempotencyKey() })
}

export function createAiLabVideo(scope: AiLabScope, input: {
  template_id?: number
  template_code?: string
  topic: string
  keywords?: string
  image_url: string
  resolution: string
  duration: number
  store_product_id?: number
}) {
  return request<AiLabTask>(scope, '/video/tasks', 'POST', { ...input }, { 'Idempotency-Key': newIdempotencyKey() })
}

export function listAiLabTasks(scope: AiLabScope, params: { capability?: string; status?: string; page?: number; page_size?: number } = {}) {
  const query = Object.entries(params)
    .filter(([, value]) => value !== undefined && value !== null && value !== '')
    .map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(String(value))}`)
    .join('&')
  return request<{ items: AiLabTask[]; pagination: { page: number; page_size: number; total: number; last_page: number } }>(
    scope,
    `/tasks${query ? `?${query}` : ''}`,
  )
}

export function getAiLabTask(scope: AiLabScope, id: string) {
  return request<AiLabTask>(scope, `/tasks/${encodeURIComponent(id)}`)
}

export function cancelAiLabTask(scope: AiLabScope, id: string) {
  return request<AiLabTask>(scope, `/tasks/${encodeURIComponent(id)}/cancel`, 'POST')
}

export function regenerateAiLabTask(scope: AiLabScope, id: string) {
  return request<AiLabTask>(scope, `/tasks/${encodeURIComponent(id)}/regenerate`, 'POST', undefined, {
    'Idempotency-Key': newIdempotencyKey(),
  })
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
  status: string
  sort_weight: number
}

export interface AiLabCreditOrder {
  id: string
  buyer_scope_type: 'agent' | 'user'
  package_name: string
  price_cents: number
  total_credits: number
  status: 'pending_payment' | 'credited' | 'canceled' | 'refunded' | 'paid'
  payment_method: string
  created_at: string | null
}

export interface AiLabCreditOverview {
  credits: { balance: number; reserved: number; available: number }
  wallet: { available_cents: number; frozen_cents: number }
}

export function getAiLabCreditPackages() {
  return request<{ items: AiLabCreditPackage[] }>('user', '/credits/packages')
}

export function getAiLabCreditOverview() {
  return request<AiLabCreditOverview>('user', '/credits/account')
}

export function purchaseAiLabCredits(packageCode: string) {
  return request<{ order: AiLabCreditOrder; credits: { balance: number; reserved: number; available: number } }>(
    'user',
    '/credits/orders',
    'POST',
    { package_code: packageCode },
    { 'Idempotency-Key': newIdempotencyKey() },
  )
}

export function listAiLabCreditOrders() {
  return request<{ items: AiLabCreditOrder[] }>('user', '/credits/orders')
}

export function listAiLabCreditLedger() {
  return request<{ items: Array<{ id: string; type: string; units: number; balance_after: number; reason: string | null; created_at: string | null }> }>(
    'user',
    '/credits/ledger',
  )
}

export const creditOrderStatusLabels: Record<string, string> = {
  pending_payment: '待支付',
  paid: '已支付',
  credited: '已到账',
  canceled: '已取消',
  refunded: '已退款',
}

export const creditLedgerTypeLabels: Record<string, string> = {
  purchase: '购买到账',
  consume: '生成消耗',
  refund: '失败退回',
  adjust: '后台调整',
}

export interface AiLabReferenceSource {
  id: string
  platform: 'douyin' | 'kuaishou' | 'upload'
  source_url: string | null
  platform_video_id: string | null
  title: string | null
  author_name: string | null
  cover_url: string | null
  duration_seconds: number | null
  media_status: 'ready' | 'requires_upload' | 'unauthorized'
  fetch_status: string
  rights_confirmed: boolean
  can_analyze: boolean
  created_at: string | null
}

export function resolveAiLabReplicaLink(scope: AiLabScope, url: string) {
  return request<AiLabReferenceSource>(scope, '/replica/resolve-link', 'POST', { url })
}

export function listAiLabReplicaSources(scope: AiLabScope) {
  return request<{ items: AiLabReferenceSource[] }>(scope, '/replica/sources')
}

export function uploadAiLabReplicaSource(scope: AiLabScope, filePath: string) {
  const ctx = context(scope)
  return new Promise<AiLabReferenceSource>((resolve, reject) => {
    uni.uploadFile({
      url: apiUrl(`${ctx.prefix}/replica/sources`),
      filePath,
      name: 'file',
      formData: { rights_confirmed: '1' },
      header: { Authorization: `Bearer ${ctx.token}` },
      success(response) {
        try {
          const payload = JSON.parse(response.data) as { data?: AiLabReferenceSource; message?: string }
          if (response.statusCode >= 200 && response.statusCode < 300 && payload.data) {
            resolve(payload.data)
            return
          }
          reject(new Error(payload.message || '参考视频上传失败'))
        } catch {
          reject(new Error('参考视频上传失败'))
        }
      },
      fail(error) {
        reject(new Error(error.errMsg || '参考视频上传失败'))
      },
    })
  })
}

export const capabilityLabels: Record<AiLabCapability, string> = {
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

export function formatAiLabDate(value: string | null | undefined): string {
  if (!value) return '—'
  const date = new Date(value)
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}`
}
