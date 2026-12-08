import { apiRequest } from '@/api/http'

export interface LiveCodeDetail {
  id: string
  title: string
  qr_image_url: string
  scan_count: number
}

export function getLiveCode(id: string) {
  return apiRequest<LiveCodeDetail>({ path: `/live-codes/${encodeURIComponent(id)}` })
}