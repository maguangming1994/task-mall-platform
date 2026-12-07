import { apiRequest } from '@/api/http'

export interface TalentOption {
  code: string
  name: string
}

export interface TalentAccountPayload {
  platform_code: string
  account_nickname?: string
  account_id: string
  homepage_url?: string
  follower_count?: number
  like_count?: number
  collect_count?: number
}

export interface TalentApplicationPayload {
  primary_platform_code: string
  nickname: string
  gender?: string
  talent_types: string[]
  wechat: string
  phone: string
  intro?: string
  materials?: string[]
  accounts: TalentAccountPayload[]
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

export interface TalentApplication {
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
}

export interface TalentMeta {
  platforms: TalentOption[]
  types: TalentOption[]
  genders: Array<{ value: string; label: string }>
}

export interface TalentProfileView {
  id: string
  display_name: string
  gender: string
  primary_platform_name: string | null
  status: string
  intro: string | null
  wechat?: string | null
  phone?: string | null
  follower_count: number
  like_count: number
  collect_count: number
  types: TalentOption[]
  accounts: Array<{
    id: string
    platform_name: string
    account_nickname: string | null
    account_id: string
    homepage_url: string | null
    follower_count: number
    like_count: number
    collect_count: number
    is_primary: boolean
  }>
}

export interface TalentCooperation {
  id: string
  title: string
  stage: string
  stage_label: string
  cooperation_start_at: string | null
  cooperation_end_at: string | null
  settlement_status: string | null
  settled_amount_cents: number
}

export interface TalentCenter {
  is_talent: boolean
  profile: TalentProfileView | null
  application: TalentApplication | null
  cooperations: TalentCooperation[]
  earnings: {
    total_credited_cents: number
    items: Array<{ id: string; settlement_no: string; amount_cents: number; credited_at: string | null }>
  }
}

export interface TalentProfileUpdate {
  display_name?: string
  gender?: string
  intro?: string
  avatar_url?: string
  wechat?: string
  phone?: string
}

export interface TalentAccountUpdate {
  platform_code?: string
  account_id?: string
  account_nickname?: string
  homepage_url?: string
  follower_count?: number
  like_count?: number
  collect_count?: number
  is_primary?: boolean
}

export function getTalentMeta(accessToken?: string) {
  return apiRequest<TalentMeta>({ path: '/me/talent/meta', accessToken })
}

export function listMyTalentApplications(accessToken: string) {
  return apiRequest<{ items: TalentApplication[] }>({ path: '/me/talent/applications', accessToken })
}

export function applyTalent(payload: TalentApplicationPayload, accessToken: string) {
  return apiRequest<{ application: TalentApplication }>({
    path: '/me/talent/applications',
    method: 'POST',
    data: { ...payload } as Record<string, unknown>,
    accessToken,
  })
}

export function getTalentCenter(accessToken: string) {
  return apiRequest<TalentCenter>({ path: '/me/talent/center', accessToken })
}

export function updateTalentProfile(payload: TalentProfileUpdate, accessToken: string) {
  return apiRequest<{ profile: TalentProfileView }>({
    path: '/me/talent/profile',
    method: 'PUT',
    data: { ...payload } as Record<string, unknown>,
    accessToken,
  })
}

export function addTalentAccount(payload: TalentAccountUpdate & { platform_code: string; account_id: string }, accessToken: string) {
  return apiRequest<{ center: TalentCenter }>({
    path: '/me/talent/accounts',
    method: 'POST',
    data: { ...payload } as Record<string, unknown>,
    accessToken,
  })
}

export function updateTalentAccount(id: string, payload: TalentAccountUpdate, accessToken: string) {
  return apiRequest<{ center: TalentCenter }>({
    path: `/me/talent/accounts/${encodeURIComponent(id)}`,
    method: 'PUT',
    data: { ...payload } as Record<string, unknown>,
    accessToken,
  })
}

export function deleteTalentAccount(id: string, accessToken: string) {
  return apiRequest<{ center: TalentCenter }>({
    path: `/me/talent/accounts/${encodeURIComponent(id)}`,
    method: 'DELETE',
    accessToken,
  })
}