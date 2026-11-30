import { apiRequest, toQueryString } from '@/api/http'

export type CourseType = 'video' | 'column'
export type CourseSaleType = 'free' | 'points' | 'cash'
export type CourseStatus = 'draft' | 'pending' | 'published' | 'rejected' | 'suspended' | 'archived'

export interface CourseMeta {
  categories: Array<{ id: string; name: string }>
  types: Array<{ value: CourseType; label: string }>
  sale_types: Array<{ value: CourseSaleType; label: string }>
  cross_campus_enabled: boolean
}

export interface CourseCard {
  id: string
  title: string
  subtitle: string | null
  cover: string | null
  type: CourseType
  sale_type: CourseSaleType
  price_cents: number
  original_price_cents: number
  points_price: number
  visible_scope: 'campus' | 'all'
  rating: number
  student_count: number
  lesson_count: number
  category: { id: string; name: string } | null
  tutor: { id: string; name: string | null }
  published_at: string | null
}

export interface CourseQuiz {
  id: number
  pass_score: number
  max_attempts: number
  questions: Array<{ question: string; options: string[]; answer?: number; explain?: string }>
  passed?: boolean
}

export interface CourseLesson {
  id: number
  type: 'video' | 'article' | 'quiz'
  title: string
  duration_seconds: number
  is_trial?: boolean
  locked?: boolean
  media_url: string | null
  content: string | null
  quiz: CourseQuiz | null
  completed?: boolean
  position_seconds?: number
}

export interface CourseChapter {
  id: number
  title: string
  lessons: CourseLesson[]
}

export interface CourseDetail extends CourseCard {
  intro: string | null
  is_enrolled: boolean
  chapters: CourseChapter[]
}

export interface CourseEnrollment {
  id: string
  status: 'pending_payment' | 'active' | 'learning' | 'completed' | 'cancelled'
  source: CourseSaleType
  progress: number
  price_cents: number
  paid_amount_cents: number
  payment_method: string | null
  paid_at: string | null
  completed_at: string | null
  created_at: string | null
  course: CourseCard | null
}

export interface CoursePaymentResult {
  enrollment: CourseEnrollment
  payment: {
    id: string
    channel: string
    scene: string
    cash_amount: number
    status: string
    client_payload: Record<string, unknown> | null
  } | null
}

export function getCourseMeta() {
  return apiRequest<CourseMeta>({ path: '/courses/meta' })
}

export function listCourses(filters: {
  type?: string
  sale_type?: string
  category_id?: string
  keyword?: string
  sort?: string
  page?: number
  page_size?: number
} = {}) {
  const qs = toQueryString(filters)
  return apiRequest<{ items: CourseCard[]; pagination: { page: number; page_size: number; total: number } }>({
    path: `/courses${qs ? `?${qs}` : ''}`,
  })
}

export function getCourse(id: string) {
  return apiRequest<{ course: CourseDetail; enrollment: CourseEnrollment | null }>({ path: `/courses/${id}` })
}

export function enrollCourse(
  courseId: string,
  input: { method?: 'wallet' | 'wechat' | 'saobei'; scene?: string },
  accessToken: string,
  idempotencyKey: string,
) {
  return apiRequest<CoursePaymentResult>({
    path: `/courses/${courseId}/enrollments`,
    method: 'POST',
    data: { ...input, idempotency_key: idempotencyKey },
    accessToken,
    headers: { 'Idempotency-Key': idempotencyKey },
  })
}

export function listMyEnrollments(status?: string, accessToken?: string) {
  const qs = toQueryString({ status })
  return apiRequest<{ items: CourseEnrollment[] }>({
    path: `/course-enrollments${qs ? `?${qs}` : ''}`,
    accessToken,
  })
}

export function getEnrollment(id: string, accessToken: string) {
  return apiRequest<CourseEnrollment>({ path: `/course-enrollments/${id}`, accessToken })
}

export function payEnrollment(
  id: string,
  input: { method: 'wallet' | 'wechat' | 'saobei'; scene?: string },
  accessToken: string,
  idempotencyKey: string,
) {
  return apiRequest<CoursePaymentResult>({
    path: `/course-enrollments/${id}/payments`,
    method: 'POST',
    data: input,
    accessToken,
    headers: { 'Idempotency-Key': idempotencyKey },
  })
}

export function cancelEnrollment(id: string, accessToken: string) {
  return apiRequest<{ enrollment: CourseEnrollment }>({
    path: `/course-enrollments/${id}/cancel`,
    method: 'POST',
    data: {},
    accessToken,
  })
}

export function getEnrollmentOutline(id: string, accessToken: string) {
  return apiRequest<{
    enrollment: { id: string; status: string; progress: number }
    course: { id: string; title: string; type: CourseType; chapters: CourseChapter[] }
  }>({ path: `/course-enrollments/${id}/outline`, accessToken })
}

export function saveLessonProgress(
  enrollmentId: string,
  lessonId: number,
  positionSeconds: number,
  durationSeconds: number,
  accessToken: string,
) {
  return apiRequest<{ lesson_id: number; completed: boolean; progress: number; status: string }>({
    path: `/course-enrollments/${enrollmentId}/lessons/${lessonId}/progress`,
    method: 'PUT',
    data: { position_seconds: positionSeconds, duration_seconds: durationSeconds },
    accessToken,
  })
}

export function submitQuiz(enrollmentId: string, quizId: number, answers: number[], accessToken: string) {
  return apiRequest<{
    attempt_id: number
    score: number
    status: 'passed' | 'failed'
    correct: number
    total: number
    remaining_attempts: number
    detail: Array<{ index: number; picked: number | null; answer: number; correct: boolean; explain: string | null }>
  }>({
    path: `/course-enrollments/${enrollmentId}/quizzes/${quizId}/attempts`,
    method: 'POST',
    data: { answers },
    accessToken,
  })
}

export interface CourseApplication {
  id: string
  role: 'tutor' | 'class_teacher'
  real_name: string
  identity_type: string
  materials: string[]
  intro: string | null
  status: 'pending' | 'approved' | 'rejected'
  review_remark: string | null
  expires_at: string | null
  created_at: string | null
}

export function getMyCourseApplications(accessToken: string) {
  return apiRequest<{ items: CourseApplication[] }>({ path: '/me/course-role-applications', accessToken })
}

export function applyCourseRole(
  input: { role: 'tutor' | 'class_teacher'; real_name: string; identity_type: string; materials: string[]; intro?: string },
  accessToken: string,
) {
  return apiRequest<{ application: CourseApplication }>({
    path: '/me/course-role-applications',
    method: 'POST',
    data: input,
    accessToken,
  })
}

export interface TutorCourse extends CourseCard {
  status: CourseStatus
  reject_reason: string | null
  updated_at: string | null
}

export function getTutorDashboard(accessToken: string) {
  return apiRequest<{
    course_count: number
    published_count: number
    pending_count: number
    rejected_count: number
    student_count: number
    is_tutor: boolean
  }>({ path: '/course-tutor/dashboard', accessToken })
}

export function listTutorCourses(accessToken: string) {
  return apiRequest<{ items: TutorCourse[] }>({ path: '/course-tutor/courses', accessToken })
}

export function createTutorCourse(input: Record<string, unknown>, accessToken: string) {
  return apiRequest<{ course: TutorCourse }>({
    path: '/course-tutor/courses',
    method: 'POST',
    data: input,
    accessToken,
  })
}

export function getTutorCourse(id: string, accessToken: string) {
  return apiRequest<{ course: TutorCourse & { intro: string | null; chapters: CourseChapter[] } }>({
    path: `/course-tutor/courses/${id}`,
    accessToken,
  })
}

export function updateTutorCourse(id: string, input: Record<string, unknown>, accessToken: string) {
  return apiRequest<{ course: TutorCourse }>({
    path: `/course-tutor/courses/${id}`,
    method: 'PUT',
    data: input,
    accessToken,
  })
}

export function saveTutorOutline(id: string, chapters: Array<Record<string, unknown>>, accessToken: string) {
  return apiRequest<{ course: TutorCourse }>({
    path: `/course-tutor/courses/${id}/outline`,
    method: 'PUT',
    data: { chapters },
    accessToken,
  })
}

export function submitTutorCourse(id: string, accessToken: string) {
  return apiRequest<{ course: TutorCourse }>({
    path: `/course-tutor/courses/${id}/submit`,
    method: 'POST',
    data: {},
    accessToken,
  })
}

export function listTutorStudents(id: string, accessToken: string) {
  return apiRequest<{
    items: Array<{ id: string; status: string; source: string; progress: number; nickname: string | null; created_at: string | null }>
  }>({ path: `/course-tutor/courses/${id}/students`, accessToken })
}
