import { adminRequest, adminRequestBlob } from './admin'

export type ExamQuestionType = 'single' | 'judge' | 'fill'
export type ExamQuestionStatus = 'active' | 'disabled'
export type ExamPaperStatus = 'draft' | 'published' | 'archived'
export type ExamRequirementStatus = 'draft' | 'published' | 'disabled'
export type ExamMaterialMode = 'course' | 'custom' | 'mixed'
export type ExamMaterialType = 'course_lesson' | 'article'

export interface ExamMeta {
  categories: Array<{ value: string; label: string }>
  question_types: Array<{ value: ExamQuestionType; label: string }>
  material_modes: Array<{ value: ExamMaterialMode; label: string }>
  counts: { questions: number; papers: number; requirements: number }
}

export interface ExamQuestionRow {
  id: string
  type: ExamQuestionType
  stem: string
  options: Array<{ key: string; text: string }>
  answer: string[]
  analysis: string | null
  category: string | null
  status: ExamQuestionStatus
  created_at: string | null
}

export interface ExamQuestionPayload {
  type: ExamQuestionType
  stem: string
  options?: Array<{ key: string; text: string }>
  answer: string[]
  analysis?: string | null
  category?: string | null
  status?: ExamQuestionStatus
}

export interface ExamPaperRow {
  id: string
  title: string
  description: string | null
  pass_score: number
  max_attempts: number
  duration_minutes: number
  total_score: number
  question_count: number
  status: ExamPaperStatus
  created_at: string | null
  questions?: Array<{ id: string; score: number; sort_order: number; question: ExamQuestionRow | null }>
}

export interface ExamPaperPayload {
  title: string
  description?: string | null
  pass_score: number
  max_attempts: number
  duration_minutes: number
  status: ExamPaperStatus
  questions: Array<{ id: string; score: number }>
}

export interface ExamMaterialRow {
  id: string
  type: ExamMaterialType
  course_lesson_id: number | null
  title: string
  content: string | null
  media_url: string | null
  cover_url: string | null
  duration_seconds: number
  sort_order: number
}

export interface ExamRequirementRow {
  id: string
  category: string
  category_label: string
  campus_id: number | null
  title: string
  description: string | null
  paper: { id: string; title: string; status: ExamPaperStatus; pass_score: number; question_count: number } | null
  /** 由任务管理页绑定课程包后，学习资料固定为该课程全部课时，考试端只读。 */
  course: { id: string; title: string; lesson_count: number } | null
  material_mode: ExamMaterialMode
  require_materials: boolean
  validity_days: number | null
  status: ExamRequirementStatus
  sort_order: number
  material_count: number
  qualified_count: number
  created_at: string | null
  materials?: ExamMaterialRow[]
}

export interface ExamRequirementPayload {
  category: string
  title: string
  description?: string | null
  paper_id: string
  /** 绑定课程包后，学习资料固定为该课程包全部课时，与任务端接单门槛一致。 */
  course_id?: string | null
  material_mode: ExamMaterialMode
  require_materials: boolean
  validity_days?: number | null
  status: ExamRequirementStatus
  sort_order?: number
  materials: Array<{
    id?: string
    type: ExamMaterialType
    course_lesson_id?: number | null
    title?: string
    content?: string | null
    media_url?: string | null
    cover_url?: string | null
    duration_seconds?: number
  }>
}

export interface ExamCourseOption {
  id: string
  title: string
  lesson_count: number
  cover: string | null
}

export interface ExamCourseLesson {
  id: number
  title: string
  type: 'video' | 'article' | 'quiz'
  duration_seconds: number
  media_url: string | null
  content: string | null
  course_title: string | null
  course_cover: string | null
}

export interface ExamImportResult {
  format: string
  headers: Array<string | number>
  summary: { row_count: number; valid_count: number; invalid_count: number; duplicate_count: number }
  rows: Array<{ row_no: number; type: string | null; stem: string; errors: string[]; duplicate: boolean }>
  batch_id: string | null
}

export interface ExamAttemptRow {
  id: string
  user: { id: string | null; nickname: string | null; phone: string | null }
  paper: string | null
  requirement: string | null
  status: string
  score: number
  earned_points: number
  total_points: number
  started_at: string | null
  submitted_at: string | null
}

export interface ExamQualificationRow {
  id: number
  user: { id: string | null; nickname: string | null; phone: string | null }
  requirement: string | null
  category: string
  paper: string | null
  score: number
  status: string
  passed_at: string | null
  expires_at: string | null
}

export function getExamMeta() {
  return adminRequest<ExamMeta>('/admin/exam/meta')
}

export function listExamQuestions(filters: { type?: string; status?: string; keyword?: string; page?: number; page_size?: number }) {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  const suffix = query.toString()
  return adminRequest<{ items: ExamQuestionRow[]; pagination: { page: number; page_size: number; total: number } }>(
    `/admin/exam/questions${suffix ? `?${suffix}` : ''}`,
  )
}

export function createExamQuestion(input: ExamQuestionPayload) {
  return adminRequest<{ id: string }>('/admin/exam/questions', { method: 'POST', body: JSON.stringify(input) })
}

export function updateExamQuestion(id: string, input: ExamQuestionPayload) {
  return adminRequest<{ id: string }>(`/admin/exam/questions/${id}`, { method: 'PUT', body: JSON.stringify(input) })
}

export function deleteExamQuestion(id: string) {
  return adminRequest<null>(`/admin/exam/questions/${id}`, { method: 'DELETE' })
}

export function importExamQuestions(file: File, dryRun: boolean) {
  const form = new FormData()
  form.append('file', file)
  form.append('dry_run', dryRun ? '1' : '0')
  return adminRequest<ExamImportResult>('/admin/exam/questions/import', { method: 'POST', body: form })
}

export async function downloadExamTemplate() {
  const blob = await adminRequestBlob('/admin/exam/questions/template')
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = '试题导入模板.xlsx'
  link.click()
  URL.revokeObjectURL(url)
}

export interface ExamImportBatchError {
  row_no: number
  errors: string[]
}

export interface ExamImportBatchRow {
  id: string
  filename: string
  format: string
  row_count: number
  valid_count: number
  invalid_count: number
  duplicate_count: number
  remaining: number
  rolled_back_at: string | null
  errors: ExamImportBatchError[]
  created_at: string | null
}

export interface ExamImportRollbackResult {
  deleted: number
  blocked: number
  remaining: number
}

export function listExamImportBatches() {
  return adminRequest<{ items: ExamImportBatchRow[] }>('/admin/exam/import-batches')
}

export function rollbackExamImportBatch(id: string) {
  return adminRequest<ExamImportRollbackResult>(`/admin/exam/import-batches/${id}/rollback`, { method: 'POST' })
}

export function listExamPapers(filters: { status?: string; keyword?: string } = {}) {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value) query.set(key, value)
  })
  const suffix = query.toString()
  return adminRequest<{ items: ExamPaperRow[] }>(`/admin/exam/papers${suffix ? `?${suffix}` : ''}`)
}

export function getExamPaper(id: string) {
  return adminRequest<ExamPaperRow>(`/admin/exam/papers/${id}`)
}

export function createExamPaper(input: ExamPaperPayload) {
  return adminRequest<ExamPaperRow>('/admin/exam/papers', { method: 'POST', body: JSON.stringify(input) })
}

export function updateExamPaper(id: string, input: ExamPaperPayload) {
  return adminRequest<ExamPaperRow>(`/admin/exam/papers/${id}`, { method: 'PUT', body: JSON.stringify(input) })
}

export function deleteExamPaper(id: string) {
  return adminRequest<null>(`/admin/exam/papers/${id}`, { method: 'DELETE' })
}

export function listExamRequirements(filters: { status?: string; category?: string } = {}) {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value) query.set(key, value)
  })
  const suffix = query.toString()
  return adminRequest<{ items: ExamRequirementRow[] }>(`/admin/exam/requirements${suffix ? `?${suffix}` : ''}`)
}

export function getExamRequirement(id: string) {
  return adminRequest<ExamRequirementRow>(`/admin/exam/requirements/${id}`)
}

export function createExamRequirement(input: ExamRequirementPayload) {
  return adminRequest<ExamRequirementRow>('/admin/exam/requirements', { method: 'POST', body: JSON.stringify(input) })
}

export function updateExamRequirement(id: string, input: ExamRequirementPayload) {
  return adminRequest<ExamRequirementRow>(`/admin/exam/requirements/${id}`, { method: 'PUT', body: JSON.stringify(input) })
}

export function deleteExamRequirement(id: string) {
  return adminRequest<null>(`/admin/exam/requirements/${id}`, { method: 'DELETE' })
}

export function listExamCourseLessons(keyword: string) {
  const query = keyword ? `?keyword=${encodeURIComponent(keyword)}` : ''
  return adminRequest<{ items: ExamCourseLesson[] }>(`/admin/exam/course-lessons${query}`)
}

export function listExamCourses(keyword = '') {
  const query = keyword ? `?keyword=${encodeURIComponent(keyword)}` : ''
  return adminRequest<{ items: ExamCourseOption[] }>(`/admin/exam/courses${query}`)
}

export function listExamAttempts(filters: { status?: string; keyword?: string; page?: number; page_size?: number } = {}) {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  const suffix = query.toString()
  return adminRequest<{ items: ExamAttemptRow[]; pagination: { page: number; page_size: number; total: number } }>(
    `/admin/exam/attempts${suffix ? `?${suffix}` : ''}`,
  )
}

export interface ExamAttemptDetailItem {
  question_id: string
  type: string
  stem: string
  picked: string
  answer: string[]
  correct: boolean
  score: number
  earned: number
  analysis: string | null
}

export interface ExamAttemptDetail {
  id: string
  user: { id: string | null; nickname: string | null; phone: string | null }
  paper: string | null
  requirement: string | null
  status: string
  score: number
  pass_score: number | null
  earned_points: number
  total_points: number
  started_at: string | null
  submitted_at: string | null
  expires_at: string | null
  detail: ExamAttemptDetailItem[]
}

export function getExamAttemptDetail(id: string) {
  return adminRequest<ExamAttemptDetail>(`/admin/exam/attempts/${id}`)
}

export async function exportExamAttempts(filters: { status?: string; keyword?: string } = {}) {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== '') query.set(key, String(value))
  })
  const suffix = query.toString()
  const blob = await adminRequestBlob(`/admin/exam/attempts/export${suffix ? `?${suffix}` : ''}`)
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = `考试成绩-${new Date().toISOString().slice(0, 10)}.csv`
  link.click()
  URL.revokeObjectURL(url)
}

export function listExamQualifications(category = '') {
  const query = category ? `?category=${encodeURIComponent(category)}` : ''
  return adminRequest<{ items: ExamQualificationRow[] }>(`/admin/exam/qualifications${query}`)
}
