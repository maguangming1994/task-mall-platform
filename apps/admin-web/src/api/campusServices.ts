import { adminRequest } from './admin'

export type CalendarEventType = 'semester' | 'holiday' | 'exam' | 'activity' | 'other'

export interface CampusCalendarEventRow {
  id: number
  campus_id: number | null
  title: string
  type: CalendarEventType
  start_date: string
  end_date: string | null
  semester: string | null
  week_no: number | null
  location: string | null
  description: string | null
  is_published: boolean
  sort_order: number
}

export interface CampusCalendarEventInput {
  campus_id?: number | null
  title: string
  type: CalendarEventType
  start_date: string
  end_date?: string | null
  semester?: string | null
  week_no?: number | null
  location?: string | null
  description?: string | null
  is_published?: boolean
  sort_order?: number
}

function query(params: Record<string, string | number | undefined | null>) {
  const search = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value === undefined || value === null || value === '') return
    search.set(key, String(value))
  })
  const qs = search.toString()
  return qs ? `?${qs}` : ''
}

export async function listCampusCalendar(filters: { campus_id?: number; type?: string; keyword?: string; is_published?: boolean } = {}): Promise<{ items: CampusCalendarEventRow[] }> {
  return adminRequest(`/admin/campus-calendar${query({
    campus_id: filters.campus_id,
    type: filters.type,
    keyword: filters.keyword,
    is_published: typeof filters.is_published === 'boolean' ? (filters.is_published ? '1' : '0') : undefined,
  })}`)
}

export async function createCampusCalendar(input: CampusCalendarEventInput): Promise<{ event: CampusCalendarEventRow }> {
  return adminRequest('/admin/campus-calendar', { method: 'POST', body: JSON.stringify(input) })
}

export async function updateCampusCalendar(id: number, input: Partial<CampusCalendarEventInput>): Promise<{ event: CampusCalendarEventRow }> {
  return adminRequest(`/admin/campus-calendar/${id}`, { method: 'PUT', body: JSON.stringify(input) })
}

export async function deleteCampusCalendar(id: number): Promise<{ deleted: boolean }> {
  return adminRequest(`/admin/campus-calendar/${id}`, { method: 'DELETE' })
}

export type CarpoolTripStatus = 'open' | 'full' | 'closed' | 'cancelled' | 'completed'

export interface CarpoolTripRow {
  id: string
  campus_id: number | null
  origin: string
  destination: string
  depart_at: string
  seats_total: number
  seats_taken: number
  price_per_person: number | null
  vehicle_type: string | null
  contact_note: string | null
  description: string | null
  status: CarpoolTripStatus
  creator: { id: string | null; nickname: string | null }
  participants: Array<{ user_id: number; remark: string | null }>
  created_at: string | null
}

export async function listCarpoolTrips(filters: { campus_id?: number; status?: string; keyword?: string; date?: string } = {}): Promise<{ items: CarpoolTripRow[] }> {
  return adminRequest(`/admin/carpool/trips${query({
    campus_id: filters.campus_id,
    status: filters.status,
    keyword: filters.keyword,
    date: filters.date,
  })}`)
}

export async function closeCarpoolTrip(id: string, reason?: string): Promise<{ id: string; status: CarpoolTripStatus; close_reason: string | null }> {
  return adminRequest(`/admin/carpool/trips/${encodeURIComponent(id)}/close`, {
    method: 'POST',
    body: JSON.stringify({ reason: reason ?? null }),
  })
}

export interface CircleRow {
  id: string
  campus_id: number | null
  name: string
  description: string | null
  cover_url: string | null
  category: string
  member_count: number
  post_count?: number
  is_published: boolean
  sort_order: number
  created_at: string | null
}

export interface CircleInput {
  campus_id?: number | null
  name: string
  description?: string | null
  cover_url?: string | null
  category?: string
  is_published?: boolean
  sort_order?: number
}

export interface CircleMemberRow {
  user_id: string | null
  nickname: string | null
  role: 'owner' | 'member'
  status: 'active' | 'quit'
  joined_at: string | null
}

export async function listCircles(filters: { campus_id?: number; keyword?: string; category?: string; is_published?: boolean } = {}): Promise<{ items: CircleRow[] }> {
  return adminRequest(`/admin/circles${query({
    campus_id: filters.campus_id,
    keyword: filters.keyword,
    category: filters.category,
    is_published: typeof filters.is_published === 'boolean' ? (filters.is_published ? '1' : '0') : undefined,
  })}`)
}

export async function createCircle(input: CircleInput): Promise<{ circle: CircleRow }> {
  return adminRequest('/admin/circles', { method: 'POST', body: JSON.stringify(input) })
}

export async function updateCircle(id: string, input: Partial<CircleInput>): Promise<{ circle: CircleRow }> {
  return adminRequest(`/admin/circles/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}

export async function deleteCircle(id: string): Promise<{ deleted: boolean }> {
  return adminRequest(`/admin/circles/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export async function listCircleMembers(id: string, page = 1, pageSize = 20): Promise<{ items: CircleMemberRow[]; pagination: { total: number } }> {
  return adminRequest(`/admin/circles/${encodeURIComponent(id)}/members${query({ page, page_size: pageSize })}`)
}

export async function updateCircleMemberRole(circleId: string, userId: string, role: 'owner' | 'member'): Promise<{ user_id: string; role: 'owner' | 'member' }> {
  return adminRequest(`/admin/circles/${encodeURIComponent(circleId)}/members/${encodeURIComponent(userId)}/role`, {
    method: 'PUT',
    body: JSON.stringify({ role }),
  })
}

export interface CirclePostHighlightResult {
  id: string
  is_pinned: boolean
  is_featured: boolean
  circle_pinned_at: string | null
  circle_pinned_until: string | null
  circle_featured_at: string | null
  circle_featured_until: string | null
  circle_pin_order: number
}

export async function highlightCirclePost(
  circleId: string,
  postId: string,
  payload: { pinned?: boolean; featured?: boolean; pin_order?: number; pinned_days?: number | null; featured_days?: number | null },
): Promise<CirclePostHighlightResult> {
  return adminRequest(`/admin/circles/${encodeURIComponent(circleId)}/posts/${encodeURIComponent(postId)}/highlight`, {
    method: 'PUT',
    body: JSON.stringify(payload),
  }) as Promise<CirclePostHighlightResult>
}

export interface CircleModerationLogRow {
  id: number
  circle_id: string | null
  circle_name: string | null
  post_id: string | null
  post_title: string | null
  actor_type: 'user' | 'admin' | 'system'
  actor_name: string | null
  action: string
  action_label: string
  metadata: Record<string, unknown> | null
  created_at: string | null
}

export interface CircleModerationLogFilters {
  circle_id?: string
  action?: string
  actor_type?: string
  page?: number
  page_size?: number
}

export async function listCircleModerationLogs(filters: CircleModerationLogFilters = {}): Promise<{
  items: CircleModerationLogRow[]
  pagination: { page: number; page_size: number; total: number; has_more: boolean }
}> {
  return adminRequest(`/admin/circle-moderation-logs${query({
    circle_id: filters.circle_id,
    action: filters.action,
    actor_type: filters.actor_type,
    page: filters.page,
    page_size: filters.page_size,
  })}`) as Promise<{
    items: CircleModerationLogRow[]
    pagination: { page: number; page_size: number; total: number; has_more: boolean }
  }>
}

export type RiderStatus = 'pending' | 'approved' | 'rejected'

export interface RiderApplicationRow {
  id: string
  user: { id: string | null; nickname: string | null }
  campus: { id: number; name: string } | null
  real_name: string
  phone: string
  student_no: string
  id_card_no: string
  id_card_front_url: string
  id_card_back_url: string
  student_card_url: string | null
  status: RiderStatus
  review_note: string | null
  reviewed_at: string | null
  created_at: string | null
}

export async function listRiderApplications(filters: { status?: string; campus_id?: number; keyword?: string } = {}): Promise<{
  items: RiderApplicationRow[]
  counts: Record<RiderStatus, number>
}> {
  return adminRequest(`/admin/rider-applications${query({
    status: filters.status,
    campus_id: filters.campus_id,
    keyword: filters.keyword,
  })}`)
}

export async function reviewRiderApplication(id: string, decision: 'approve' | 'reject', note?: string): Promise<{ application: RiderApplicationRow }> {
  return adminRequest(`/admin/rider-applications/${encodeURIComponent(id)}/review`, {
    method: 'POST',
    body: JSON.stringify({ decision, note: note ?? null }),
  })
}