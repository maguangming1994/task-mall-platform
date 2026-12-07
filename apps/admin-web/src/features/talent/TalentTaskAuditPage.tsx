import { TaskAuditPage } from '../tasks/TaskAuditPage'

/**
 * 达人任务独立审核页：仅展示达人专属任务（talent_only=true）的提交记录，
 * 复用任务审核的审核/批量通过能力，与普通任务审核队列相互独立。
 */
export function TalentTaskAuditPage() {
  return <TaskAuditPage talentOnly />
}