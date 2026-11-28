import { apiRequest } from '@/api/http'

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
export interface CampusAddressConfig {
  campus: { id: string; name: string; province: string | null; city: string | null; district: string | null } | null
  settings: CampusAddressSettings
  requires_node: boolean
  nodes: CampusAddressNode[]
}

export function getCampusAddressConfig(token: string) {
  return apiRequest<CampusAddressConfig>({ path: '/campus-address', accessToken: token })
}
