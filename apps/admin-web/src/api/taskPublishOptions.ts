import { adminRequest } from './admin'

export interface TaskPublishScenario {
  id: number
  code: string
  name: string
  description: string | null
  talent_only: boolean
  sort: number
  enabled: boolean
}

export interface TaskPublishTag {
  id: number
  name: string
  sort: number
  enabled: boolean
}

export interface TaskPublishOptions {
  scenarios: TaskPublishScenario[]
  tags: TaskPublishTag[]
}

export interface TaskPublishScenarioInput {
  code: string
  name: string
  description: string
  talent_only: boolean
  sort: number
  enabled: boolean
}

export interface TaskPublishTagInput {
  name: string
  sort: number
  enabled: boolean
}

export function getTaskPublishOptions(): Promise<TaskPublishOptions> {
  return adminRequest('/admin/task-publish-options')
}

export function createTaskPublishScenario(input: TaskPublishScenarioInput): Promise<{ scenario: TaskPublishScenario }> {
  return adminRequest('/admin/task-publish-options/scenarios', { method: 'POST', body: JSON.stringify(input) })
}

export function updateTaskPublishScenario(id: number, input: TaskPublishScenarioInput): Promise<{ scenario: TaskPublishScenario }> {
  return adminRequest(`/admin/task-publish-options/scenarios/${id}`, { method: 'PUT', body: JSON.stringify(input) })
}

export function createTaskPublishTag(input: TaskPublishTagInput): Promise<{ tag: TaskPublishTag }> {
  return adminRequest('/admin/task-publish-options/tags', { method: 'POST', body: JSON.stringify(input) })
}

export function updateTaskPublishTag(id: number, input: TaskPublishTagInput): Promise<{ tag: TaskPublishTag }> {
  return adminRequest(`/admin/task-publish-options/tags/${id}`, { method: 'PUT', body: JSON.stringify(input) })
}
