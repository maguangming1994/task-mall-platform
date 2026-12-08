import { adminRequest } from './admin'

export type LiveCodeStatus = 'active' | 'disabled'

export interface LiveCodeRow {
  id: string
  title: string
  qr_image_url: string
  status: LiveCodeStatus
  scan_count: number
  minicode_url: string
  page_url: string
  created_at: string | null
  updated_at: string | null
}

export interface LiveCodeInput {
  title: string
  qr_image_url: string
  status?: LiveCodeStatus
}

export async function listLiveCodes(
  filters: { keyword?: string; status?: LiveCodeStatus } = {},
): Promise<{ items: LiveCodeRow[] }> {
  const query = new URLSearchParams()
  if (filters.keyword) query.set('keyword', filters.keyword)
  if (filters.status) query.set('status', filters.status)
  const suffix = query.toString()
  return adminRequest(`/admin/live-codes${suffix ? `?${suffix}` : ''}`)
}

export async function createLiveCode(input: LiveCodeInput) {
  return adminRequest<{ live_code: LiveCodeRow }>('/admin/live-codes', {
    method: 'POST',
    body: JSON.stringify(input),
  })
}

export async function updateLiveCode(
  id: string,
  input: Partial<LiveCodeInput>,
) {
  return adminRequest<{ live_code: LiveCodeRow }>(`/admin/live-codes/${encodeURIComponent(id)}`, {
    method: 'PUT',
    body: JSON.stringify(input),
  })
}

export async function deleteLiveCode(id: string) {
  return adminRequest<{ deleted: boolean }>(`/admin/live-codes/${encodeURIComponent(id)}`, {
    method: 'DELETE',
  })
}