import { adminRequest, getAdminAccessToken, getAdminCampusScope } from './admin'

export interface TalentOption {
  code: string
  name: string
}

export interface TalentApplicationAccount {
  platform_code: string
  platform_name: string
  account_nickname: string | null
  account_id: string
  homepage_url: string | null
  follower_count: number
  like_count: number
  collect_count: number
}

export interface TalentApplicationRow {
  id: string
  nickname: string
  gender: string
  primary_platform_code: string
  primary_platform_name: string | null
  talent_types: TalentOption[]
  intro: string | null
  materials: string[]
  status: 'pending' | 'approved' | 'rejected' | 'withdrawn'
  review_remark: string | null
  reviewed_at: string | null
  created_at: string | null
  wechat: string | null
  phone: string | null
  accounts: TalentApplicationAccount[]
  user: { id: string; nickname: string | null } | null
  reviewer: string | null
}

export interface TalentProfileRow {
  id: string
  display_name: string
  gender: string
  source: string
  primary_platform_code: string
  primary_platform_name: string | null
  status: 'active' | 'suspended'
  intro: string | null
  avatar_url: string | null
  follower_count: number
  like_count: number
  collect_count: number
  approved_at: string | null
  created_at: string | null
  wechat: string | null
  phone: string | null
  types: TalentOption[]
  accounts: Array<{
    id: string
    platform_code: string
    platform_name: string
    account_nickname: string | null
    account_id: string
    homepage_url: string | null
    follower_count: number
    like_count: number
    collect_count: number
    is_primary: boolean
    status: string
  }>
  user: { id: string; nickname: string | null } | null
}

export interface TalentBusinessRecord {
  id: string
  title: string
  stage: 'contacted' | 'reported' | 'cooperating' | 'completed' | 'cancelled'
  stage_label: string
  report_at: string | null
  report_platform_code: string | null
  report_platform_name: string | null
  cooperation_start_at: string | null
  cooperation_end_at: string | null
  cooperation_platform_codes: string[]
  pricing_mode: 'fixed' | 'commission'
  price_cents: number
  commission_rate_bps: number
  settlement_basis_cents: number
  bd_wechat: string | null
  internal_remark: string | null
  created_at: string | null
  talent: { id: string; display_name: string } | null
}

export interface TalentSettlementRow {
  id: string
  settlement_no: string
  status: 'pending' | 'approved' | 'credited' | 'rejected' | 'cancelled'
  pricing_mode: 'fixed' | 'commission'
  amount_cents: number
  basis_cents: number
  rate_bps: number
  identity_status: string | null
  bank_card: { bank_name?: string; card_tail?: string; cardholder_name?: string } | null
  remark: string | null
  reviewed_at: string | null
  credited_at: string | null
  created_at: string | null
  talent: { id: string; display_name: string } | null
  business_record: { id: string; title: string } | null
  user: { id: string; nickname: string | null } | null
}

export interface TalentReport {
  total_profiles: number
  active_profiles: number
  suspended_profiles: number
  total_followers: number
  new_this_month: number
  pending_applications: number
  pending_settlements: number
  credited_amount_cents: number
  platforms: Array<TalentOption & { total: number }>
  types: Array<TalentOption & { total: number }>
}

export function getTalentReport(): Promise<TalentReport> {
  return adminRequest('/admin/talent/report')
}

export async function downloadTalentProfilesCsv(filters: {
  status?: string
  platform_code?: string
  type_code?: string
  min_followers?: number
  keyword?: string
} = {}): Promise<void> {
  const headers = new Headers()
  const token = getAdminAccessToken()
  if (token) headers.set('Authorization', `Bearer ${token}`)
  const campusScope = getAdminCampusScope()
  if (campusScope) headers.set('X-Campus-Id', campusScope)
  const response = await fetch(`/api/v1/admin/talent/profiles/export${query(filters)}`, { headers })
  if (!response.ok) throw new Error('导出失败，请稍后重试。')
  const blob = await response.blob()
  const url = URL.createObjectURL(blob)
  const anchor = document.createElement('a')
  anchor.href = url
  anchor.download = `talent-profiles-${new Date().toISOString().slice(0, 10)}.csv`
  anchor.click()
  URL.revokeObjectURL(url)
}

interface Pagination {
  page: number
  page_size: number
  total: number
}

function query(params: Record<string, string | number | undefined>): string {
  const search = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== '') search.set(key, String(value))
  })
  const suffix = search.toString()
  return suffix ? `?${suffix}` : ''
}

export function getTalentMeta(): Promise<{ platforms: TalentOption[]; types: TalentOption[] }> {
  return adminRequest('/admin/talent/meta')
}

export function listTalentApplications(
  filters: { status?: string; platform_code?: string; type_code?: string; keyword?: string; page?: number; page_size?: number } = {},
): Promise<{ items: TalentApplicationRow[]; pagination: Pagination }> {
  return adminRequest(`/admin/talent/applications${query(filters)}`)
}

export function reviewTalentApplication(id: string, input: { decision: 'approve' | 'reject'; remark?: string }) {
  return adminRequest<{ application: TalentApplicationRow }>(
    `/admin/talent/applications/${encodeURIComponent(id)}/review`,
    { method: 'POST', body: JSON.stringify(input) },
  )
}

export function listTalentProfiles(
  filters: { status?: string; platform_code?: string; type_code?: string; min_followers?: number; keyword?: string; page?: number; page_size?: number } = {},
): Promise<{ items: TalentProfileRow[]; pagination: Pagination }> {
  return adminRequest(`/admin/talent/profiles${query(filters)}`)
}

export function getTalentProfile(id: string) {
  return adminRequest<{ profile: TalentProfileRow }>(`/admin/talent/profiles/${encodeURIComponent(id)}`)
}

export function updateTalentProfileStatus(id: string, status: 'active' | 'suspended') {
  return adminRequest<{ profile: TalentProfileRow }>(
    `/admin/talent/profiles/${encodeURIComponent(id)}/status`,
    { method: 'POST', body: JSON.stringify({ status }) },
  )
}

export function listTalentBusinessRecords(
  filters: { stage?: string; talent_profile_id?: string; keyword?: string; page?: number; page_size?: number } = {},
): Promise<{ items: TalentBusinessRecord[]; pagination: Pagination }> {
  return adminRequest(`/admin/talent/business-records${query(filters)}`)
}

export function createTalentBusinessRecord(input: Record<string, unknown>) {
  return adminRequest<{ record: TalentBusinessRecord }>('/admin/talent/business-records', {
    method: 'POST',
    body: JSON.stringify(input),
  })
}

export function updateTalentBusinessRecord(id: string, input: Record<string, unknown>) {
  return adminRequest<{ record: TalentBusinessRecord }>(
    `/admin/talent/business-records/${encodeURIComponent(id)}`,
    { method: 'PUT', body: JSON.stringify(input) },
  )
}

export function advanceTalentBusinessRecord(id: string, stage: string) {
  return adminRequest<{ record: TalentBusinessRecord }>(
    `/admin/talent/business-records/${encodeURIComponent(id)}/stage`,
    { method: 'POST', body: JSON.stringify({ stage }) },
  )
}

export function listTalentSettlements(
  filters: { status?: string; keyword?: string; page?: number; page_size?: number } = {},
): Promise<{ items: TalentSettlementRow[]; pagination: Pagination }> {
  return adminRequest(`/admin/talent/settlements${query(filters)}`)
}

export function createTalentSettlement(businessRecordId: string) {
  return adminRequest<{ settlement: TalentSettlementRow }>('/admin/talent/settlements', {
    method: 'POST',
    body: JSON.stringify({ business_record_id: businessRecordId }),
  })
}

export function confirmTalentSettlement(id: string, action: 'approve' | 'reject' | 'credit', remark?: string) {
  return adminRequest<{ settlement: TalentSettlementRow }>(
    `/admin/talent/settlements/${encodeURIComponent(id)}/confirm`,
    { method: 'POST', body: JSON.stringify({ action, remark }) },
  )
}