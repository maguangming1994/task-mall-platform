import { apiRequest } from '@/api/http'

export type PosterBackgroundType = 'gradient' | 'image' | 'solid'

export interface PosterTemplate {
  public_id: string
  code: string
  name: string
  canvas_width: number
  canvas_height: number
  background_type: PosterBackgroundType
  background_value: Record<string, unknown> | null
  banner_config: Record<string, unknown> | null
  body_config: Record<string, unknown> | null
  qrcode_config: Record<string, unknown> | null
}

export interface PosterTemplateResponse {
  template: PosterTemplate
  matched_date: string
  is_date_specific: boolean
}

export function getPosterTemplate(code: string, date?: string, campusId?: number | null) {
  const params = new URLSearchParams()
  if (date) params.set('date', date)
  if (campusId) params.set('campus_id', String(campusId))
  const query = params.toString()
  const path = `/poster-templates/${code}${query ? `?${query}` : ''}`
  return apiRequest<PosterTemplateResponse>({ path })
}
