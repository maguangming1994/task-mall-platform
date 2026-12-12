import { apiRequest } from '@/api/http'

/** 发布达人任务的主体：个人任务主 / MCN 机构，入驻时必须选择。 */
export type TalentPublisherApplicantType = 'individual' | 'mcn'

export interface TalentPublisherApplicationView {
  id: string
  status: 'pending' | 'approved' | 'rejected'
  applicant_type: TalentPublisherApplicantType
  applicant_type_label: string
  organization_name: string | null
  organization_code: string | null
  contact_name: string | null
  contact_phone: string | null
  application_reason: string | null
  review_note: string | null
  deposit_exempt?: boolean
  reviewed_by: string | null
  reviewed_at: string | null
  submitted_at: string | null
}

export interface PublisherDepositTransactionView {
  id: string
  type: string
  change_held_cents: number
  held_after_cents: number
  reason: string
  created_at: string | null
}

export interface TalentPublisherStatus {
  can_publish_talent_tasks: boolean
  deposit_exempt?: boolean
  approved_at: string | null
  publisher_type: TalentPublisherApplicantType | null
  publisher_type_label: string | null
  publisher_org_name: string | null
  applicant_types: Array<{ value: TalentPublisherApplicantType; label: string }>
  application: TalentPublisherApplicationView | null
  deposit_account: {
    fee_cents: number
    deposit_cents: number
    configured_deposit_cents?: number
    deposit_exempt?: boolean
    wallet_available_cents: number
    held_cents: number
    total_held_cents: number
    total_released_cents: number
    total_refunded_cents: number
    transactions: PublisherDepositTransactionView[]
  }
}

export interface TalentPublisherApplyPayload {
  applicant_type: TalentPublisherApplicantType
  organization_name?: string
  organization_code?: string
  contact_name?: string
  contact_phone?: string
  reason?: string
}

export function getTalentPublisherStatus(token: string) {
  return apiRequest<TalentPublisherStatus>({ path: '/me/talent-publisher', accessToken: token })
}

export function applyTalentPublisher(token: string, payload: TalentPublisherApplyPayload) {
  return apiRequest<{ id: string; status: string; applicant_type: TalentPublisherApplicantType }>({
    path: '/me/talent-publisher/applications',
    method: 'POST',
    accessToken: token,
    data: { ...payload } as Record<string, unknown>,
    headers: { 'Idempotency-Key': `talent-publisher-apply-${Date.now()}-${Math.random().toString(36).slice(2)}` },
  })
}