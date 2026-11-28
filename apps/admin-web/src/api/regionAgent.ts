import { adminRequest } from './admin'

export type RegionLevel = 'province' | 'city' | 'district'

export interface RegionAssignment {
  level: RegionLevel
  province: string
  city: string | null
  district: string | null
  label: string
}

export interface RegionAgentItem {
  id: string
  account: string
  display_name: string
  email: string | null
  status: 'active' | 'disabled'
  requires_mfa: boolean
  last_login_at: string | null
  campuses_count: number
  covered_users_count: number
  assignments: RegionAssignment[]
}

export interface RegionAgentListResult {
  items: RegionAgentItem[]
  pagination: { page: number; page_size: number; total: number; last_page: number }
  summary: {
    total: number
    active: number
    unassigned: number
    province_agents: number
    city_agents: number
    district_agents: number
  }
}

export interface RegionOption {
  province: string
  city: string | null
  district: string | null
}

export function listRegionAgents(filters: {
  keyword?: string
  status?: string
  level?: string
  assignment?: string
  page?: number
  page_size?: number
}) {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  return adminRequest<RegionAgentListResult>(`/admin/region-agents?${query.toString()}`)
}

export function listRegionAgentRegions() {
  return adminRequest<{ items: RegionOption[] }>('/admin/region-agent-regions')
}

export interface RegionDealerDiscounts {
  province_bps: number
  city_bps: number
  district_bps: number
}

export function getRegionDealerDiscounts() {
  return adminRequest<{ value: RegionDealerDiscounts; version: number | null; source: string }>('/admin/region-dealer-discounts')
}

export function updateRegionDealerDiscounts(input: RegionDealerDiscounts & { reason: string }) {
  return adminRequest<{ value: RegionDealerDiscounts; version: number; source: string }>('/admin/region-dealer-discounts', {
    method: 'PUT',
    body: JSON.stringify(input),
  })
}

export function updateRegionAgentAssignments(
  id: string,
  input: {
    assignments: Array<Omit<RegionAssignment, 'label'>>
    reason: string
  },
) {
  return adminRequest<RegionAgentItem>(`/admin/region-agents/${encodeURIComponent(id)}/assignments`, {
    method: 'PUT',
    body: JSON.stringify(input),
  })
}
