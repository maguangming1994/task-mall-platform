import { apiRequest } from '@/api/http'
import { buildQueryString } from '@/utils/query'

export type CalendarEventType = 'semester' | 'holiday' | 'exam' | 'activity' | 'other'

export interface CampusCalendarEvent {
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

export function listCampusCalendar(params: { month?: string; type?: string; from?: string; to?: string } = {}, accessToken?: string | null) {
  const query = buildQueryString(params)
  return apiRequest<CampusCalendarResult>({
    path: `/campus-calendar${query ? `?${query}` : ''}`,
    accessToken,
  })
}