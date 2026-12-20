import { apiRequest } from '@/api/http'
import type { TaskReward } from '@/api/tasks'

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
  /** 入驻手机号必须通过短信验证码校验 */
  phone_verification_code: string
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
  phone_verified?: boolean
  phone_verified_at?: string | null
  accounts: TalentApplicationAccount[]
}

export interface TalentMeta {
  platforms: TalentOption[]
  types: TalentOption[]
  task_categories: TalentTaskCategoryOption[]
  levels: TalentLevelRule[]
  genders: Array<{ value: string; label: string }>
}

export interface TalentTaskCategoryOption {
  code: string
  name: string
  color: string | null
  description: string | null
}

export interface TalentLevelRule {
  code: string
  name: string
  min_growth_score: number
  benefits: string[]
  sort: number
}

export interface TalentLevelInfo {
  code: string | null
  name: string | null
  score: number
  progress_percent: number
  next: { code: string; name: string; min_growth_score: number; remaining: number } | null
  accepted_task_count: number
  total_play_count: number
  total_view_count: number
  breakdown: { task_score: number; play_score: number; view_score: number }
  levels: Array<{ code: string; name: string; min_growth_score: number; benefits: string[]; unlocked: boolean; current: boolean }>
  recent_logs: Array<{
    id: number
    score_delta: number
    accepted_task_delta: number
    play_count_delta: number
    view_count_delta: number
    growth_score_after: number
    level_code_before: string | null
    level_code_after: string | null
    remark: string | null
    created_at: string | null
  }>
  rule: { task_score: number; play_score_per_10k: number; view_score_per_10k: number }
}

export interface TalentProfileView {
  claim_status?: string
  reauthorization_pending?: boolean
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

export interface TalentExclusiveTask {
  id: string
  title: string
  cover_image_url?: string | null
  rewards: TaskReward[]
  remaining_reward_slots: number
  can_claim: boolean
  claim_unavailable_reason: string | null
  claim_block_message?: string | null
}

export interface TalentProfileChangeRequestView {
  id: string
  status: 'pending' | 'approved' | 'rejected'
  changes: Record<string, unknown>
  review_note: string | null
  submitted_at: string | null
}

export interface TalentCenter {
  claim_notice?: string | null
  is_talent: boolean
  talent_status: 'none' | 'pending' | 'rejected' | 'active' | 'suspended'
  can_manage: boolean
  profile: TalentProfileView | null
  level: TalentLevelInfo | null
  application: TalentApplication | null
  cooperations: TalentCooperation[]
  earnings: {
    total_credited_cents: number
    items: Array<{ id: string; settlement_no: string; amount_cents: number; credited_at: string | null }>
  }
  exclusive_tasks: TalentExclusiveTask[]
  pending_profile_change: TalentProfileChangeRequestView | null
}

export interface TalentProfileUpdate {
  display_name?: string
  gender?: string
  intro?: string
  avatar_url?: string
  wechat?: string
  phone?: string
  /** 变更手机号时必须携带，用途 talent_profile_change。 */
  phone_verification_code?: string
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

/** 发送达人入驻手机验证码（用途 talent_apply）。 */
export function sendTalentPhoneCode(phone: string) {
  return apiRequest<null>({
    path: '/auth/phone/verification-codes',
    method: 'POST',
    data: { phone, purpose: 'talent_apply' },
  })
}

/** 发送达人资料变更（改手机号）验证码，用途 talent_profile_change。 */
export function sendTalentProfileChangePhoneCode(phone: string) {
  return apiRequest<null>({
    path: '/auth/phone/verification-codes',
    method: 'POST',
    data: { phone, purpose: 'talent_profile_change' },
  })
}

export function requestReauthorization(accessToken: string) {
  return apiRequest<TalentCenter>({ path: '/me/talent/reauthorization', method: 'POST', data: {}, accessToken })
}

export function getTalentCenter(accessToken: string) {
  return apiRequest<TalentCenter>({ path: '/me/talent/center', accessToken })
}

export function updateTalentProfile(payload: TalentProfileUpdate, accessToken: string) {
  return apiRequest<{ profile: TalentProfileView; change_request: TalentProfileChangeRequestView | null }>({
    path: '/me/talent/profile',
    method: 'PUT',
    data: { ...payload } as Record<string, unknown>,
    accessToken,
  })
}

/** 达人资料变更记录（含待复核进度与驳回原因）。 */
export function listTalentProfileChangeRequests(accessToken: string) {
  return apiRequest<{
    latest: (TalentProfileChangeRequestView & { reviewed_at?: string | null }) | null
    items: Array<TalentProfileChangeRequestView & { reviewed_at?: string | null }>
  }>({ path: '/me/talent/profile-change-requests', accessToken })
}

export function withdrawTalentApplication(id: string, accessToken: string) {
  return apiRequest<{ application: TalentApplication }>({
    path: `/me/talent/applications/${encodeURIComponent(id)}/withdraw`,
    method: 'POST',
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
