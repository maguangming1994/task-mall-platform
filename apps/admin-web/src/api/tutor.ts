export type TutorCourseType = 'video' | 'column'
export type TutorSaleType = 'free' | 'points' | 'cash'
export type TutorAccessType = 'free' | 'paid' | 'permission'
export type TutorCourseStatus = 'draft' | 'pending' | 'published' | 'rejected' | 'suspended' | 'archived'
export type TutorLessonType = 'video' | 'article' | 'quiz'

export interface TutorUser {
  id: string
  nickname: string | null
  campus_id?: number | null
}

export interface TutorSession {
  access_token: string
  refresh_token: string
  token_type: string
  expires_in: number
  user: TutorUser
}

export interface TutorDashboard {
  course_count: number
  published_count: number
  pending_count: number
  rejected_count: number
  student_count: number
  is_tutor: boolean
}

export interface TutorCategory {
  id: string
  name: string
}

export interface TutorCourse {
  id: string
  title: string
  subtitle: string | null
  cover: string | null
  type: TutorCourseType
  sale_type: TutorSaleType
  access_type: TutorAccessType
  access_label: string
  access_rules: string[]
  access_rule_labels: string[]
  access_granted: boolean
  access_hint: string
  price_cents: number
  original_price_cents: number
  points_price: number
  visible_scope: 'campus' | 'all'
  rating: number
  student_count: number
  lesson_count: number
  category: TutorCategory | null
  tutor: { id: string; name: string | null }
  published_at: string | null
  status: TutorCourseStatus
  reject_reason: string | null
  updated_at: string | null
}

export interface TutorQuiz {
  pass_score?: number
  max_attempts?: number
  questions: Array<Record<string, unknown>>
}

export interface TutorLesson {
  id?: number
  type: TutorLessonType
  title: string
  media_url: string | null
  duration_seconds: number | null
  content: string | null
  is_trial: boolean
  quiz: TutorQuiz | null
}

export interface TutorChapter {
  id?: number
  title: string
  lessons: TutorLesson[]
}

export interface TutorCourseDetail extends TutorCourse {
  intro: string | null
  chapters: TutorChapter[]
}

export interface TutorMeta {
  categories: TutorCategory[]
  types: Array<{ value: TutorCourseType; label: string }>
  sale_types: Array<{ value: TutorSaleType; label: string }>
  access_types: Array<{ value: TutorAccessType; label: string }>
  access_rules: Array<{ value: string; label: string }>
  cross_campus_enabled: boolean
}

export interface TutorStudent {
  id: string
  status: string
  source: string
  progress: number
  nickname: string | null
  created_at: string | null
}

export interface TutorMediaAsset {
  id: string
  url: string
  name: string
  mime_type: string | null
  size_bytes: number | null
  provider: string
}

const ACCESS_KEY = 'task_mall_tutor_access'
const REFRESH_KEY = 'task_mall_tutor_refresh'
const USER_KEY = 'task_mall_tutor_user'
const DEVICE_KEY = 'task_mall_tutor_device'

export class TutorApiError extends Error {
  readonly status: number
  readonly code: string

  constructor(message: string, status: number, code: string) {
    super(message)
    this.name = 'TutorApiError'
    this.status = status
    this.code = code
  }
}

interface ApiEnvelope<T> {
  data: T
  message?: string
  code?: string
  details?: { errors?: Record<string, string[]> }
}

function deviceId(): string {
  try {
    const existing = localStorage.getItem(DEVICE_KEY)
    if (existing) return existing
    const next = typeof crypto !== 'undefined' && 'randomUUID' in crypto
      ? crypto.randomUUID()
      : `tutor-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`
    localStorage.setItem(DEVICE_KEY, next)
    return next
  } catch {
    return `tutor-${Date.now()}`
  }
}

function deviceHeaders(): Record<string, string> {
  return {
    'X-Client-Platform': 'h5-browser',
    'X-Device-Id': deviceId(),
    'X-Device-Name': 'Tutor PC Workbench',
  }
}

export function getTutorAccessToken(): string | null {
  try {
    return localStorage.getItem(ACCESS_KEY)
  } catch {
    return null
  }
}

export function getTutorRefreshToken(): string | null {
  try {
    return localStorage.getItem(REFRESH_KEY)
  } catch {
    return null
  }
}

export function getStoredTutorUser(): TutorUser | null {
  try {
    const raw = localStorage.getItem(USER_KEY)
    return raw ? (JSON.parse(raw) as TutorUser) : null
  } catch {
    return null
  }
}

function saveSession(session: TutorSession): void {
  localStorage.setItem(ACCESS_KEY, session.access_token)
  localStorage.setItem(REFRESH_KEY, session.refresh_token)
  localStorage.setItem(USER_KEY, JSON.stringify(session.user))
}

export function clearTutorSession(): void {
  try {
    localStorage.removeItem(ACCESS_KEY)
    localStorage.removeItem(REFRESH_KEY)
    localStorage.removeItem(USER_KEY)
  } catch {
    // 隐私模式下 localStorage 不可用时忽略。
  }
}

export function hasTutorSession(): boolean {
  return Boolean(getTutorAccessToken())
}

async function parseResponse<T>(response: Response): Promise<T> {
  if (response.status === 204) return undefined as T

  const payload = (await response.json().catch(() => ({}))) as ApiEnvelope<T>
  if (!response.ok) {
    const validation = payload.details?.errors
    const firstValidation = validation ? Object.values(validation)[0]?.[0] : undefined
    throw new TutorApiError(
      firstValidation || payload.message || '请求失败，请稍后再试。',
      response.status,
      payload.code || 'HTTP_ERROR',
    )
  }

  return payload.data
}

async function refreshTutorSession(): Promise<boolean> {
  const refreshToken = getTutorRefreshToken()
  if (!refreshToken) return false

  try {
    const response = await fetch('/api/v1/auth/refresh', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...deviceHeaders() },
      body: JSON.stringify({ refresh_token: refreshToken }),
    })
    if (!response.ok) return false
    const session = await parseResponse<TutorSession>(response)
    saveSession(session)
    return true
  } catch {
    return false
  }
}

async function request<T>(path: string, init: RequestInit = {}, canRetry = true): Promise<T> {
  const token = getTutorAccessToken()
  const headers = new Headers(init.headers)
  headers.set('Accept', 'application/json')
  if (init.body && !(init.body instanceof FormData)) headers.set('Content-Type', 'application/json')
  if (token) headers.set('Authorization', `Bearer ${token}`)

  const response = await fetch(`/api/v1${path}`, { ...init, headers })
  if (response.status === 401 && canRetry) {
    if (await refreshTutorSession()) return request<T>(path, init, false)
    clearTutorSession()
    window.dispatchEvent(new Event('tutor:session-expired'))
  }

  return parseResponse<T>(response)
}

export async function sendTutorLoginCode(phone: string): Promise<void> {
  const response = await fetch('/api/v1/auth/phone/verification-codes', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...deviceHeaders() },
    body: JSON.stringify({ phone, purpose: 'login' }),
  })
  await parseResponse<null>(response)
}

export async function loginTutor(phone: string, code: string): Promise<TutorSession> {
  const response = await fetch('/api/v1/auth/phone/login', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...deviceHeaders() },
    body: JSON.stringify({ phone, verification_code: code }),
  })
  const session = await parseResponse<TutorSession>(response)
  saveSession(session)
  return session
}

export async function logoutTutor(): Promise<void> {
  try {
    await request<null>('/auth/logout', {
      method: 'POST',
      body: JSON.stringify({ all_devices: false }),
    }, false)
  } catch {
    // 退出失败也要清理本地登录态。
  } finally {
    clearTutorSession()
  }
}

export function getTutorDashboard(): Promise<TutorDashboard> {
  return request<TutorDashboard>('/course-tutor/dashboard')
}

export function listTutorCourses(): Promise<{ items: TutorCourse[] }> {
  return request<{ items: TutorCourse[] }>('/course-tutor/courses')
}

export function getTutorCourse(id: string): Promise<{ course: TutorCourseDetail }> {
  return request<{ course: TutorCourseDetail }>(`/course-tutor/courses/${id}`)
}

export function createTutorCourse(payload: Record<string, unknown>): Promise<{ course: TutorCourse }> {
  return request<{ course: TutorCourse }>('/course-tutor/courses', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export function updateTutorCourse(id: string, payload: Record<string, unknown>): Promise<{ course: TutorCourse }> {
  return request<{ course: TutorCourse }>(`/course-tutor/courses/${id}`, {
    method: 'PUT',
    body: JSON.stringify(payload),
  })
}

export function saveTutorOutline(
  id: string,
  chapters: Array<Record<string, unknown>>,
): Promise<{ course: TutorCourse }> {
  return request<{ course: TutorCourse }>(`/course-tutor/courses/${id}/outline`, {
    method: 'PUT',
    body: JSON.stringify({ chapters }),
  })
}

export function submitTutorCourse(id: string): Promise<{ course: TutorCourse }> {
  return request<{ course: TutorCourse }>(`/course-tutor/courses/${id}/submit`, {
    method: 'POST',
    body: JSON.stringify({}),
  })
}

export function listTutorStudents(id: string): Promise<{ items: TutorStudent[] }> {
  return request<{ items: TutorStudent[] }>(`/course-tutor/courses/${id}/students`)
}

export function getTutorMeta(): Promise<TutorMeta> {
  return request<TutorMeta>('/courses/meta')
}

export function uploadTutorMedia(file: File): Promise<TutorMediaAsset> {
  const body = new FormData()
  body.append('file', file)
  return request<TutorMediaAsset>('/course-tutor/media/assets/upload', {
    method: 'POST',
    body,
  })
}

export const tutorCourseStatusText: Record<TutorCourseStatus, string> = {
  draft: '草稿',
  pending: '待审核',
  published: '已上架',
  rejected: '已驳回',
  suspended: '已下架',
  archived: '已归档',
}

export const tutorStatusTone: Record<TutorCourseStatus, 'green' | 'orange' | 'red' | 'gray' | 'blue'> = {
  draft: 'gray',
  pending: 'orange',
  published: 'green',
  rejected: 'red',
  suspended: 'red',
  archived: 'gray',
}