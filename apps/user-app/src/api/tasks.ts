import { apiRequest } from '@/api/http'
import { buildQueryString } from '@/utils/query'

export interface TaskReward { type: 'points' | 'coupon' | 'wallet_balance'; points?: number; balance_amount?: number; quantity?: number; coupon_template_id?: string }
export interface TaskRewardDelivery {
  id: string
  asset_type: 'points' | 'wallet_cash' | 'coupon'
  amount: number
  status: 'pending' | 'failed' | 'delivered'
  attempt_count: number
  delivered_at: string | null
}
export interface TaskClaimRewardSummary { reward_status: string; items: TaskRewardDelivery[] }
export interface PublicDataVerificationConfig { enabled: boolean; relative_threshold_percent: number; absolute_threshold: number }
export type PublicDataMetricKey = 'like' | 'comment' | 'collect' | 'share' | 'play' | 'view'
export interface PublicDataMetricValues { like: number | null; comment: number | null; collect: number | null; share: number | null; play: number | null; view: number | null }
export interface PublicDataSourceState { status: 'pending' | 'running' | 'succeeded' | 'failed' | 'unavailable'; metrics: PublicDataMetricValues; raw_metrics: Record<string, unknown>; error: string | null; started_at: string | null; finished_at: string | null }
export interface PublicDataComparison { link_value: number | null; ocr_value: number | null; absolute_difference: number | null; relative_difference_percent: number | null; status: 'compared' | 'missing_source'; warning: boolean }
export interface PublicDataVerification {
  id: string
  original_url: string
  normalized_url: string | null
  note_id: string | null
  screenshot_file_id: string
  threshold_snapshot: { relative_threshold_percent: number; absolute_threshold: number }
  link: PublicDataSourceState
  ocr: PublicDataSourceState
  ocr_text: string | null
  source_state: 'pending' | 'dual_source' | 'link_only' | 'ocr_only' | 'unavailable'
  comparisons: Partial<Record<PublicDataMetricKey, PublicDataComparison>>
  warning_count: number
  compared_at: string | null
  created_at: string | null
}
export interface TaskClaimWorkflow {
  primary_action: { code: 'submit' | 'resubmit_failed_steps' | 'withdraw' | 'appeal' | 'view_rewards' | 'wait'; label: string }
  allowed_actions: string[]
  editable_step_ids: string[]
  locked_step_ids: string[]
  revision_only: boolean
  message: string
}
export interface TaskStepReviewResult { step_id: string; step_title: string; decision: 'approve' | 'reject'; reason_code: string | null; note: string | null }
export type TaskStepKind = 'instruction' | 'link' | 'qr_code' | 'copy_text' | 'image_guide' | 'verification_image' | 'form_input' | 'confirmation'
export interface TaskStep { id: string; kind?: TaskStepKind; title: string; description?: string | null; input_type: 'none' | 'text' | 'image' | 'text_image' | 'link'; required: boolean; link_url?: string | null; copy_text?: string | null; example_image_url?: string | null; example_video_url?: string | null; button_text?: string | null; placeholder?: string | null; min_files?: number; max_files?: number }
export interface HallTask {
  dispatch_mode?: 'public' | 'assigned'
  dispatch_accept?: 'race' | 'confirm' | 'direct'
  cycle_key: string
  account_batch?: { platform:string; limit:number; followers:number }
  id: string
  talent_only?: boolean
  talent_category_code?: string | null
  talent_category_name?: string | null
  min_level_code?: string | null
  min_level_name?: string | null
  title: string
  description: string
  description_text?: string
  cover_image_url?: string | null
  category: string
  task_type: string
  tags: string[]
  participation_mode: string
  rewards: TaskReward[]
  rules: Array<string | Record<string, unknown>>
  steps: TaskStep[]
  remaining_reward_slots: number
  completed_user_count: number
  pass_rate_percent: number | null
  average_completion_minutes: number | null
  average_review_minutes: number | null
  view_count: number
  completion_window_hours: number
  submission_limit: number
  review_deadline_hours: number
  appeal_deadline_days: number
  claim_ends_at: string
  submit_ends_at: string
  published_at?: string | null
  location_text?: string | null
  urgent?: boolean
  bounty?: boolean
  /** 平台投放任务：strict 校区下可跨校展示 */
  is_platform_wide?: boolean
  gallery?: string[]
  publisher: { id?: string | null; publisher_type?: string; display_name: string; publisher_badge: string | null; verification_status: string; avatar_url?: string | null; credit_score?: number | null; masked?: boolean } | null
  /** 未接单阶段不返回发布人信息 */
  publisher_hidden?: boolean
  /** 未接单阶段隐藏素材包 */
  material_pack_hidden?: boolean
  /** 任务关键信息（发布人 / 素材包）是否已解锁 */
  key_info_visible?: boolean
  key_info_hint?: string | null
  viewer_stage?: 'guest' | 'unclaimed' | 'claimed'
  can_claim: boolean
  claim_unavailable_reason: string | null
  claim_block_message?: string | null
  current_cycle?: TaskClaim['current_cycle']
  /** 达人专属任务：非达人可见但锁定，前端应引导去认证而不是直接报错 */
  requires_talent?: boolean
  talent_module_enabled?: boolean
  /** 培训考核：未通过时接单按钮引导去学习考试 */
  training?: {
    required: boolean
    passed: boolean
    requirement_id: string | null
    title: string | null
    message: string | null
    /** 需要学习的课程包与考试卷信息，用于在接单区说明「学什么、考什么」 */
    course_title?: string | null
    lesson_count?: number
    paper_title?: string | null
    pass_score?: number | null
  } | null
}
export interface WithdrawalNotice { id: string; user_masked: string; withdrawal_amount: number; completed_at: string }
export interface TaskActivityEvent {
  id: string
  type: 'completed' | 'published'
  actor_masked: string
  action_text: string
  task_title: string
  reward_text: string
  occurred_at: string
}
export interface HallLevelOption { code: string; name: string; min_growth_score: number }
export interface HallListResponse {
  items: HallTask[]
  levels: HallLevelOption[]
  withdrawal_notices: WithdrawalNotice[]
  activity_feed: TaskActivityEvent[]
  /** 达人任务大厅（scope=talent）返回的达人任务类目 */
  task_categories?: Array<{ code: string; name: string; color: string | null; description: string | null }>
  pagination: { page: number; page_size: number; total: number }
}
export type HallSort = 'default' | 'latest' | 'reward'
export interface TaskClaim {
  batch_ref?: string
  selected_account?: { nickname:string; handle:string; platform:string }
  participation_mode?: string | null
  id: string
  task_id: string
  title: string
  description: string
  description_text?: string
  category: string
  talent_only?: boolean
  talent_category_code?: string | null
  talent_category_name?: string | null
  min_level_name?: string | null
  task_type: string
  tags: string[]
  steps: TaskStep[]
  rules: Array<string | Record<string, unknown>>
  attachment_rules: Record<string, unknown>
  public_data_verification?: PublicDataVerificationConfig
  enrollment_source: string
  cycle_key: string
  cycle_starts_at?: string | null
  cycle_ends_at?: string | null
  current_cycle?: { key: string; starts_at: string | null; ends_at: string | null; progress_target: number; progress_event_type: string | null }
  progress?: { current: number; target: number; percent: number; last_progress_at: string | null }
  status: string
  execution_status: string
  execution_status_label: string
  review_status: string | null
  review_status_label: string | null
  workflow: TaskClaimWorkflow
  slot_status: string
  cancel_count: number
  submission_count: number
  submission_limit: number
  reward_status: string
  appeal_count: number
  appeal_limit: number
  completion_deadline_at: string
  rewards: TaskReward[]
  created_at: string
  current_submission: { id: string; submission_no: number; status: string; submitted_at: string; review_due_at: string; review_started_at: string | null; revision_step_ids: string[]; public_data_verification: PublicDataVerification | null } | null
  last_review: { decision: string; reason_code: string | null; note: string | null; reviewed_at: string; step_results: TaskStepReviewResult[] } | null
  /** 本次领取专属的素材组：一人一组，组内每个槽位一张图。 */
  material_set?: TaskMaterialSet | null
}

export interface TaskMaterialSet {
  id: string
  set_no: number
  batch_name: string | null
  viewed_at: string | null
  slots: Array<{ slot_key: string; slot_label: string; file_id: string | null; url: string | null; download_url?: string | null }>
}

export function listHallTasks(filters: { category?: string; level_code?: string; claimable_only?: boolean; keyword?: string; sort?: HallSort; talent_category?: string; scope?: 'talent' } = {}, accessToken?: string | null) {
  const suffix = buildQueryString({
    category: filters.category,
    level_code: filters.level_code,
    claimable_only: filters.claimable_only ? 1 : undefined,
    keyword: filters.keyword,
    sort: filters.sort && filters.sort !== 'default' ? filters.sort : undefined,
    talent_category: filters.talent_category,
    scope: filters.scope,
  })
  return apiRequest<HallListResponse>({ path: `/tasks${suffix ? `?${suffix}` : ''}`, accessToken })
}
export async function getHallTask(taskId: string, accessToken?: string | null) {
  const task = await apiRequest<HallTask>({ path: `/tasks/${taskId}`, accessToken })
  // Published task snapshots can omit optional lists.
  return { ...task, steps: task.steps ?? [], rules: task.rules ?? [], tags: task.tags ?? [], rewards: task.rewards ?? [] }
}
export function declineTaskInvite(accessToken: string, taskId: string) {
  return apiRequest({path: '/tasks/'+taskId+'/decline', method:'POST', accessToken})
}
export function claimTask(token: string, taskId: string, idempotencyKey = `task-claim-${Date.now()}-${Math.random().toString(36).slice(2)}`) {
  return apiRequest<TaskClaim>({ path: `/tasks/${taskId}/claims`, method: 'POST', accessToken: token, headers: { 'Idempotency-Key': idempotencyKey } })
}
export function listMyTaskClaims(token: string, group = '') {
  return apiRequest<{ items: TaskClaim[] }>({ path: `/task-claims${group ? `?group=${group}` : ''}`, accessToken: token })
}
export function getTaskClaim(token: string, claimId: string) { return apiRequest<TaskClaim>({ path: `/task-claims/${claimId}`, accessToken: token }) }
export function markTaskMaterialViewed(token: string, claimId: string) {
  return apiRequest<{ viewed_at: string; material_set?: TaskMaterialSet }>({ path: `/task-claims/${claimId}/material-viewed`, method: 'POST', accessToken: token, data: {} })
}
export function cancelTaskClaim(token: string, claimId: string) {
  return apiRequest<TaskClaim>({ path: `/task-claims/${claimId}/cancel`, method: 'POST', accessToken: token, data: { reason: '用户在未开始任务前主动取消。' }, headers: { 'Idempotency-Key': `task-cancel-${Date.now()}-${Math.random().toString(36).slice(2)}` } })
}

export interface TaskSubmission {
  id: string
  task_claim_id: string
  submission_no: number
  status: string
  content: { text: string | null; fields: Record<string, unknown> }
  file_ids: string[]
  play_count?: number
  view_count?: number
  public_data_verification?: PublicDataVerification | null
  submitted_at: string
  review_due_at: string
}

export function submitTaskClaim(token: string, claimId: string, text: string, fileIds: string[] = [], fields: Record<string, unknown> = {}, measurements: { play_count?: number; view_count?: number } = {}, publicData: { url: string; screenshot_file_id: string } | null = null) {
  return apiRequest<TaskSubmission>({
    path: `/task-claims/${claimId}/submissions`, method: 'POST', accessToken: token,
    data: { text, fields, file_ids: fileIds, ...measurements, ...(publicData ? { public_data: publicData } : {}) },
    headers: { 'Idempotency-Key': `task-submit-${Date.now()}-${Math.random().toString(36).slice(2)}` },
  })
}

export function listTaskSubmissions(token: string, claimId: string) {
  return apiRequest<{ items: TaskSubmission[] }>({ path: `/task-claims/${claimId}/submissions`, accessToken: token })
}

export function withdrawTaskSubmission(token: string, submissionId: string) {
  return apiRequest<TaskSubmission>({
    path: `/task-submissions/${submissionId}/withdraw`, method: 'POST', accessToken: token,
    data: { reason: '用户在审核开始前主动撤回材料。' },
    headers: { 'Idempotency-Key': `task-withdraw-${Date.now()}-${Math.random().toString(36).slice(2)}` },
  })
}

export function getTaskClaimRewards(token: string, claimId: string) {
  return apiRequest<TaskClaimRewardSummary>({ path: `/task-claims/${claimId}/rewards`, accessToken: token })
}

export function appealTaskClaim(token: string, claimId: string, reason: string, evidenceFileIds: string[] = []) {
  return apiRequest<{ id: string; status: string }>({
    path: `/task-claims/${claimId}/appeals`, method: 'POST', accessToken: token,
    data: { reason, evidence_file_ids: evidenceFileIds },
    headers: { 'Idempotency-Key': `task-appeal-${Date.now()}-${Math.random().toString(36).slice(2)}` },
  })
}

export function reportTask(token: string, taskId: string, reason: string, description: string) {
  return apiRequest<{ id: string; status: string }>({
    path: `/tasks/${taskId}/reports`, method: 'POST', accessToken: token,
    data: { reason, description, evidence_file_ids: [] },
    headers: { 'Idempotency-Key': `task-report-${Date.now()}-${Math.random().toString(36).slice(2)}` },
  })
}
