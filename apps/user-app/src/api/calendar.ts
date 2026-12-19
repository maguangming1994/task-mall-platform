import { apiRequest } from '@/api/http'
import { buildQueryString } from '@/utils/query'

export type CalendarEventType = 'semester' | 'holiday' | 'exam' | 'activity' | 'other'

export interface CampusCalendarEvent {
  id: number
  campus_id: number | null
  title: string
  type: CalendarEventType
  start_date: string
  start_time: string | null
  end_date: string | null
  semester: string | null
  week_no: number | null
  location: string | null
  description: string | null
  is_published: boolean
  sort_order: number
}

export interface CampusCalendarMeta {
  campus: { id: number; name: string } | null
  semester: string | null
  current_week: number | null
  week_start_date: string | null
}

export interface CampusCalendarResult {
  items: CampusCalendarEvent[]
  meta: CampusCalendarMeta
}

export interface CalendarDetail {
  event: CampusCalendarEvent
  starts_at: string | null
  reminder_minutes: number
}

export function getCalendarEvent(id: number, accessToken?: string | null) {
  return apiRequest<CalendarDetail>({ path: '/campus-calendar/' + id, accessToken })
}

export function setCalendarReminder(id: number, minutes: number, accessToken: string) {
  return apiRequest<{ reminder_minutes: number }>({
    path: '/campus-calendar/' + id + '/reminder',
    method: 'PUT', accessToken, data: { minutes },
  })
}

export function listCampusCalendar(params: { month?: string; type?: string; from?: string; to?: string } = {}, accessToken?: string | null) {
  const query = buildQueryString(params)
  return apiRequest<CampusCalendarResult>({
    path: `/campus-calendar${query ? `?${query}` : ''}`,
    accessToken,
  })
}
