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