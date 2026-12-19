import type { HallTask } from '../api/tasks'
import { timestampMs } from './dateTime'

export function taskDeadline(task: Pick<HallTask, 'completion_window_hours' | 'submit_ends_at' | 'current_cycle'>, now: number) {
  const cycleEnd = task.current_cycle?.ends_at
  const end = Math.min(
    now + task.completion_window_hours * 3600000,
    timestampMs(task.submit_ends_at),
    cycleEnd ? timestampMs(cycleEnd) : Infinity,
  )
  return Number.isFinite(end) ? new Date(end).toISOString() : null
}
