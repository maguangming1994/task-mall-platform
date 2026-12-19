import { apiRequest } from '@/api/http'

export type ExamQuestionType = 'single' | 'judge' | 'fill'

export interface ExamRequirementCard {
  history?: Array<{ id: string; score: number; submitted_at: string }>
  id: string
  category: string
  category_label: string
  title: string
  description: string | null
  // ready_retry：资格已过期或次数用尽但允许续考一次
  status: 'not_started' | 'learning' | 'locked' | 'passed' | 'ready_retry'
  paper: {
    title: string
    pass_score: number
    duration_minutes: number
    max_attempts: number
    question_count: number
  }
  learning: { completed: number; total: number; required: boolean }
  attempts_left: number
  qualification: { score: number; passed_at: string | null; expires_at: string | null } | null
}

export interface ExamMaterialSummary {
  id: string
  type: 'course_lesson' | 'article'
  title: string
  cover_url: string | null
  duration_seconds: number
  completed: boolean
  progress_percent: number
}

export interface ExamAttemptSummary {
  id: string
  status: string
  score: number
  submitted_at: string | null
}

export interface ExamRequirementDetail extends Omit<ExamRequirementCard, 'paper'> {
  paper: ExamRequirementCard['paper'] & { id: string; total_score: number }
  materials: ExamMaterialSummary[]
  learning: { required: boolean; completed: number; total: number; done: boolean }
  qualification: { score: number; passed_at: string | null; expires_at: string | null } | null
  attempts: ExamAttemptSummary[]
  attempts_left: number
  can_start: boolean
  start_block_reason: string | null
}

export interface ExamMaterialDetail {
  id: string
  requirement: { id: string; title: string }
  type: 'course_lesson' | 'article'
  title: string
  content: string | null
  media_url: string | null
  cover_url: string | null
  duration_seconds: number
  progress: {
    position_seconds: number
    scroll_percent: number
    dwell_seconds: number
    completed: boolean
  }
}

export interface ExamQuestion {
  id: string
  type: ExamQuestionType
  stem: string
  options: Array<{ key: string; text: string }>
  score: number
}

export interface ExamAttemptPaper {
  requirement_id?: string | null
  attempt_id: string
  paper: { title: string; pass_score: number; duration_minutes: number; total_score: number }
  expires_at: string | null
  questions: ExamQuestion[]
  /** 断点续考回传的已保存作答。 */
  answers?: Record<string, string>
}

export interface ExamResultDetail {
  question_id: string
  type: ExamQuestionType
  stem: string
  picked: string
  answer: string[]
  correct: boolean
  score: number
  earned: number
  analysis: string | null
}

export interface ExamResult {
  requirement_id?: string | null
  attempt_id: string
  status: 'passed' | 'failed' | 'expired' | 'in_progress'
  score: number
  passed: boolean
  pass_score: number | null
  earned_points: number
  total_points: number
  submitted_at: string | null
  detail: ExamResultDetail[]
  remaining_attempts?: number | null
  /** 规则在考试途中被停用时为 false：成绩保留但不发放接单资格 */
  qualification_granted?: boolean | null
  qualification_note?: string | null
}

export function listExamRequirements(accessToken: string, history = false) {
  return apiRequest<{ items: ExamRequirementCard[] }>({ path: history ? '/exam/requirements?history=1' : '/exam/requirements', accessToken })
}

export function getExamRequirement(requirementId: string, accessToken: string) {
  return apiRequest<ExamRequirementDetail>({ path: `/exam/requirements/${requirementId}`, accessToken })
}

export function getExamMaterial(materialId: string, accessToken: string) {
  return apiRequest<ExamMaterialDetail>({ path: `/exam/materials/${materialId}`, accessToken })
}

export function saveExamProgress(
  materialId: string,
  payload: { position_seconds?: number; duration_seconds?: number; scroll_percent?: number; dwell_seconds?: number },
  accessToken: string,
) {
  return apiRequest<{
    material_id: string
    completed: boolean
    progress_percent: number
    requirement_progress: { completed: number; total: number; done: boolean }
  }>({ path: `/exam/materials/${materialId}/progress`, method: 'PUT', data: payload, accessToken })
}

export function startExam(requirementId: string, accessToken: string) {
  return apiRequest<ExamAttemptPaper>({ path: `/exam/requirements/${requirementId}/attempts`, method: 'POST', accessToken })
}

export function getExamAttempt(attemptId: string, accessToken: string) {
  return apiRequest<ExamAttemptPaper | ExamResult>({ path: `/exam/attempts/${attemptId}`, accessToken })
}

export function submitExam(attemptId: string, answers: Record<string, string>, accessToken: string) {
  return apiRequest<ExamResult>({
    path: `/exam/attempts/${attemptId}/submit`,
    method: 'POST',
    data: { answers },
    accessToken,
  })
}

/** 保存答题草稿：仅进行中的答卷有效，刷新或换端后可续考。 */
export function saveExamAnswers(attemptId: string, answers: Record<string, string>, accessToken: string) {
  return apiRequest<{ attempt_id: string; answered: number; saved_at: string }>({
    path: `/exam/attempts/${attemptId}/answers`,
    method: 'PUT',
    data: { answers },
    accessToken,
  })
}

export function listExamAttempts(accessToken: string) {
  return apiRequest<{ items: Array<{ id: string; paper: string | null; requirement: string | null; category: string | null; status: string; score: number; started_at: string | null; submitted_at: string | null }> }>(
    { path: '/exam/attempts', accessToken },
  )
}

export function listExamQualifications(accessToken: string) {
  return apiRequest<{ items: Array<{ requirement_id: string | null; requirement: string | null; category: string | null; paper: string | null; score: number; status: string; passed_at: string | null; expires_at: string | null }> }>(
    { path: '/exam/qualifications', accessToken },
  )
}
