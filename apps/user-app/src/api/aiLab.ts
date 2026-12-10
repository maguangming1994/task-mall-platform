import { apiRequest } from './http'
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