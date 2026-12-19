import { apiRequest } from '@/api/http'

export type RiderApplicationStatus = 'pending' | 'approved' | 'rejected'

export interface RiderApplication {
  id: string
  real_name: string
  phone: string
  student_no: string
  id_card_no: string
  id_card_front_url: string
  id_card_back_url: string
  student_card_url: string | null
  status: RiderApplicationStatus
  review_note: string | null
  reviewed_at: string | null
  created_at: string | null
}

export interface RiderApplicationResult {
  application: RiderApplication | null
  can_take_orders: boolean
  other_campus?: boolean
  runner_status?: 'pending' | 'active' | 'suspended' | 'rejected' | null
  runner_reason?: string | null
}

export interface RiderApplicationInput {
  real_name: string
  phone: string
  student_no: string
  id_card_no: string
  id_card_front_url: string
  id_card_back_url: string
  student_card_url?: string | null
}

export function loadRiderApplication(token: string) {
  return apiRequest<RiderApplicationResult>({ path: '/me/rider-application', accessToken: token })
}

export function submitRiderApplication(token: string, input: RiderApplicationInput) {
  return apiRequest<RiderApplicationResult>({ path: '/me/rider-application', method: 'POST', accessToken: token, data: { ...input } })
}