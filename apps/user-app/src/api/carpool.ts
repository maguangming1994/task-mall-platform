import { apiRequest } from '@/api/http'
import { buildQueryString } from '@/utils/query'

export type CarpoolTripStatus = 'open' | 'full' | 'closed' | 'cancelled' | 'completed'

export interface CarpoolParticipant {
  user_id: string | null
  nickname: string
  remark: string | null
}

export interface CarpoolTrip {
  id: string
  origin: string
  destination: string
  depart_at: string
  seats_total: number
  seats_taken: number
  seats_left: number
  price_per_person: number | null
  vehicle_type: string | null
  contact_note: string | null
  description: string | null
  status: CarpoolTripStatus
  creator: { id: string | null; nickname: string }
  is_mine: boolean
  joined_by_me: boolean
  created_at: string | null
  participants?: CarpoolParticipant[]
  can_join?: boolean
}

export interface CarpoolListResult {
  items: CarpoolTrip[]
  pagination: { page: number; page_size: number; total: number; has_more: boolean }
}

export function listCarpoolTrips(
  params: { origin?: string; destination?: string; date?: string; scope?: 'created' | 'joined'; page?: number; page_size?: number } = {},
  accessToken?: string | null,
) {
  const query = buildQueryString(params)
  return apiRequest<CarpoolListResult>({ path: `/carpool/trips${query ? `?${query}` : ''}`, accessToken })
}

export function getCarpoolTrip(id: string, accessToken?: string | null) {
  return apiRequest<CarpoolTrip>({ path: `/carpool/trips/${encodeURIComponent(id)}`, accessToken })
}

export interface CarpoolTripInput {
  origin: string
  destination: string
  depart_at: string
  seats_total: number
  price_per_person?: number | null
  vehicle_type?: string | null
  contact_note?: string | null
  description?: string | null
}

export function createCarpoolTrip(token: string, input: CarpoolTripInput) {
  return apiRequest<CarpoolTrip>({ path: '/carpool/trips', method: 'POST', accessToken: token, data: { ...input } })
}

export function cancelCarpoolTrip(token: string, id: string) {
  return apiRequest<CarpoolTrip>({ path: `/carpool/trips/${encodeURIComponent(id)}/cancel`, method: 'POST', accessToken: token, data: {} })
}

export function joinCarpoolTrip(token: string, id: string) {
  return apiRequest<CarpoolTrip>({ path: `/carpool/trips/${encodeURIComponent(id)}/join`, method: 'POST', accessToken: token, data: {} })
}

export function leaveCarpoolTrip(token: string, id: string) {
  return apiRequest<CarpoolTrip>({ path: `/carpool/trips/${encodeURIComponent(id)}/join`, method: 'DELETE', accessToken: token })
}