import { adminRequest, adminRequestBlob } from './admin'

export type CampusAddressMode = 'default' | 'specific'
export interface CampusAddressSettings {
  address_mode: CampusAddressMode
  delivery_fee_mode: CampusAddressMode
  runner_fee_mode: CampusAddressMode
}
export interface CampusAddressNode {
  id: string
  parent_id: string | null
  level: 2 | 3
  name: string
  path: string[]
  delivery_fee_cents: number | null
  runner_fee_cents: number | null
  status: 'active' | 'disabled'
  sort_order: number
  children?: CampusAddressNode[]
}
export interface CampusAddressOverview {
  campus: { id: string; name: string }
  settings: CampusAddressSettings
  nodes: CampusAddressNode[]
}
export interface CampusAddressNodeInput {
  campus_id: string
  parent_id?: string | null
  name: string
  delivery_fee_cents?: number | null
  runner_fee_cents?: number | null
  status?: 'active' | 'disabled'
  sort_order?: number
}
export interface CampusAddressFeePreviewRow {
  row: number
  node_id: string
  node_name: string
  path: string
  old_delivery_fee_cents: number | null
  delivery_fee_cents: number | null
  old_runner_fee_cents: number | null
  runner_fee_cents: number | null
  errors: string[]
}
export interface CampusAddressFeePreview {
  preview_token: string
  rows: CampusAddressFeePreviewRow[]
  error_count: number
  change_count: number
  expires_at: string
}

const withCampus = (path: string, campusId: string) => `${path}?campus_id=${encodeURIComponent(campusId)}`

export function getCampusAddressOverview(campusId: string) {
  return adminRequest<CampusAddressOverview>(withCampus('/admin/campus-address', campusId))
}
export function saveCampusAddressSettings(campusId: string, settings: CampusAddressSettings) {
  return adminRequest<CampusAddressSettings>('/admin/campus-address/settings', { method: 'PUT', body: JSON.stringify({ campus_id: campusId, ...settings }) })
}
export function createCampusAddressNode(input: CampusAddressNodeInput) {
  return adminRequest<CampusAddressNode>('/admin/campus-address/nodes', { method: 'POST', body: JSON.stringify(input) })
}
export function batchCreateCampusAddressNodes(input: Omit<CampusAddressNodeInput, 'name'> & { names: string[] }) {
  return adminRequest<{ items: CampusAddressNode[]; created_count: number; skipped_names: string[] }>('/admin/campus-address/nodes/batch', { method: 'POST', body: JSON.stringify(input) })
}
export function updateCampusAddressNode(id: string, input: CampusAddressNodeInput) {
  return adminRequest<CampusAddressNode>(`/admin/campus-address/nodes/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(input) })
}
export function downloadCampusAddressFeeTemplate(campusId: string) {
  return adminRequestBlob(withCampus('/admin/campus-address/fees/template', campusId))
}
export function previewCampusAddressFees(campusId: string, file: File) {
  const body = new FormData()
  body.append('campus_id', campusId)
  body.append('file', file)
  return adminRequest<CampusAddressFeePreview>('/admin/campus-address/fees/preview', { method: 'POST', body })
}
export function commitCampusAddressFees(campusId: string, previewToken: string) {
  return adminRequest<{ updated_count: number; previewed_count: number }>('/admin/campus-address/fees/commit', { method: 'POST', body: JSON.stringify({ campus_id: campusId, preview_token: previewToken, confirmed: true }) })
}
