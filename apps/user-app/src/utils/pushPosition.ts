import type { PushPosition } from '@/api/push'

const reasons = {
  released: '已放弃',
  expired: '已到期',
  task_closed: '任务已关闭',
  team_closed: '团队已停用',
  membership_ended: '成员资格已结束',
}

export function positionLabel(position: PushPosition, expired: boolean) {
  if (position.status !== 'active') return position.close_reason ? reasons[position.close_reason] || '已关闭' : '已关闭'
  if (position.task?.status !== 'published') return '任务已关闭'
  if (expired) return '已到期'
  switch (position.latest_submission?.status) {
    case 'pending': return '待审核'
    case 'approved': return '已通过'
    case 'rejected': return '已驳回'
    default: return '进行中'
  }
}

export function positionDeadline(position: PushPosition): string | null {
  const slot = position.expires_at
  const task = position.task?.ends_at
  if (!slot || !task) return slot || task || null
  return Date.parse(slot) <= Date.parse(task) ? slot : task
}

export function positionUnavailable(position: PushPosition, now: number) {
  if (position.status !== 'active' || position.task?.status !== 'published') return true
  const deadline = positionDeadline(position)
  return deadline !== null && Date.parse(deadline) <= now
}
