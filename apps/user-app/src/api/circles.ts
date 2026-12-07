import { apiRequest } from '@/api/http'
import { buildQueryString } from '@/utils/query'

export interface Circle {
  id: string
  campus_id: number | null
  name: string
  description: string | null
  cover_url: string | null
  category: string
  member_count: number
  post_count?: number
  joined_by_me: boolean
  can_post?: boolean
  created_at: string | null
  members?: Array<{ user_id: string | null; nickname: string; role: 'owner' | 'member' }>
  my_role?: 'owner' | 'member' | null
}

export interface CircleListResult {
  items: Circle[]
  pagination: { page: number; page_size: number; total: number; has_more: boolean }
}

export function listCircles(
  params: { keyword?: string; category?: string; scope?: 'joined'; page?: number; page_size?: number } = {},
  accessToken?: string | null,
) {
  const query = buildQueryString(params)
  return apiRequest<CircleListResult>({ path: `/circles${query ? `?${query}` : ''}`, accessToken })
}

export function getCircle(id: string, accessToken?: string | null) {
  return apiRequest<Circle>({ path: `/circles/${encodeURIComponent(id)}`, accessToken })
}

export function listCircleMembers(id: string, params: { page?: number; page_size?: number } = {}, accessToken?: string | null) {
  const query = buildQueryString(params)
  return apiRequest<{ items: Array<{ user_id: string | null; nickname: string; role: 'owner' | 'member'; joined_at: string | null }>; pagination: { page: number; page_size: number; total: number; has_more: boolean } }>({
    path: `/circles/${encodeURIComponent(id)}/members${query ? `?${query}` : ''}`,
    accessToken,
  })
}

export function joinCircle(token: string, id: string) {
  return apiRequest<Circle>({ path: `/circles/${encodeURIComponent(id)}/join`, method: 'POST', accessToken: token, data: {} })
}

export function leaveCircle(token: string, id: string) {
  return apiRequest<Circle>({ path: `/circles/${encodeURIComponent(id)}/join`, method: 'DELETE', accessToken: token })
}

export interface CirclePostHighlight {
  id: string
  is_pinned: boolean
  is_featured: boolean
  circle_pinned_at: string | null
  circle_pinned_until: string | null
  circle_featured_at: string | null
  circle_featured_until: string | null
  circle_pin_order: number
}

export interface CirclePostHighlightPayload {
  pinned?: boolean
  featured?: boolean
  pin_order?: number
  pinned_days?: number | null
  featured_days?: number | null
}

export function highlightCirclePost(
  token: string,
  circleId: string,
  postId: string,
  payload: CirclePostHighlightPayload,
) {
  return apiRequest<CirclePostHighlight>({
    path: `/circles/${encodeURIComponent(circleId)}/posts/${encodeURIComponent(postId)}/highlight`,
    method: 'PUT',
    accessToken: token,
    data: { ...payload },
  })
}