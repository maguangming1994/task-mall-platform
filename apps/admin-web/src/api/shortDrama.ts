import { adminRequest } from './admin'

export interface ShortDramaPagination {
  page: number
  page_size: number
  total: number
  last_page: number
}

export interface ShortDramaPaginated<T> {
  items: T[]
  pagination: ShortDramaPagination
}

export interface ShortDramaTenant {
  public_id: string
  name: string
  type: string
  status: string
  credit_balance: number
  monthly_quota: number
  monthly_used: number
  revenue_share: number
  region: string | null
  project_count?: number
  created_at?: string | null
  updated_at?: string | null
}

export interface ShortDramaJob {
  public_id: string
  project_id: string
  project_title: string
  stage: string
  status: string
  progress: number
  attempt: number
  max_attempts: number
  provider: string | null
  provider_model: string | null
  error_message: string | null
  created_at: string | null
  updated_at?: string | null
}

export interface ShortDramaProject {
  public_id: string
  tenant_id: string | null
  tenant_name: string
  title: string
  story: string
  creation_type: string
  target_platform: string
  style: string
  ratio: string
  episodes: number
  episode_duration: number
  voice_mode: string
  video_model: string
  subtitle_mode: string
  status: string
  progress: number
  estimated_credits: number
  actual_credits: number
  output_url: string | null
  error_message: string | null
  review_note: string | null
  spec: Record<string, unknown> | null
  created_at: string | null
  updated_at: string | null
  jobs?: ShortDramaJob[]
}

export interface ShortDramaLedger {
  public_id: string
  tenant_name: string
  project_title: string | null
  type: string
  credits: number
  status: string
  note: string | null
  created_at: string | null
}

export interface ShortDramaProvider {
  public_id: string
  name: string
  vendor: string
  driver: string
  capability: string
  model: string
  status: string
  priority: number
  created_at?: string | null
  updated_at?: string | null
}

export interface ShortDramaReview {
  public_id: string
  project_id: string
  project_title: string
  tenant_name: string
  status: string
  risk_level: string
  note: string | null
  created_at: string | null
}

export interface ShortDramaSourceFile {
  source_path: string
  source_name: string
  size: number
  mime_type: string
}

export interface ShortDramaDashboard {
  tenant_count?: number
  active_tenant_count?: number
  project_count?: number
  completed_project_count?: number
  processing_project_count?: number
  failed_project_count?: number
  today_project_count?: number
  monthly_project_count?: number
  credit_balance?: number
  monthly_credits?: number
  monthly_used_credits?: number
  pending_review_count?: number
  running_job_count?: number
  status_counts?: Record<string, number>
  recent_projects?: ShortDramaProject[]
  recent_jobs?: ShortDramaJob[]
  [key: string]: unknown
}

export interface ShortDramaBillingSummary {
  total_income_credits?: number
  total_consumed_credits?: number
  total_refunded_credits?: number
  pending_credits?: number
  [key: string]: unknown
}

export type ShortDramaLedgerList = ShortDramaPaginated<ShortDramaLedger> & {
  summary?: ShortDramaBillingSummary
}

export interface ShortDramaTenantInput {
  name: string
  type: string
  status: string
  credit_balance: number
  monthly_quota: number
  revenue_share: number
  region?: string | null
}

export interface ShortDramaProjectInput {
  tenant_id?: string
  title: string
  story: string
  source_path?: string
  source_name?: string
  creation_type: string
  target_platform: string
  style: string
  ratio: string
  episodes: number
  episode_duration: number
  voice_mode: string
  video_model: string
  subtitle_mode: string
}

export interface ShortDramaProviderInput {
  name: string
  vendor: string
  driver: string
  capability: string
  model: string
  status: string
  priority: number
}

export interface ShortDramaListFilters {
  keyword?: string
  status?: string
  tenant_id?: string
  type?: string
  stage?: string
  risk_level?: string
  capability?: string
  page?: number
  page_size?: number
}

const queryString = (params: object = {}) => {
  const query = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') query.set(key, String(value))
  })
  const suffix = query.toString()
  return suffix ? `?${suffix}` : ''
}

const id = (value: string) => encodeURIComponent(value)

export function getShortDramaDashboard() {
  return adminRequest<ShortDramaDashboard>('/admin/short-drama/dashboard')
}

export function listShortDramaTenants(filters: ShortDramaListFilters = {}) {
  return adminRequest<ShortDramaPaginated<ShortDramaTenant>>(`/admin/short-drama/tenants${queryString(filters)}`)
}

export function createShortDramaTenant(input: ShortDramaTenantInput) {
  return adminRequest<ShortDramaTenant>('/admin/short-drama/tenants', {
    method: 'POST',
    body: JSON.stringify(input),
  })
}

export function updateShortDramaTenant(publicId: string, input: Partial<ShortDramaTenantInput>) {
  return adminRequest<ShortDramaTenant>(`/admin/short-drama/tenants/${id(publicId)}`, {
    method: 'PUT',
    body: JSON.stringify(input),
  })
}

export function listShortDramaProjects(filters: ShortDramaListFilters = {}) {
  return adminRequest<ShortDramaPaginated<ShortDramaProject>>(`/admin/short-drama/projects${queryString(filters)}`)
}

export function getShortDramaProject(publicId: string) {
  return adminRequest<ShortDramaProject>(`/admin/short-drama/projects/${id(publicId)}`)
}

export function createShortDramaProject(input: ShortDramaProjectInput) {
  return adminRequest<ShortDramaProject>('/admin/short-drama/projects', {
    method: 'POST',
    body: JSON.stringify(input),
  })
}

export function cancelShortDramaProject(publicId: string) {
  return adminRequest<ShortDramaProject>(`/admin/short-drama/projects/${id(publicId)}/cancel`, { method: 'POST' })
}

export function retryShortDramaProject(publicId: string) {
  return adminRequest<ShortDramaProject>(`/admin/short-drama/projects/${id(publicId)}/retry`, { method: 'POST' })
}

export function reviewShortDramaProject(
  publicId: string,
  input: { status: 'approved' | 'rejected'; note?: string },
) {
  return adminRequest<ShortDramaProject>(`/admin/short-drama/projects/${id(publicId)}/review`, {
    method: 'POST',
    body: JSON.stringify({ decision: input.status, note: input.note }),
  })
}

export function listShortDramaLibrary(filters: ShortDramaListFilters = {}) {
  return adminRequest<ShortDramaPaginated<ShortDramaProject>>(`/admin/short-drama/library${queryString(filters)}`)
}

export function listShortDramaLedger(filters: ShortDramaListFilters = {}) {
  return adminRequest<ShortDramaLedgerList>(`/admin/short-drama/ledger${queryString(filters)}`)
}

export function listShortDramaProviders(filters: ShortDramaListFilters = {}) {
  return adminRequest<ShortDramaPaginated<ShortDramaProvider>>(`/admin/short-drama/providers${queryString(filters)}`)
}

export function createShortDramaProvider(input: ShortDramaProviderInput) {
  return adminRequest<ShortDramaProvider>('/admin/short-drama/providers', {
    method: 'POST',
    body: JSON.stringify(input),
  })
}

export function updateShortDramaProvider(publicId: string, input: Partial<ShortDramaProviderInput>) {
  return adminRequest<ShortDramaProvider>(`/admin/short-drama/providers/${id(publicId)}`, {
    method: 'PUT',
    body: JSON.stringify(input),
  })
}

export function listShortDramaReviews(filters: ShortDramaListFilters = {}) {
  return adminRequest<ShortDramaPaginated<ShortDramaReview>>(`/admin/short-drama/reviews${queryString(filters)}`)
}

export function listShortDramaJobs(filters: ShortDramaListFilters = {}) {
  return adminRequest<ShortDramaPaginated<ShortDramaJob>>(`/admin/short-drama/jobs${queryString(filters)}`)
}

export function cancelShortDramaJob(publicId: string) {
  return adminRequest<ShortDramaJob>(`/admin/short-drama/jobs/${id(publicId)}/cancel`, { method: 'POST' })
}

export function uploadShortDramaSourceFile(file: File) {
  const body = new FormData()
  body.append('file', file)
  return adminRequest<ShortDramaSourceFile>('/admin/short-drama/source-files', {
    method: 'POST',
    body,
  })
}
