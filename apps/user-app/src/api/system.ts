import { apiRequest } from '@/api/http'

export interface SystemVersion {
  release: string
  short: string
  environment: string
}

export function getSystemVersion() {
  return apiRequest<SystemVersion>({ path: '/system/version' })
}