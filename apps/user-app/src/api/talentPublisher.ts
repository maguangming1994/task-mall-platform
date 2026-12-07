import { apiRequest } from '@/api/http'

export interface TalentPublisherApplicationView {
  id: string
  status: 'pending' | 'approved' | 'rejected'
  application_reason: string | null
  review_note: string | null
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
  approved_at: string | null
  application: TalentPublisherApplicationView | null
  deposit_account: {
    fee_cents: number
    deposit_cents: number
    wallet_available_cents: number
    held_cents: number
    total_held_cents: number
    total_released_cents: number
    total_refunded_cents: number
    transactions: PublisherDepositTransactionView[]
  }
}

export function getTalentPublisherStatus(token: string) {
  return apiRequest<TalentPublisherStatus>({ path: '/me/talent-publisher', accessToken: token })
}

export function applyTalentPublisher(token: string, reason: string) {
  return apiRequest<{ id: string; status: string }>({
    path: '/me/talent-publisher/applications',
    method: 'POST',
    accessToken: token,
    data: { reason },
    headers: { 'Idempotency-Key': `talent-publisher-apply-${Date.now()}-${Math.random().toString(36).slice(2)}` },
  })
}