import { adminRequest } from './admin'

export type AgentStorageScope = 'region' | 'campus'

export interface AgentStorageConfig {
  agent_id: string
  provider: string
  enabled: boolean
  configured: boolean
  endpoint: string | null
  region: string | null
  bucket: string | null
  private_bucket: string | null
  public_base_url: string | null
  access_key_configured: boolean
  access_key_masked: string | null
  secret_key_configured: boolean
  last_tested_at: string | null
  last_test_status: string | null
  last_test_message: string | null
}

export interface AgentStorageInput {
  enabled: boolean
  endpoint: string | null
  region: string | null
  bucket: string | null
  private_bucket: string | null
  public_base_url: string | null
  access_key?: string
  secret_key?: string
}

const segments: Record<AgentStorageScope, string> = {
  region: 'region-agents',
  campus: 'campus-agents',
}

function storagePath(scope: AgentStorageScope, id: string) {
  return `/admin/${segments[scope]}/${encodeURIComponent(id)}/storage`
}

export function getAgentStorage(scope: AgentStorageScope, id: string) {
  return adminRequest<AgentStorageConfig>(storagePath(scope, id))
}

export function updateAgentStorage(scope: AgentStorageScope, id: string, input: AgentStorageInput) {
  return adminRequest<AgentStorageConfig>(storagePath(scope, id), {
    method: 'PUT',
    body: JSON.stringify(input),
  })
}

export function testAgentStorage(scope: AgentStorageScope, id: string) {
  return adminRequest<{ ok: boolean; message: string }>(`${storagePath(scope, id)}/test`, {
    method: 'POST',
  })
}
